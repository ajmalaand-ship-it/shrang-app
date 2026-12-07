<?php

namespace Tests\Feature;

use App\Models\Clip;
use App\Models\ClipFeature;
use App\Models\CreditPackage;
use App\Models\User;
use App\Services\HomepageContent;
use App\Services\LanguageService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class WorldHomepageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32)), 'analytics.posthog_token' => null]);
        Http::preventStrayRequests();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
    }

    public function test_world_hero_chips_and_pricing_use_live_data(): void
    {
        $languageCount = count(app(LanguageService::class)->generationLanguages());
        DB::table('admin_settings')->upsert([
            ['key' => 'free_tier_bonus', 'value' => '36', 'cast' => 'int', 'label' => 'Bonus'],
            ['key' => 'credit_cost_song_60', 'value' => '11', 'cast' => 'int', 'label' => 'Song cost'],
        ], ['key'], ['value']);
        CreditPackage::create(['name' => 'Example pack', 'credits' => 57, 'price_cents' => 625, 'currency' => 'USD', 'is_active' => true]);

        $this->withSession(['locale' => 'ps'])->get('/')->assertOk()
            ->assertSee('lang="en" dir="ltr"', false)
            ->assertSeeInOrder(['AI music studio for everyone', 'Turn your words into songs — in your language.', 'پښتو', 'دری', 'اردو', 'العربية', 'हिन्दी', 'English', '+ '.($languageCount - 6).' more'])
            ->assertSee("<title>Shrang — AI Song Maker in $languageCount Languages</title>", false)
            ->assertSee('<meta name="description" content="Turn poems and lyrics into finished songs with covers and reels. Write your own words or let Shrang write them — in '.$languageCount.' languages.">', false)
            ->assertSee("Paste a poem, write your own lyrics, or let Shrang write them for you. Get a finished song with a cover and a ready-to-post reel — in $languageCount languages, in minutes.")
            ->assertSee('Create a song')->assertSee('Hear what Shrang makes')
            ->assertSee('36 free credits · No subscription · Your songs stay private')
            ->assertSeeInOrder(['Songs made with Shrang', 'Explore Discover →', 'From words to a finished song in three steps', 'Bring your words', 'Choose your sound', 'Share it everywhere', "Create in $languageCount languages", 'Simple, pay-as-you-go pricing', 'Every story deserves a song.'])
            ->assertSee('Paste a poem or lyrics — or describe an idea and Shrang writes the lyrics for you.')
            ->assertSee('Pick a style and a voice. Shrang composes the music and sings your words.')
            ->assertSee('Download your song, cover and a vertical reel, ready for Instagram, TikTok and YouTube Shorts.')
            ->assertSee('Write in the language you think in. Shrang sings it back.')
            ->assertSee('New accounts can get 36 free credits. Top up only when you need more — no subscription, no commitment.')
            ->assertSeeInOrder(['Every story deserves a song.', 'New accounts can get 36 free credits.', 'Create a song', 'Turn your words into songs, in your language.'])
            ->assertSee('One 60-second song with cover = 11 credits')
            ->assertSee('Example pack')->assertSee('57 credits')->assertSee('$6.25')
            ->assertSee('/create?lang=ur')->assertSee('/create?lang=ja')
            ->assertDontSee('شرنګ')->assertDontSee('data-home-suggestion');

        $this->mock(LanguageService::class, function ($mock): void {
            $mock->shouldReceive('generationLanguages')->once()->andReturn([
                'ps' => ['native' => 'پښتو', 'english' => 'Pashto'],
                'en' => ['native' => 'English', 'english' => 'English'],
                'ur' => ['native' => 'اردو', 'english' => 'Urdu'],
                'de' => ['native' => 'Deutsch', 'english' => 'German'],
            ]);
            $mock->shouldReceive('resolveInterface')->andReturn('en');
            $mock->shouldReceive('getDirection')->andReturn(\App\Enums\ScriptDirection::Ltr);
        });
        $this->get('/')->assertOk()->assertSee('Create in 4 languages')->assertSee('AI Song Maker in 4 Languages')->assertSee('+ 1 more');
    }

    public function test_world_replacement_copy_comes_from_translation_keys(): void
    {
        $keys = [
            'seo.home.meta_title', 'seo.home.meta_description', 'pages.home.hero_eyebrow',
            'pages.home.hero_headline', 'pages.home.hero_sub', 'pages.home.create_song_cta',
            'pages.home.hero_listen', 'pages.home.hero_promise', 'pages.home.featured_title',
            'pages.home.featured_explore', 'pages.home.how_title', 'pages.home.step1_title',
            'pages.home.step1_text', 'pages.home.step2_title', 'pages.home.step2_text',
            'pages.home.step3_title', 'pages.home.step3_text', 'pages.home.langs_title',
            'pages.home.langs_tagline', 'pages.home.pricing_title', 'pages.home.pricing_sub',
            'pages.home.cta_title', 'pages.home.free_desc', 'pages.home.footer_tagline',
        ];
        $translations = [];
        foreach ($keys as $key) {
            Lang::get($key, [], 'en');
            $translations[$key] = 'Translated homepage marker '.$key;
        }
        Lang::addLines($translations, 'en');

        $response = $this->get('/')->assertOk();
        foreach ($translations as $text) {
            $response->assertSee($text);
        }
    }

    public function test_member_gets_existing_buttons_and_language_chip_prefills_create(): void
    {
        $this->get('/create?lang=ur')->assertRedirect(route('login'))
            ->assertSessionHas('url.intended', route('create', ['lang' => 'ur']));
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($user)->get('/')->assertOk()
            ->assertSee('Create a song')->assertSee('My Clips')->assertDontSee('Hear what Shrang makes');
        $response = $this->get('/create?lang=ur')->assertOk()->assertViewHas('prefilledSongLanguage', 'ur');
        self::assertMatchesRegularExpression('/name="language" value="ur"\s+checked/', $response->getContent());
        $this->get('/create?lang[]=ur')->assertOk()->assertViewHas('prefilledSongLanguage', null);
    }

    public function test_discover_filters_and_homepage_curation_use_only_eligible_content(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $english = $this->clip($admin, 'English legacy example', 'en');
        $urdu = $this->clip($admin, 'Urdu curated example', 'ur');
        $german = $this->clip($admin, 'German curated example', 'de');
        $private = $this->clip($admin, 'Private sample', 'ur', 'private');
        foreach ([$english, $german] as $clip) {
            ClipFeature::create(['clip_id' => $clip->id, 'featured_by' => $admin->id, 'is_pinned' => $clip->is($english), 'featured_at' => now()]);
        }
        $this->get('/')->assertOk()->assertSee($english->slug)->assertDontSee($urdu->slug);
        self::assertSame($english->id, app(HomepageContent::class)->forPage('world')['heroClip']->id);
        $this->get('/discover')->assertOk()->assertSee($english->slug)->assertSee($german->slug);
        $this->get('/discover?lang=de')->assertOk()->assertSee($german->slug)->assertDontSee($english->slug);
        $this->get('/discover?language=de')->assertOk()->assertSee($german->slug)->assertDontSee($english->slug);

        $this->actingAs($admin)->get('/admin/discover?homepage=ur')->assertOk()
            ->assertSee('World page')->assertSee('Featured hero reel')->assertSee('Private sample');
        $save = route('admin.discover.homepage');
        $this->post($save, ['scope' => 'ur', 'hero' => $english->id])->assertSessionHasErrors('hero');
        $this->post($save, ['scope' => 'ur', 'hero' => $urdu->id, 'songs' => [$urdu->id]])->assertSessionHasNoErrors();
        $this->post($save, ['scope' => 'world', 'hero' => $german->id, 'songs' => [$urdu->id, $english->id]])->assertSessionHasNoErrors();
        self::assertSame($urdu->id, app(HomepageContent::class)->forPage('ur')['heroClip']->id);
        $this->get('/')->assertOk()->assertSeeInOrder([$german->slug, $urdu->slug, $english->slug])
            ->assertSee('autoplay muted loop playsinline', false);
        $german->update(['visibility' => 'private']);
        $this->get('/')->assertOk()->assertDontSee($german->slug);
        self::assertSame($english->id, app(HomepageContent::class)->forPage('world')['heroClip']->id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'homepage.featured.updated']);
        Http::assertNothingSent();
    }

    public function test_suggestion_only_gets_a_candidate_when_a_named_translation_route_exists(): void
    {
        config(['homepage.translated_routes' => ['ur' => 'test.home-urdu']]);
        $this->get('/')->assertOk()->assertDontSee('data-home-suggestion');
        Route::get('/ur-home-test', fn () => 'Synthetic test route')->name('test.home-urdu');
        Route::getRoutes()->refreshNameLookups();
        $this->get('/')->assertOk()->assertSee('data-home-suggestion')->assertSee('/ur-home-test');
    }

    private function clip(User $owner, string $title, string $language, string $visibility = 'public'): Clip
    {
        $clip = Clip::create([
            'user_id' => $owner->id, 'title' => $title, 'slug' => \Illuminate\Support\Str::slug($title),
            'language' => $language, 'visibility' => $visibility, 'status' => 'ready', 'moderation_status' => 'active',
        ]);
        foreach (['reel_video', 'song_audio'] as $type) {
            $clip->mediaAssets()->create([
                'user_id' => $owner->id, 'type' => $type, 'storage_disk' => 'public', 'storage_key' => "$clip->slug/$type",
                'is_primary' => true, 'lifecycle_status' => 'ready',
            ]);
        }

        return $clip;
    }
}
