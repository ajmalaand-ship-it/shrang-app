<?php

namespace Tests\Feature;

use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\HelpArticle;
use App\Models\HelpHelperConversation;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\HelpHelperSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class HelpHelperTest extends TestCase
{
    private const QUESTION = 'What is Shrang?';
    private const EXCERPT = 'Shrang turns your words into songs.';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('h', 32)),
            'ai.gemini.api_key' => 'synthetic-helper', 'ai.gemini.base_url' => 'https://gemini.test',
            'analytics.posthog_token' => null, 'turnstile.secret_key' => 'synthetic-secret',
            'turnstile.verify_url' => 'https://turnstile.test', 'turnstile.hostname' => 'shrang.com',
        ]);
        Http::preventStrayRequests();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
    }

    private function gemini(array $changes = []): array
    {
        $article = HelpArticle::where('slug', 'what-is-shrang')->firstOrFail();
        $result = array_replace(['status' => 'answered', 'answer' => self::EXCERPT,
            'excerpt' => self::EXCERPT, 'article_id' => $article->id], $changes);

        return ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($result)]]]]],
            'usageMetadata' => ['promptTokenCount' => 1800, 'candidatesTokenCount' => 90]];
    }

    private function member(): User
    {
        return User::factory()->create(['is_active' => true, 'credit_balance' => 41]);
    }

    private function ask(string $question = self::QUESTION, array $other = [])
    {
        return $this->postJson(route('help.helper.ask'), ['question' => $question] + $other);
    }

    public function test_answers_require_a_published_citation_and_feedback_is_private(): void
    {
        Http::fake(['https://gemini.test/*' => Http::sequence()->push($this->gemini())
            ->push($this->gemini(['excerpt' => 'This excerpt does not exist in the article.']))]);
        $this->actingAs($this->member());
        $answered = $this->ask()->assertOk()->assertJsonPath('status', 'answered')
            ->assertJsonPath('article.title', self::QUESTION)->assertJsonPath('answer', self::EXCERPT);
        $this->assertStringNotContainsString(self::QUESTION, DB::table('help_helper_conversations')->value('question'));
        $id = $answered->json('id');
        $feedback = route('help.helper.feedback', $id);
        $this->patchJson($feedback, ['helpful' => false])->assertOk()->assertJsonPath('helpful', false);
        $this->ask()->assertOk()->assertJsonPath('status', 'handoff')->assertJsonPath('article', null);
        $this->actingAs($this->member())->patchJson($feedback, ['helpful' => true])->assertNotFound();
        $this->post(route('help.helper.contact'), ['conversation' => $id])->assertNotFound();
    }

    public function test_context_and_turnstile_are_scoped_to_the_viewer(): void
    {
        $member = $this->member();
        $other = $this->member();
        foreach ([$member, $other] as $owner) {
            $clip = Clip::create(['user_id' => $owner->id, 'title' => $owner->id === $member->id ? 'Own title' : 'Other user title',
                'lyrics_input' => 'Private lyrics fixture', 'slug' => (string) \Illuminate\Support\Str::uuid(), 'status' => 'failed']);
            GenerationJob::create(['user_id' => $owner->id, 'clip_id' => $clip->id, 'status' => 'failed',
                'job_class' => \App\Jobs\GenerateSongJob::class, 'error_message' => 'timeout',
                'request_metadata' => ['duration_seconds' => 60]]);
        }
        $bodies = [];
        Http::fake([
            'https://turnstile.test' => Http::response(['success' => true, 'hostname' => 'shrang.com', 'action' => 'help-helper']),
            'https://gemini.test/*' => function (Request $request) use (&$bodies) {
                $bodies[] = json_decode($request['contents'][0]['parts'][0]['text'], true);

                return Http::response($this->gemini());
            },
        ]);
        $this->ask()->assertUnprocessable()->assertJsonPath('status', 'verify');
        $this->ask(other: ['turnstile' => 'synthetic-captcha'])->assertOk();
        $this->ask()->assertOk();
        $this->actingAs($member)->ask()->assertOk();
        $this->assertArrayNotHasKey('account', $bodies[0]);
        $this->assertArrayNotHasKey('account', $bodies[1]);
        $this->assertSame(26, count($bodies[0]['articles']));
        $this->assertStringNotContainsString('{{song_30}}', json_encode($bodies[0]));
        $this->assertSame(['credit_balance' => 41, 'plan' => 'free', 'last_jobs' => [[
            'title' => 'Own title', 'type' => 'song', 'length_seconds' => 60,
            'status' => 'failed', 'error_key' => 'timeout', 'created_date' => today()->toDateString(),
        ]]], $bodies[2]['account']);
        $serialized = json_encode($bodies);
        foreach ([$member->email, 'Other user title', 'Private lyrics fixture'] as $private) {
            $this->assertStringNotContainsString($private, $serialized);
        }
        Http::assertSentCount(4);
    }

    public function test_limits_disable_and_service_failure(): void
    {
        $settings = app(AdminSettingsService::class);
        $options = HelpHelperSettings::DEFAULTS;
        $settings->set(HelpHelperSettings::KEY, [...$options, 'member_limit' => 1, 'visitor_limit' => 1, 'global_limit' => 3]);
        Http::fake(['https://gemini.test/*' => Http::response([], 503)]);
        $this->withSession(['help_helper_verified' => true])->ask()->assertJsonPath('status', 'unavailable')
            ->assertJsonPath('answer', 'The helper is unavailable right now.');
        $this->ask()->assertTooManyRequests()->assertJsonPath('status', 'limit');
        $this->actingAs($this->member())->ask()->assertOk();
        $this->ask()->assertTooManyRequests();
        $this->actingAs($this->member())->ask()->assertOk();
        $this->actingAs($this->member())->ask()->assertTooManyRequests();
        $this->ask(str_repeat('a', 501))->assertUnprocessable();
        $settings->set(HelpHelperSettings::KEY, [...$options, 'enabled' => false]);
        $this->get('/help')->assertOk()->assertDontSee("Ask Shrang's helper");
        $this->ask()->assertServiceUnavailable();
        Http::assertSentCount(3);
    }

    public function test_handoff_prefills_support_and_admin_filters_conversations(): void
    {
        Http::fake(['https://gemini.test/*' => Http::sequence()->push($this->gemini())->push($this->gemini([
            'status' => 'handoff', 'answer' => "I'm not sure about that. A person from our team can help.",
            'article_id' => null, 'excerpt' => null,
        ]))]);
        $owner = $this->member();
        $this->actingAs($owner)->ask()->assertOk();
        $handoff = $this->ask('What is the weather?')->assertOk()->assertJsonPath('status', 'handoff');
        $this->post(route('help.helper.contact'), ['conversation' => $handoff->json('id')])->assertRedirect('/support');
        $this->get('/support')->assertOk()->assertSee('Question:')->assertSee('What is the weather?')->assertSee('value="Other" selected', false);
        $this->get(route('admin.help.helper.index'))->assertForbidden();
        $this->actingAs(User::factory()->create(['is_active' => true, 'role' => 'admin']))
            ->get(route('admin.help.helper.index', ['not_answered' => 1]))->assertOk()
            ->assertSee('What is the weather?')->assertDontSee(self::QUESTION)->assertSee('Estimated USD');
        $this->patch(route('admin.help.helper.update'), [...HelpHelperSettings::DEFAULTS, 'enabled' => 0, 'global_limit' => 100])
            ->assertRedirect(route('admin.help.helper.index'));
        $this->assertSame(100, (int) app(HelpHelperSettings::class)->options()['global_limit']);
        $this->assertFalse(app(HelpHelperSettings::class)->options()['enabled']);
    }
}
