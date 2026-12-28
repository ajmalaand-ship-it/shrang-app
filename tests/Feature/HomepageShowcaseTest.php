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
use Tests\TestCase;

final class HomepageShowcaseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
        Http::preventStrayRequests();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
    }

    public function test_afghan_pages_include_legacy_songs_and_keep_iranian_songs_separate(): void
    {
        app(LanguageService::class)->setInterfaceEnabled('fa', true);
        $admin = User::factory()->create(['credit_balance' => 100, 'role' => 'admin', 'is_active' => true, 'preferred_language' => 'en']);
        $afghan = $this->clip($admin, 'Afghan example', 'fa_af');
        $legacy = $this->clip($admin, 'Legacy example', 'fa');
        $iranian = $this->clip($admin, 'Iranian example', 'fa_ir');

        $home = $this->get('/fa')->assertOk()->assertSee('دری / فارسی (افغانستان)');
        self::assertEqualsCanonicalizing([$afghan->id, $legacy->id], $home->viewData('featured')->modelKeys());
        foreach (['/fa/discover', '/fa/discover?lang=fa_ir'] as $path) {
            $this->get($path)->assertOk()->assertSee($afghan->slug)->assertSee($legacy->slug)
                ->assertDontSee($iranian->slug)->assertSee('دری / فارسی (افغانستان)');
        }

        $this->actingAs($admin)->get('/admin/languages')->assertOk()->assertSee('Dari / Farsi (Afghanistan)')
            ->assertSee('Farsi (Iran)');
        $this->get('/account')->assertOk()->assertSee('دری / فارسی (افغانستان)');
        foreach (['/create', '/about', '/discover', '/admin/ai', '/admin/ai/lyrics-writer', '/admin/discover'] as $path) {
            $this->get($path)->assertOk()->assertSee('Dari / Farsi (Afghanistan)')->assertSee('Farsi (Iran)');
        }
        $this->get('/create')->assertSee('فارسی (ایران)');
    }

    public function test_homepage_hero_languages_and_pricing_use_live_data(): void
    {
        DB::table('admin_settings')->upsert([
            ['key' => 'free_tier_bonus', 'value' => '36', 'cast' => 'int', 'label' => 'Bonus'],
            ['key' => 'credit_cost_song_180', 'value' => '11', 'cast' => 'int', 'label' => 'Song cost'],
        ], ['key'], ['value']);
        CreditPackage::create(['name' => 'Example pack', 'credits' => 57, 'price_cents' => 625, 'currency' => 'USD', 'is_active' => true]);

        foreach (array_diff(array_keys(config('interface.locales')), ['en']) as $locale) {
            app(LanguageService::class)->setInterfaceEnabled($locale, true);
        }
        $this->withSession(['locale' => 'ps'])->get('/')->assertOk()
            ->assertSee('lang="en" dir="ltr"', false)
            ->assertSeeInOrder(['AI music studio for everyone', 'Turn your words into a song', 'Hear examples', 'Choose your language', 'English', 'پښتو', 'دری', 'اردو', 'العربية', 'हिन्दी'])
            ->assertDontSee('home-hero__languages', false)
            ->assertSee('<title>Make a song from your poem | Shrang</title>', false)
            ->assertSee('<meta name="description" content="Turn your poem or lyrics into a song with vocals and music. Choose a style and a voice, then download your song, cover and reel.">', false)
            ->assertSee('Paste a poem or lyrics, or let Shrang write them. Get a song with its cover and a reel, ready to post.')
            ->assertSee('Create a song')->assertSee('Hear examples')
            ->assertSee('Your first full song is free · No subscription · You choose who can listen')
            ->assertSeeInOrder(['Songs made with Shrang', 'Explore Discover →', 'From words to a finished song in three steps', 'Bring your words', 'Choose your sound', 'Share it everywhere', 'Simple, pay-as-you-go pricing', 'Every story deserves a song.'])
            ->assertSee('Paste a poem or lyrics — or describe an idea and Shrang writes the lyrics for you.')
            ->assertSee('Pick a style and a voice. Shrang composes the music and sings your words.')
            ->assertSee('Download your song, cover and a vertical reel, ready for Instagram, TikTok and YouTube Shorts.')
            ->assertDontSee('Choose your song language')
            ->assertSee('New accounts can get 36 free credits. Top up only when you need more — no subscription, no commitment.')
            ->assertSeeInOrder(['Every story deserves a song.', 'Your first full song is free.', 'Create a song', 'Turn your words into songs, in your language.'])
            ->assertDontSee('One 60-second song with cover = 11 credits')
            ->assertSee('Example pack')->assertSeeInOrder(['57 credits', '5 full 3-minute songs'])->assertSee('$6.25')
            ->assertSee(url('/ur'))->assertSee(url('/ja'))
            ->assertDontSee('شرنګ')->assertDontSee('data-home-suggestion');

        app(LanguageService::class)->setInterfaceEnabled('de', false);
        $this->get('/')->assertOk()->assertSee('Choose your language')->assertDontSee('data-locale="de"', false);
    }

    public function test_homepage_replacement_copy_comes_from_translation_keys(): void
    {
        $keys = [
            'seo.home.meta_title', 'seo.home.meta_description', 'pages.home.hero_eyebrow',
            'pages.home.hero_headline', 'pages.home.hero_sub', 'pages.home.create_song_cta',
            'pages.home.hero_listen', 'pages.home.hero_promise', 'pages.home.featured_title',
            'pages.home.featured_explore', 'pages.home.how_title', 'pages.home.step1_title',
            'pages.home.step1_text', 'pages.home.step2_title', 'pages.home.step2_text',
            'pages.home.step3_title', 'pages.home.step3_text', 'pages.home.langs_title',
            'pages.home.pricing_title', 'pages.home.pricing_sub',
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

    public function test_guest_homepage_create_links_use_local_registration_and_resume_after_login(): void
    {
        foreach (array_keys(config('interface.locales')) as $locale) {
            if ($locale !== 'en') {
                app(LanguageService::class)->setInterfaceEnabled($locale, true);
            }
            $prefix = $locale === 'en' ? '' : '/'.$locale;
            $page = $this->get($prefix ?: '/')->assertOk();
            foreach (app(LanguageService::class)->interfaceLocales() as $code => $profile) {
                $page->assertSee('href="'.url($code === 'en' ? '/' : '/'.$code). '">'.$profile['name'].'</a>', false);
            }
            $page->assertSee('href="'.url($prefix.'/register').'"', false);
            $page->assertDontSee('data-bed-home');
            self::assertSame(2, substr_count($page->getContent(), 'href="'.url($prefix.'/register?mode=bed').'"'));
            self::assertDoesNotMatchRegularExpression('~href="[^"]*/create(?:[?"]|$)~', $page->getContent());
        }
        $this->get('/ar/register?lang=ar')->assertOk()->assertSee('lang="ar"', false)
            ->assertSessionHas('url.intended', route('create', ['lang'=>'ar']));
        $this->get('/ar/login')->assertOk();
        $user = User::factory()->create(['is_active'=>true, 'password'=>bcrypt('fixture-pass')]);
        $this->post('/ar/login', ['email'=>$user->email, 'password'=>'fixture-pass'])
            ->assertRedirect(route('create', ['lang'=>'ar']))->assertSessionMissing('url.intended');
    }

    public static function interfaces(): iterable
    {
        foreach (array_keys((require __DIR__.'/../../config/interface.php')['locales']) as $locale) {
            yield $locale => [$locale];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('interfaces')]
    public function test_guest_links_preserve_public_page_language_and_destination(string $locale): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Mail::fake();
        \Illuminate\Support\Facades\Notification::fake();
        $this->mock(\App\Services\TurnstileVerifier::class)->shouldReceive('passes')->andReturnTrue();
        if ($locale !== 'en') {
            app(LanguageService::class)->setInterfaceEnabled($locale, true);
        }
        $prefix = $locale === 'en' ? '' : '/'.$locale;
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $clip = $this->clip($admin, 'Public sample', 'en');
        ClipFeature::create(['clip_id' => $clip->id, 'featured_by' => $admin->id, 'featured_at' => now()]);
        $register = url($prefix.'/register');
        $login = url($prefix.'/login');
        $create = $locale === 'fa-ir' ? url('/fa-ir/create') : route('create');
        $guest = $locale === 'en' ? $login : $register;
        foreach (['', '/pricing', '/register', '/login', '/forgot-password', '/reset-password/example',
            '/terms', '/privacy', '/player/'.$clip->slug, '/discover', '/about', '/help', '/support'] as $path) {
            $source = url($prefix.$path);
            $page = $this->get($source)->assertOk();
            preg_match_all('~href="([^"]+)"~', $page->getContent(), $matches);
            $links = array_unique(array_map('html_entity_decode', $matches[1]));
            self::assertContains($path === '' ? $register : $create, $links, $source);
            if (! in_array($path, ['/register', '/login', '/forgot-password', '/reset-password/example'], true)) {
                self::assertContains(($path === '' ? $register : $create).'?mode=bed', $links, $source);
            }
            foreach ($links as $url) {
                if (str_starts_with($url, $register.'?')) {
                    $this->get($url)->assertOk()->assertSessionHas('url.intended', route('create').'?'.parse_url($url, PHP_URL_QUERY));
                } elseif (preg_match('~^/(?:fa-ir/)?(create|credits)(/|$)~', parse_url($url, PHP_URL_PATH) ?? '')) {
                    $this->get($url, ['Referer' => $source])->assertRedirect($guest)->assertSessionHas('url.intended', $url);
                    $this->get($guest)->assertOk()->assertSee('lang="'.$locale.'"', false)->assertSessionHas('url.intended', $url);
                }
            }
        }

        $package = CreditPackage::create(['name' => 'Sample', 'price_cents' => 299, 'credits' => 50, 'currency' => 'USD', 'is_active' => true]);
        foreach ([route('gifts.create', $package), route('credits', ['ask' => $package->id])] as $url) {
            $this->get($url, ['Referer' => url($prefix.'/pricing')])->assertRedirect($guest)->assertSessionHas('url.intended', $url);
        }

        // No Referer header, as with a restrictive browser policy.
        $this->get($prefix.'/pricing')->assertOk();
        $bed = $create.'?mode=bed';
        $this->get($bed)->assertRedirect($guest);
        $this->get($guest)->assertOk();
        $user = User::factory()->create(['is_active' => true, 'password' => bcrypt('fixture-pass')]);
        $this->post($login, ['email' => $user->email, 'password' => 'fixture-pass'])->assertRedirect($bed);
        $this->get($prefix.'/pricing')->assertOk()->assertSee('href="'.$bed.'"', false);
        $this->get($bed)->assertOk();
        $this->get('/create')->assertOk();

        auth()->logout();
        $this->get('/create', ['Referer' => url('/pricing')])->assertRedirect(route('login'));
        $this->get('/create', ['Referer' => 'https://example.org/pt/pricing'])->assertRedirect(route('login'));
        $this->get($create, ['Referer' => url($prefix.'/register')])->assertRedirect($guest);
        $this->get($register)->assertOk();
        if ($locale !== 'en') {
            cache()->forget("admin_setting:".\App\Services\EmailVerificationPolicy::MASTER);
            \App\Models\AdminSetting::updateOrCreate(['key' => \App\Services\EmailVerificationPolicy::MASTER], [
                'value' => '1', 'cast' => 'bool', 'group' => 'verification', 'label' => 'Verification',
            ]);
        }
        $signup = $this->post($register, [
            'name' => 'Sample Listener', 'email' => 'sample@example.test',
            'password' => 'fixture-pass', 'password_confirmation' => 'fixture-pass',
        ]);
        if ($locale === 'en') {
            $signup->assertRedirect($create);
            return;
        }
        $signup->assertRedirect(route('verification.notice'));
        $newUser = User::where('email', 'sample@example.test')->sole();
        $this->get(\Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $newUser->id, 'hash' => sha1($newUser->getEmailForVerification()),
        ]))->assertRedirect($create)->assertSessionMissing('url.intended');
    }

    public function test_member_gets_existing_buttons_and_language_chip_opens_home_and_create_accepts_prefill(): void
    {
        app(LanguageService::class)->setInterfaceEnabled('ur', true);
        $this->get('/create?lang=ur')->assertRedirect(route('login'))
            ->assertSessionHas('url.intended', route('create', ['lang' => 'ur']));
        $user = User::factory()->create(['credit_balance' => 100, 'role' => 'admin', 'is_active' => true]);
        $this->actingAs($user)->get('/')->assertOk()
            ->assertSee('Create a song')->assertSee('My Clips')->assertDontSee('Hear examples')
            ->assertSee(url('/ur'))->assertSee('/create?mode=bed');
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
        self::assertNull(app(HomepageContent::class)->forPage('en')['heroClip']);
        $this->get('/discover')->assertOk()->assertSee($english->slug)->assertSee($german->slug);
        $this->get('/discover?lang=')->assertOk()->assertSee($english->slug)->assertSee($german->slug);
        $this->get('/discover?lang=de')->assertOk()->assertSee($german->slug)->assertDontSee($english->slug);
        $this->get('/discover?language=de')->assertOk()->assertSee($german->slug)->assertDontSee($english->slug);

        $this->actingAs($admin)->get('/admin/discover?homepage=ur')->assertOk()
            ->assertDontSee('World page')->assertSee('On this homepage now')->assertDontSee('Private sample');
        $save = route('admin.discover.homepage');
        $this->post($save, ['scope' => 'ur', 'hero' => $english->id, 'songs' => []])->assertSessionHasErrors('songs');
        $this->post($save, ['scope' => 'ur', 'hero' => $urdu->id, 'songs' => [$urdu->id]])->assertSessionHasNoErrors();
        $this->post($save, ['scope' => 'en', 'hero' => $german->id, 'songs' => [$urdu->id, $english->id]])->assertSessionHasErrors('songs');
        self::assertSame([$urdu->id], app(HomepageContent::class)->forPage('ur')['featured']->modelKeys());
        $this->get('/')->assertOk()->assertSee($english->slug)->assertDontSee($urdu->slug)->assertDontSee($german->slug);
        $picker = $this->get('/admin/discover?tab=homepage')->assertOk()->assertDontSee('World page')->assertSee('Main / English');
        self::assertSame('en', $picker->viewData('scope'));
        $picker->assertSee($english->title)->assertDontSee($urdu->title)->assertDontSee($german->title);
        $this->postJson($save, ['scope' => 'world', 'hero' => $german->id])->assertUnprocessable()
            ->assertJsonValidationErrors('scope');
        $german->update(['visibility' => 'private']);
        $this->get('/')->assertOk()->assertDontSee($german->slug);
        self::assertNull(app(HomepageContent::class)->forPage('en')['heroClip']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'homepage.featured.updated']);
        Http::assertNothingSent();
    }

    public function test_language_homepages_and_discover_use_separate_admin_selections(): void
    {
        foreach (['ar', 'ps'] as $locale) {
            app(LanguageService::class)->setInterfaceEnabled($locale, true);
        }
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $english = $this->clip($admin, 'English general song', 'en');
        $pashto = $this->clip($admin, 'Pashto Showcase song', 'ps');
        $arabic = $this->clip($admin, 'Arabic first assigned song', 'ar');
        $second = $this->clip($admin, 'Arabic second assigned song', 'ar');
        $english->forceFill(['created_at' => now()->subMinutes(3)])->save();
        $pashto->forceFill(['created_at' => now()->subMinutes(4)])->save();
        $arabic->forceFill(['created_at' => now()->subMinute()])->save();
        $second->forceFill(['created_at' => now()->subMinutes(2)])->save();
        foreach ([$english, $pashto] as $clip) {
            ClipFeature::create(['clip_id' => $clip->id, 'featured_by' => $admin->id,
                'is_pinned' => $clip->is($english), 'featured_at' => now()]);
        }
        app(HomepageContent::class)->save('ar', $second->id, [$arabic->id, $second->id], $admin->id);

        $home = $this->get('/ar')->assertOk();
        self::assertNull($home->viewData('heroClip'));
        self::assertSame([$arabic->id, $second->id], $home->viewData('featured')->modelKeys());
        $this->get('/ar/discover')->assertOk()->assertSee($arabic->slug)->assertSee($second->slug)
            ->assertDontSee($english->slug)->assertDontSee($pashto->slug);
        $this->get('/ar/player/'.$arabic->slug)->assertOk();
        $listedArabic = $this->clip($admin, 'Arabic Discover reel', 'ar');
        ClipFeature::create(['clip_id' => $listedArabic->id, 'featured_by' => $admin->id, 'sort_order' => 3]);
        ClipFeature::where('clip_id', $english->id)->update(['sort_order' => 1]);
        ClipFeature::where('clip_id', $pashto->id)->update(['sort_order' => 2]);
        foreach (['/discover' => [$listedArabic, $arabic, $second, $english, $pashto], '/ar/discover' => [$listedArabic, $arabic, $second],
                     '/ps/discover' => [$pashto]] as $route => $order) {
            self::assertSame(array_map(fn (Clip $clip) => $clip->id, $order),
                $this->get($route)->assertOk()->viewData('clips')->pluck('id')->all());
        }
        $this->get('/ar/discover?lang=en&type=bed&sort=latest')->assertOk()->assertSeeInOrder([$listedArabic->slug, $arabic->slug])
            ->assertDontSee($english->slug)->assertSee('data-discover-all-languages', false)
            ->assertDontSee('name="lang"', false);
        $second->mediaAssets()->where('type', 'reel_video')->update(['is_primary' => false]);
        $heroWithoutReel = $this->get('/ar')->assertOk()->assertDontSee('id="hero-reel"', false);
        self::assertNull($heroWithoutReel->viewData('heroClip'));
        $this->actingAs($admin)->get('/admin/discover?homepage=ar')->assertOk()
            ->assertSee('On this homepage now')->assertSee($second->id);

        $this->get('/ps')->assertOk()->assertSee($pashto->slug)->assertDontSee($english->slug);
        $this->get('/ps/discover')->assertOk()->assertSee($pashto->slug)->assertDontSee($english->slug);
        $this->get('/')->assertOk()->assertSee($english->slug)->assertDontSee($pashto->slug);
        $this->get('/discover')->assertOk()->assertSeeInOrder([$english->slug, $pashto->slug]);

        $pashto->update(['visibility' => 'private']);
        $this->get('/ps')->assertOk()->assertSee(trans('showcase_public.empty', [], 'ps'))->assertSee('href="'.route('discover').'"', false)
            ->assertDontSee($english->slug)->assertDontSee($pashto->slug)->assertDontSee('data-showcase-card', false);
        $this->get('/ps/discover')->assertOk()->assertSee(trans('showcase_public.empty', [], 'ps'))
            ->assertDontSee($english->slug)->assertDontSee($pashto->slug)->assertDontSee('class="discover-grid"', false);
        Http::assertNothingSent();
    }

    public function test_hindi_uses_its_own_songs_and_preserves_the_audio_fallback(): void
    {
        app(LanguageService::class)->setInterfaceEnabled('hi', true);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $homepage = app(HomepageContent::class);
        $first = $this->clip($admin, 'Hindi audio first', 'hi');
        $first->mediaAssets()->where('type', 'reel_video')->delete();
        $local = $this->clip($admin, 'Hindi catalog reel', 'hi');
        $blocked = $this->clip($admin, 'Hindi blocked reel', 'hi');
        $private = $this->clip($admin, 'Hindi private reel', 'hi', 'private');
        foreach ([$local, $blocked, $private] as $clip) {
            $clip->update(['lyrics_public' => true]);
            $clip->generationJobs()->create(['user_id' => $admin->id,
                'job_class' => \App\Jobs\GenerateSongJob::class, 'status' => 'done']);
        }
        ClipFeature::create(['clip_id' => $blocked->id, 'is_blocked' => true, 'featured_by' => $admin->id]);
        $english = $this->clip($admin, 'English page reel', 'en');
        $pashto = $this->clip($admin, 'Pashto on English page', 'ps');
        $homepage->save('en', null, [$english->id], $admin->id);
        $homepage->save('hi', null, [$first->id], $admin->id);

        $local->forceFill(['created_at' => now()->subDay()])->save();
        foreach (range(1, 7) as $i) {
            $this->clip($admin, 'Hindi fill '.$i, 'hi');
        }
        $page = $this->get('/hi')->assertOk()->assertDontSee('<video', false)->assertSee($local->slug)
            ->assertDontSee($blocked->slug)->assertDontSee($private->slug);
        self::assertSame($local->id, $page->viewData('heroClip')->id);
        self::assertCount(8, $page->viewData('featured'));
        self::assertSame($first->id, $page->viewData('featured')->first()->id);
        self::assertNotContains($local->id, $page->viewData('featured')->modelKeys());
        self::assertSame(9, substr_count($page->getContent(), 'data-row-play='));
        $page->assertDontSee('<audio', false)->assertDontSee($english->slug)->assertDontSee($pashto->slug);
    }

    public function test_home_and_discover_share_translated_icon_only_card_controls(): void
    {
        $owner = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        foreach (['en', 'hi', 'ps'] as $language) {
            if ($language !== 'en') {
                app(LanguageService::class)->setInterfaceEnabled($language, true);
            }
            $clip = $this->clip($owner, 'Card '.$language, $language);
            ClipFeature::create(['clip_id' => $clip->id, 'featured_by' => $owner->id, 'featured_at' => now()]);
            $clip->update(['lyrics_public' => true]);
            $clip->generationJobs()->create(['user_id' => $owner->id,
                'job_class' => \App\Jobs\GenerateSongJob::class, 'status' => 'done']);
            $prefix = $language === 'en' ? '' : '/'.$language;
            foreach ([$prefix ?: '/', $prefix.'/discover'] as $url) {
                $this->get($url)->assertOk()
                    ->assertSee('class="ws-play" data-row-play', false)
                    ->assertSee('aria-label="'.__('ui.common.play', [], $language).'" aria-pressed="false"', false)
                    ->assertSee('data-pause="'.__('ui.common.pause', [], $language).'"', false)
                    ->assertDontSee('<video', false)
                    ->assertDontSee('data-showcase-label', false);
            }
        }
    }

    public function test_homepage_uses_the_language_url_without_a_browser_suggestion(): void
    {
        app(LanguageService::class)->setInterfaceEnabled('ps', true);
        $this->withHeader('Accept-Language', 'ps')->get('/')->assertOk()
            ->assertSee('lang="en" dir="ltr"', false)->assertDontSee('data-home-suggestion');
        $this->get('/ps')->assertOk()->assertSee('lang="ps" dir="rtl"', false);
    }

    public function test_admin_catalog_publishes_only_generated_admin_songs_and_allows_studio_privacy(): void
    {
        \Illuminate\Support\Facades\Storage::fake('media_private');
        app(LanguageService::class)->setInterfaceEnabled('ar', true);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $normal = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $song = $this->clip($admin, 'Admin catalogue title', 'ar', 'private');
        $other = $this->clip($normal, 'Private member song', 'ar', 'private');
        foreach ([$song, $other] as $clip) {
            $clip->generationJobs()->create(['user_id' => $clip->user_id, 'job_class' => \App\Jobs\GenerateSongJob::class,
                'ai_provider' => 'lyria', 'status' => 'done']);
            $clip->forceFill(['lyrics_input' => 'Rare example lyric for the catalog', 'lyrics_public' => false])->save();
            foreach ($clip->mediaAssets as $asset) {
                $asset->update(['storage_disk' => 'media_private']);
                \Illuminate\Support\Facades\Storage::disk('media_private')->put($asset->storage_key, 'synthetic playback bytes');
            }
        }

        $this->artisan('songs:publish-admin-library')->expectsOutput('Would publish: 1')->assertSuccessful();
        $this->assertSame('private', $song->fresh()->visibility);
        $this->artisan('songs:publish-admin-library', ['--apply' => true])->expectsOutput('Published: 1')->assertSuccessful();
        $this->assertSame('private', $other->fresh()->visibility);

        $this->get('/ar/discover')->assertOk()->assertSee($song->slug)->assertDontSee($other->slug);
        $this->get('/ar/discover')->assertSee('href="'.url('/ar/player/'.$song->slug).'"', false);
        $this->get('/ar/discover?sort=latest')->assertOk()->assertSee($song->slug)->assertDontSee($other->slug);
        foreach (['catalogue', 'Rare example lyric'] as $term) {
            $this->get('/ar/discover?'.http_build_query(['q' => $term]))->assertOk()
                ->assertSee($song->slug)->assertDontSee($other->slug);
        }
        $this->get('/ar/player/'.$song->slug)->assertOk()->assertHeaderMissing('X-Robots-Tag')
            ->assertSee('Rare example lyric')->assertSee('MusicRecording', false)->assertSee('rel="canonical"', false)
            ->assertSee('hreflang="x-default"', false)
            ->assertSee('rel="canonical" href="'.url('/ar/player/'.$song->slug).'"', false);
        $this->get('/player/'.$song->slug)->assertSee('Make a song from your own words')->assertSee(route('register'), false);
        $audio = $song->mediaAssets()->where('type', 'song_audio')->firstOrFail();
        $this->get($audio->delivery_url, ['Range' => 'bytes=0-3'])->assertStatus(206);
        $this->get('/player/'.$other->slug)->assertNotFound();
        $this->get('/sitemap.xml')->assertSee($song->slug)->assertDontSee($other->slug);

        $featuredMemberSong = $this->clip($normal, 'Manually featured member song', 'ar');
        ClipFeature::create(['clip_id' => $featuredMemberSong->id, 'featured_by' => $admin->id, 'featured_at' => now()]);
        $this->get('/player/'.$featuredMemberSong->slug)->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee($featuredMemberSong->slug);
        $this->get('/ar/discover?q=Manually')->assertDontSee($featuredMemberSong->slug);
        $featuredMemberSong->update(['lyrics_input' => 'Private test phrase', 'lyrics_public' => false]);
        $this->get('/ar/discover?q=Private+test+phrase')->assertDontSee($featuredMemberSong->slug);

        $this->actingAs($admin)->get(route('studio.show', $song))->assertOk()->assertSee(route('studio.admin-song-visibility', $song), false);
        $this->patch(route('studio.admin-song-visibility', $song), ['visibility' => 'private'])->assertRedirect();
        $this->get('/sitemap.xml')->assertDontSee($song->slug);
        $this->get('/ar/player/'.$song->slug)->assertNotFound();
        $this->artisan('songs:publish-admin-library', ['--apply' => true])->expectsOutput('Published: 0')->assertSuccessful();
        $this->actingAs($normal)->patch(route('studio.admin-song-visibility', $other), ['visibility' => 'public'])->assertRedirect();
        self::assertSame('public', $other->fresh()->visibility);
        Http::assertNothingSent();
    }

    public function test_iranian_pages_keep_song_catalogs_and_saved_preferences_separate(): void
    {
        $languages = app(LanguageService::class);
        $languages->setInterfaceEnabled('fa', true);
        $this->get('/fa-ir')->assertNotFound();
        $languages->setInterfaceEnabled('fa-ir', true);
        self::assertSame('fa', $languages->resolveInterface('fa_ir'));
        self::assertSame('fa-ir', $languages->resolveInterface('fa-ir'));
        $admin = User::factory()->create(['credit_balance' => 100, 'role' => 'admin', 'is_active' => true, 'preferred_language' => 'fa', 'song_language' => null]);
        $iran = $this->clip($admin, 'Iran example', 'fa_ir');
        $afghan = $this->clip($admin, 'Afghan example', 'fa_af');
        $legacy = $this->clip($admin, 'Legacy example', 'fa');
        $private = $this->clip($admin, 'Private example', 'fa_ir', 'private');
        $private->forceFill(['created_at' => now()->addMinute()])->save();

        $this->withHeader('Accept-Language', 'fa-IR')->get('/')->assertOk()->assertSee('lang="en"', false);
        $home = $this->get('/fa-ir')->assertOk()->assertSee('lang="fa-ir" dir="rtl"', false)
            ->assertSee('فارسی (ایران)')->assertSee('Vazirmatn');
        self::assertSame([$iran->id], $home->viewData('featured')->modelKeys());
        self::assertNull($home->viewData('heroClip'));
        foreach (['/fa-ir/discover', '/fa-ir/discover?lang=fa_af'] as $path) {
            $this->get($path)->assertOk()->assertSee($iran->slug)->assertDontSee($afghan->slug)
                ->assertDontSee($legacy->slug)->assertDontSee($private->slug);
        }
        $this->get('/fa/discover')->assertOk()->assertSee($afghan->slug)->assertSee($legacy->slug)->assertDontSee($iran->slug);
        $this->actingAs($admin)->get('/fa-ir')->assertOk()->assertSee(url('/fa-ir/create'));
        $this->get('/fa-ir/create')->assertOk()->assertViewHas('defaultSongLanguage', 'fa_ir')
            ->assertSee('data-draft-key="shrang.createV2.wizard.'.$admin->id.'.fa-ir"', false)
            ->assertSee('name="language" value="fa_ir" checked', false);
        $this->get('/fa-ir/dashboard')->assertOk()->assertSee(url('/fa-ir/studio/'.$iran->id));
        $this->get('/fa-ir/studio/'.$iran->id)->assertOk()->assertSee('lang="fa-ir"', false);
        $this->get('/fa-ir/account')->assertOk()->assertSee('فارسی (ایران)');
        self::assertSame('fa', $admin->fresh()->preferred_language);
        // Without a saved choice the latest ready song still supplies the fallback.
        $this->get('/create')->assertViewHas('defaultSongLanguage', 'fa_ir')
            ->assertSee('lang="fa"', false);
        $admin->forceFill(['song_language' => 'fa_af'])->save();
        $this->patch('/account/preferences', ['preferred_language' => 'fa-ir'])->assertSessionHasNoErrors();
        self::assertSame('fa-ir', $admin->fresh()->preferred_language);
        self::assertSame('fa_af', $admin->fresh()->song_language);
        $this->get('/create')->assertViewHas('defaultSongLanguage', 'fa_af');
        $this->get('/lang/fa?return=%2Ffa-ir%2Fcreate')->assertRedirect('/create');
        $this->get('/lang/fa-ir?return=%2Ffa%2Fpricing')->assertRedirect('/fa-ir/pricing');
    }

    public function test_each_homepage_and_editor_only_include_the_selected_language(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        foreach (config('interface.locales') as $locale => $profile) {
            if ($locale !== 'en') {
                app(LanguageService::class)->setInterfaceEnabled($locale, true);
            }
            $scope = $profile['song_default'];
            $songs[$locale] = $this->clip($admin, 'Example '.$scope, $scope);
        }
        $this->actingAs($admin);
        foreach ($songs as $locale => $song) {
            $page = $this->get($locale === 'en' ? '/' : '/'.$locale)->assertOk();
            self::assertSame([$song->id], $page->viewData('featured')->modelKeys(), $locale);
            $picker = $this->get('/admin/discover?homepage='.$song->language)->assertOk();
            self::assertSame([$song->id], $picker->viewData('songs')->modelKeys());
        }
    }

    public function test_public_rows_are_available_to_everyone_and_never_include_private_songs(): void
    {
        $admin = User::factory()->create(['role'=>'admin','is_active'=>true]);
        $song = $this->clip($admin, 'Synthetic public', 'en');
        $song->update(['title'=>'[Verse 1]', 'lyrics_input'=>"[Verse 1]\nExample for the compact title"]);
        $hidden = $this->clip($admin, 'Hidden example', 'en', 'private');
        ClipFeature::create(['clip_id'=>$song->id, 'featured_by'=>$admin->id, 'is_pinned'=>true]);
        foreach ([null, $admin, User::factory()->create(['role'=>'user','is_active'=>true])] as $user) {
            if ($user) {
                $this->actingAs($user);
            }
            foreach (['/', '/discover'] as $path) {
                $this->get($path)->assertOk()->assertDontSee($hidden->slug)
                    ->assertSee('data-row-play', false)->assertSee('>Example for the compact title</a>', false)
                    ->assertSee('/'.$song->slug.'"', false)->assertDontSee('class="ws-menu"', false)
                    ->assertDontSee('<video', false)->assertDontSee('<audio', false)
                    ->assertDontSee('data-showcase-card', false);
            }
        }
    }

    public function test_visitor_and_member_home_actions_in_each_interface(): void
    {
        $member = User::factory()->create(['role'=>'user', 'is_active'=>true, 'credit_balance'=>0]);
        foreach (config('interface.locales') as $locale => $profile) {
            if ($locale !== 'en') {
                app(LanguageService::class)->setInterfaceEnabled($locale, true);
            }
            $prefix = $locale === 'en' ? '' : '/'.$locale;
            $this->get(($prefix ?: '/').'?gclid=sample&utm_source=example')->assertOk()
                ->assertSee('href="#examples"', false)->assertSee('data-invite="home"', false)
                ->assertSee($prefix.'/register"', false)->assertSee('home-hero__login')
                ->assertSee(__('pages.home.hero_promise', [], $locale))
                ->assertDontSee('data-bed-home')->assertDontSee('<video', false);
        }
        $this->actingAs($member);
        foreach (array_keys(config('interface.locales')) as $locale) {
            $prefix = $locale === 'en' ? '' : '/'.$locale;
            $this->get($prefix ?: '/')->assertOk()
                ->assertSee('href="'.\App\Services\InterfaceLinks::route('create', locale: $locale).'"', false)
                ->assertSee('href="'.\App\Services\InterfaceLinks::route('dashboard', locale: $locale).'"', false)
                ->assertSee(__('pages.home.hero_my_clips', [], $locale))
                ->assertDontSee('home-hero__login')->assertDontSee('data-invite="home"', false)
                ->assertDontSee(__('pages.home.hero_promise', [], $locale))
                ->assertDontSee('data-bed-home')->assertDontSee('<video', false);
        }
    }

    public function test_top_up_does_not_restore_a_used_first_song_offer(): void
    {
        $cost = app(\App\Services\AdminSettingsService::class)->songCreditCost(180);
        $user = User::factory()->create(['role'=>'user', 'is_active'=>true, 'credit_balance'=>$cost,
            'signup_bonus_status'=>'granted']);
        $ledger = ['user_id'=>$user->id, 'amount'=>$cost];
        \App\Models\CreditTransaction::create($ledger + ['type'=>'credit','reason'=>'signup_bonus']);
        $this->actingAs($user)->get('/')->assertOk()->assertSee(__('pages.home.hero_promise'));
        \App\Models\CreditTransaction::create($ledger + ['type'=>'debit','reason'=>'song_generation']);
        \App\Models\CreditTransaction::create($ledger + ['type'=>'credit','reason'=>'purchase']);
        $html = $this->get('/')->assertOk()->assertDontSee('home-pricing__free-badge')->getContent();
        self::assertStringNotContainsString('Your first full song is free', preg_replace('~<script\b.*?</script>~si', '', $html));
    }

    public function test_english_home_requires_explicit_internal_picks_and_rechecks_public_access(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $member = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $en = $this->clip($admin, 'Blue', 'en');
        $ps = $this->clip($admin, 'Green', 'ps');
        $other = $this->clip($member, 'Orange', 'ps');
        $this->clip($admin, '[Verse 1]', 'ps');
        DB::table('media_assets')->where('type', 'song_audio')->update(['duration_seconds' => 120]);
        $this->get('/')->assertSee('Choose your language')->assertDontSee('Songs in every language');
        $editor = $this->actingAs($admin)->get('/admin/discover')->assertOk()->assertSee('Use these songs');
        self::assertSame([$ps->id], $editor->viewData('world')['ps']['choices']->keys()->all());
        $songs = array_fill_keys(HomepageContent::ORDER, null);
        $songs['en'] = $en->id;
        $save = fn ($id) => $this->postJson(route('admin.discover.homepage'), [
            'scope' => HomepageContent::WORLD, 'songs' => ['ps' => $id] + $songs,
        ]);
        $save($other->id)->assertUnprocessable();
        $save($ps->id)->assertOk();
        $this->get('/')->assertSeeInOrder(['Songs in every language', 'Green', 'Blue']);
        self::assertSame([$en->id], app(HomepageContent::class)->forPage('en')['featured']->modelKeys());
        $ps->update(['visibility' => 'private']);
        $this->get('/')->assertDontSee('Green')->assertSee('Blue');
        $save($ps->id)->assertUnprocessable();
    }

    private function clip(User $owner, string $title, string $language, string $visibility = 'public'): Clip
    {
        $clip = Clip::create([
            'user_id' => $owner->id, 'title' => $title, 'slug' => \Illuminate\Support\Str::slug($title),
            'language' => $language, 'visibility' => $visibility, 'status' => 'ready', 'moderation_status' => 'active',
        ]);
        if ($visibility === 'public') {
            $clip->update(['lyrics_input' => 'Synthetic example lyrics for '.$title, 'lyrics_public' => true]);
            $clip->generationJobs()->create(['user_id' => $owner->id,
                'job_class' => \App\Jobs\GenerateSongJob::class, 'status' => 'done']);
        }
        \Illuminate\Support\Facades\Storage::disk('public')->put("$clip->slug/song_audio", 'synthetic');
        foreach (['reel_video', 'song_audio', 'cover_image'] as $type) {
            $clip->mediaAssets()->create([
                'user_id' => $owner->id, 'type' => $type, 'storage_disk' => 'public', 'storage_key' => "$clip->slug/$type",
                'is_primary' => true, 'lifecycle_status' => 'ready',
            ]);
        }

        return $clip;
    }
}
