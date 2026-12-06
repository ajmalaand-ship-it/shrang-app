<?php

namespace Tests\Feature;

use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\CreditPackage;
use App\Models\GenerationJob;
use App\Models\HelpArticle;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\GenerationErrorCatalog;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class HelpCenterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('h', 32)), 'analytics.posthog_token' => null]);
        Http::preventStrayRequests();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
    }

    public function test_help_home_topics_search_and_redirect(): void
    {
        $this->assertDatabaseCount('help_topics', 7);
        $this->assertSame(26, HelpArticle::where('published', true)->count());
        $this->get('/faq')->assertStatus(301)->assertRedirect('/help');
        $this->get('/help')->assertOk()->assertSee('How can we help?')->assertSee('Browse by topic')
            ->assertSee('Pronunciation tips')->assertSee('Popular questions')->assertSee('See all error messages')
            ->assertSee("Ask Shrang's helper");
        $this->get('/help/getting-started')->assertOk()->assertSee('Create your first song');
        $this->get('/help?q=Vinyl+Spin')->assertOk()->assertSee('Making a reel')->assertDontSee('Free credits when you sign up');
        $this->get('/help?q=Buying+credits')->assertOk()->assertSee('Buying credits');
        $this->get('/help?q=%25')->assertOk()->assertSee('No published articles match your search.');
        $this->get('/support')->assertOk()->assertSee('Find answers in the Help center');
        $this->get('/how-it-works')->assertOk()->assertSee('share a private link')->assertSee('Write for me');
        $this->get('/about')->assertOk()->assertSee('Languages We Support');
    }

    public function test_article_feedback_counts_one_vote_and_keeps_updated_timestamp(): void
    {
        $article = HelpArticle::where('slug', 'create-your-first-song')->firstOrFail();
        $this->get($article->publicUrl())->assertOk()->assertSee('Was this helpful?')->assertSee('Related articles');
        $this->post($article->publicUrl().'/helpful', ['helpful' => 0])->assertRedirect($article->publicUrl().'#helpful');
        $this->post($article->publicUrl().'/helpful', ['helpful' => 1])->assertRedirect();
        $this->get($article->publicUrl())->assertOk()->assertSee('Thanks for your feedback.')->assertSee('Contact us')->assertSee("Ask Shrang's helper");
        $this->assertSame(1, (int) $article->fresh()->helpful_no);
        $this->assertSame(0, (int) $article->fresh()->helpful_yes);
        $this->assertTrue($article->updated_at->equalTo($article->fresh()->updated_at));
        $other = HelpArticle::where('slug', 'cover-art')->firstOrFail();
        $this->post($other->publicUrl().'/helpful', ['helpful' => 1])->assertRedirect();
        $this->assertSame(1, (int) $other->fresh()->helpful_yes);
    }

    public function test_admin_can_edit_preview_order_and_publish_a_localized_article(): void
    {
        $member = User::factory()->create(['is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($member)->get(route('admin.help.articles.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.help.articles.index'))->assertOk()->assertSee('Help articles');
        $this->get(route('admin.help.articles.create'))->assertOk()->assertSee('Preview Markdown');
        $this->postJson(route('admin.help.articles.preview'), ['body' => '**Preview** [bad](javascript:alert(1)) <script>test</script>'])
            ->assertOk()->assertJsonStructure(['html'])
            ->assertJsonMissingPath('error')->assertDontSee('javascript:', false)->assertDontSee('<script>', false);
        $base = HelpArticle::where('slug', 'cover-art')->firstOrFail();
        $fields = [
            'help_topic_id' => $base->help_topic_id, 'slug' => $base->slug, 'title' => 'Couverture de test',
            'body' => '**Corps de test**', 'sort_order' => 42, 'locale' => 'fa', 'published' => 0,
            'popular' => 1, 'related_article_ids' => [$base->id], 'error_keys' => ['no_image'],
        ];
        $this->post(route('admin.help.articles.store'), $fields)->assertSessionHas('success');
        $article = HelpArticle::where('slug', $base->slug)->where('locale', 'fa')->firstOrFail();
        $this->get(route('admin.help.articles.edit', $article))->assertOk()->assertSee('Helpful Yes / No');
        $this->get('/help?q=Couverture')->assertDontSee($fields['title']);
        $this->put(route('admin.help.articles.update', $article), array_replace($fields, ['published' => 1, 'sort_order' => 3]))
            ->assertSessionHas('success', 'Article saved and published.');
        $this->assertSame(3, (int) $article->fresh()->sort_order);
        $this->get($article->publicUrl())->assertSee('Cover art');
        $this->get($article->publicUrl().'?lang=fa')->assertSee($fields['title']);
        $this->get('/help?lang=fa&q=Couverture')->assertSee($fields['title']);
        $this->put(route('admin.help.articles.update', $article), $fields)->assertSessionHas('success', 'Article saved as a draft.');
        $this->assertFalse($article->fresh()->published);
    }

    public function test_failed_song_shows_its_catalog_help_link(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $clip = Clip::create(['user_id' => $owner->id, 'title' => 'Help link fixture', 'slug' => 'help-link-fixture', 'status' => 'failed']);
        $job = GenerationJob::create([
            'user_id' => $owner->id, 'clip_id' => $clip->id, 'status' => 'failed',
            'job_class' => GenerateSongJob::class, 'error_message' => 'timeout',
        ]);
        $url = GenerationErrorCatalog::helpUrl('timeout');
        $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()->assertSee('How to fix this')
            ->assertSee('href="'.$url.'"', false);
        $this->get(route('progress.show', $job))->assertOk()
            ->assertViewHas('state', fn (array $state) => $state['failure_presentation']['help_url'] === $url);
    }

    public function test_all_error_keys_and_live_placeholders(): void
    {
        $specific = ['provider_rejected' => 'lyrics-not-accepted', 'timeout' => 'song-taking-a-long-time', 'no_image' => 'cover-art', 'billing_insufficient_credits' => 'buying-credits'];
        foreach (array_keys(GenerationErrorCatalog::MESSAGES) as $key) {
            $article = HelpArticle::where('slug', $specific[$key] ?? 'error-message')->firstOrFail();
            $this->get(GenerationErrorCatalog::helpUrl($key))->assertRedirect($article->publicUrl());
        }
        $cover = HelpArticle::where('slug', 'cover-art')->firstOrFail();
        $this->get(GenerationErrorCatalog::helpUrl('timeout', 'cover'))->assertRedirect($cover->publicUrl());
        $buying = HelpArticle::where('slug', 'buying-credits')->firstOrFail();
        $general = HelpArticle::where('slug', 'error-message')->firstOrFail();
        $this->get(GenerationErrorCatalog::helpUrl('billing_insufficient_credits', 'cover'))->assertRedirect($buying->publicUrl());
        $this->get(GenerationErrorCatalog::helpUrl('billing_reservation_error', 'cover'))->assertRedirect($general->publicUrl());
        app(AdminSettingsService::class)->set('credit_cost_song_30', 27);
        $cost = HelpArticle::where('slug', 'credit-costs')->firstOrFail();
        $this->get($cost->publicUrl())->assertOk()->assertSee('27 credits')->assertDontSee('{{song_30}}');
        CreditPackage::create(['name' => 'Fixture', 'credits' => 212, 'price_cents' => 1755, 'currency' => 'usd', 'is_active' => true, 'sort_order' => 1]);
        $packages = HelpArticle::where('slug', 'buying-credits')->firstOrFail();
        $this->get($packages->publicUrl())->assertOk()->assertSee('212 credits — USD 17.55')->assertDontSee('{{packages}}');
    }
}
