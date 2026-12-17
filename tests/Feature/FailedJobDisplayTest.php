<?php

namespace Tests\Feature;

use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\User;
use App\Services\GenerationErrorCatalog;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FailedJobDisplayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Http::preventStrayRequests();
        Schema::dropAllTables();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
    }

    public function test_failed_songs_show_safe_diagnostics_and_translated_reasons_without_billing(): void
    {
        app(\App\Services\LanguageService::class)->setInterfaceEnabled('ps', true);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $user = User::factory()->create(['is_active' => true, 'preferred_language' => 'ps', 'interface_language' => 'ps']);
        foreach ([$admin, $user] as $owner) {
            foreach (['provider_rejected', 'known_work'] as $code) {
                $clip = Clip::create(['user_id' => $owner->id, 'slug' => fake()->uuid(), 'title' => 'Sample song', 'language' => 'ps',
                    'status' => 'failed', 'visibility' => 'private', 'lyrics_input' => 'Sample']);
                $job = GenerationJob::create(['user_id' => $owner->id, 'clip_id' => $clip->id, 'job_class' => GenerateSongJob::class,
                    'ai_provider' => 'lyria', 'status' => 'failed', 'error_message' => $code, 'attempts' => 1,
                    'request_metadata' => ['effective_model' => 'lyria-3.5'],
                    'provider_response' => $code === 'known_work' ? ['finish_reason' => 'RECITATION'] : ['block_reason' => 'SAFETY', 'http_status' => 400],
                    'retry_request' => ['route' => 'create.song', 'input' => ['language' => 'ps', 'lyrics' => 'Sample']]]);
                if ($code === 'provider_rejected') {
                    $retry[$owner->id] = $job;
                }
            }
        }
        $balance = $user->fresh()->credit_balance;
        $jobs = $this->actingAs($admin)->get(route('admin.jobs.index'))->assertOk();
        $this->get(route('admin.user-songs.index', ['job' => $retry[$user->id]->id]))->assertOk()
            ->assertSee($retry[$user->id]->id)->assertDontSee($retry[$admin->id]->id);
        $cards = $this->actingAs($user)->get(route('dashboard', ['filter' => 'failed']))->assertOk();
        $jobs->assertSee('Lyria’s content filter blocked this request.')
            ->assertSee('Lyria refused the lyrics because they resemble a published work.')
            ->assertSee('block_reason=SAFETY')->assertSee('http_status=400')->assertSee('finish_reason=RECITATION')
            ->assertSee('lyria-3.5')->assertSee('Open song')->assertDontSee('Admin Clips')
            ->assertSee(route('admin.user-songs.index', ['job' => $retry[$user->id]->id]), false)
            ->assertSee(route('progress.retry', $retry[$admin->id]), false)
            ->assertDontSee(route('progress.retry', $retry[$user->id]), false)
            ->assertSee('Only the account owner can retry it.')->assertDontSee('Retry not available');
        $dom = new \DOMDocument;
        @$dom->loadHTML($jobs->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(10, $xpath->query('//table[@class="admin-table"]/thead/tr/th')->length);
        $rows = $xpath->query('//tr[starts-with(@id,"job-")]');
        $this->assertSame(4, $rows->length);
        foreach ($rows as $row) {
            $this->assertSame(10, $xpath->query('./td', $row)->length);
            $detail = $xpath->query('following-sibling::tr[1][@hidden]/td[@colspan="10"]', $row)->item(0);
            $this->assertNotNull($detail);
        }
        foreach (['provider_rejected', 'known_work'] as $code) {
            $job = GenerationJob::whereUserId($user->id)->whereErrorMessage($code)->firstOrFail();
            $text = __($code === 'provider_rejected' ? 'recovery.safety' : GenerationErrorCatalog::MESSAGES[$code][0], [], 'ps');
            $cards->assertSee($text)->assertDontSee('RECITATION')->assertDontSee('lyria-3.5');
            $this->get(route('studio.show', $job->clip))->assertOk()->assertSee($text);
            $this->getJson(route('studio.job.status', $job))->assertOk()
                ->assertJsonPath('failure_presentation.message', $text)
                ->assertJsonPath('can_retry', false);
        }
        $this->assertSame($balance, $user->fresh()->credit_balance);
        $this->assertDatabaseCount('credit_transactions', 0);
        $this->assertDatabaseCount('credit_reservations', 0);
        Bus::assertNothingDispatched();
    }

    public function test_provider_evidence_keeps_only_safe_diagnostic_values(): void
    {
        $fields = \App\Services\AI\LyriaFailureDiagnostics::fields([
            'error' => ['code' => 'content_blocked', 'message' => 'private fixture text'],
            'promptFeedback' => ['safetyRatings' => [['category' => 'HARM_CATEGORY_HARASSMENT', 'blocked' => true]]],
        ], 400);
        $diagnostic = \App\Services\GenerationFailureDiagnostics::fromResult(
            ['diagnostic_fields' => $fields, 'http_status' => 400], 'provider_rejected', 1, song: true);
        $job = new GenerationJob(['ai_provider' => 'lyria', 'job_class' => GenerateSongJob::class,
            'request_metadata' => ['failure' => $diagnostic]]);
        $this->assertSame('content_blocked', \App\Services\JobFailureDetails::fields($job)['error.code']);
        $this->assertSame('provider_rejected', \App\Services\JobFailureDetails::evidence($job));
        $this->assertTrue($diagnostic['provider_fields']['prompt_ratings'][0]['blocked']);
        $this->assertStringNotContainsString('private fixture text', json_encode($diagnostic));
        $job->provider_response = ['finish_reason' => 'RECITATION'];
        $this->assertSame('known_work', \App\Services\JobFailureDetails::evidence($job));
    }
}
