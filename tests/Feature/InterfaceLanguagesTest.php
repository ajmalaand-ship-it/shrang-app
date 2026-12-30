<?php

namespace Tests\Feature;

use App\Jobs\NotifyIndexNow;
use App\Models\Clip;
use Illuminate\Support\Facades\Cache;
use App\Models\HelpTopic;
use App\Models\User;
use App\Services\LanguageService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class InterfaceLanguagesTest extends TestCase
{
    public function test_helpful_missing_page_keeps_status_navigation_and_language(): void
    {
        config(['app.debug' => false]);
        app(LanguageService::class)->setInterfaceEnabled('ps', true);
        foreach (['/xyz', '/en/styles/nonexistent', '/my-clips', '/ps/xyz', '/ps/clip-999999', '/ps/styles/nonexistent'] as $url) {
            $ps = str_starts_with($url, '/ps/');
            $prefix = $ps ? '/ps' : '';
            $page = $this->get($url)->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex')
                ->assertHeaderMissing('Location')->assertSee('name="robots" content="noindex"', false)
                ->assertSee($ps ? 'lang="ps" dir="rtl"' : 'lang="en" dir="ltr"', false)
                ->assertSee(__('ui.http_errors.not_found', [], $ps ? 'ps' : 'en'))
                ->assertSee('data-missing-page', false)->assertSee('<footer', false);
            $section = explode('</section>', explode('data-missing-page>', $page->getContent())[1])[0];
            foreach (['/styles', '/discover', '/pricing', '/help', ''] as $path) {
                $this->assertStringContainsString('href="'.url($prefix.$path ?: '/').'"', $section);
            }
            $this->assertStringContainsString('sh-btn--primary', $section);
        }
        $this->withSession(['locale' => 'ps'])->get('/missing')->assertNotFound()->assertSee('dir="rtl"', false);
        $this->get('/remote.xhtml')->assertStatus(410);
    }

    public function test_seo_lock_robots_and_query_allowlist(): void
    {
        self::assertSame(file_get_contents(base_path('tests/Fixtures/seo-robots.txt')), file_get_contents(public_path('robots.txt')));
        $keep = 'q=a&page=2&type=b&sort=c&lang=d&language=e&mode=f&output=g&email=h&campaign=i&gclid=j&gbraid=k&wbraid=l&fbclid=m&utm_future=n';
        $this->get('/styles/pop?junk=1&'.$keep.'&junk=2')->assertStatus(301)->assertRedirect('/styles/pop?'.$keep);
        $this->get('/lang/en?return=%2Fstyles%2Finvented')->assertHeader('X-Robots-Tag', 'noindex')->assertRedirect('/');
        $this->get('/styles/invented')->assertNotFound();
    }

    public function test_seo_lock_style_inventory_metadata_alternates_and_faq(): void
    {
        $counts = ['en' => 7, 'ps' => 13, 'fa' => 11, 'fa-ir' => 12, 'ur' => 10, 'ar' => 12, 'hi' => 8,
            'es' => 11, 'pt' => 7, 'fr' => 6, 'de' => 6, 'ja' => 6, 'ko' => 6];
        foreach (array_slice(array_keys($counts), 1) as $locale) {
            app(LanguageService::class)->setInterfaceEnabled($locale, true);
        }
        $inventory = [];
        foreach ($counts as $locale => $count) {
            $base = ($locale === 'en' ? '' : '/'.$locale).'/styles';
            $guides = require lang_path($locale.'/styles/guides.php');
            $catalog = \App\Services\StyleGuide::catalog($locale);
            self::assertCount($count, $catalog);
            self::assertSame([], array_diff_key($catalog, $guides));
            self::assertSame([], array_diff_key($catalog, require lang_path('en/styles/guides.php')));
            $inventory['index'][$locale] = $base;
            foreach ($catalog as $slug => $option) {
                $inventory[$slug][$locale] = $base.'/'.$slug;
            }
        }
        $map = $this->get('/sitemap.xml')->assertOk()->getContent();
        self::assertSame(array_sum($counts) + count($counts), substr_count($map, '/styles'));
        $unique = [];
        foreach ($inventory as $slug => $paths) {
            foreach ($paths as $locale => $path) {
                self::assertStringContainsString('<loc>'.url($path).'</loc>', $map);
                $page = $this->get($path)->assertOk()->assertHeaderMissing('X-Robots-Tag')
                    ->assertDontSee('content="noindex', false)->assertSee('rel="canonical" href="'.url($path).'"', false)
                    ->assertSee('hreflang="x-default"', false);
                $html = $page->getContent();
                self::assertSame(count($paths) + 1, substr_count($html, 'hreflang='), $path);
                foreach ($paths as $code => $alternate) {
                    $tag = config("interface.locales.$code.hreflang", $code);
                    $page->assertSee('hreflang="'.$tag.'" href="'.url($alternate).'"', false);
                }
                $this->uniqueMetadata($html, $unique, $path);
                if ($slug === 'index') {
                    continue;
                }
                self::assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $script));
                $faq = json_decode($script[1], true, flags: JSON_THROW_ON_ERROR);
                self::assertSame('FAQPage', $faq['@type']);
                self::assertCount(3, $faq['mainEntity']);
                foreach ($faq['mainEntity'] as $question) {
                    $page->assertSee($question['name'])->assertSee($question['acceptedAnswer']['text']);
                }
                preg_match_all('~<p data-style-paragraph[^>]*>(.*?)</p>~s', $html, $parts);
                $body = html_entity_decode(implode(' ', $parts[1]));
                $words = preg_split('/\s+/u', trim($body));
                if ($locale === 'ja') {
                    $iterator = \IntlBreakIterator::createWordInstance('ja');
                    $iterator->setText($body);
                    $words = [];
                    foreach ($iterator as $boundary) {
                        if ($iterator->getRuleStatus()) {
                            $words[] = $boundary;
                        }
                    }
                }
                self::assertGreaterThanOrEqual(150, count($words), $path);
                self::assertLessThanOrEqual(250, count($words), $path);
            }
        }
    }

    private function uniqueMetadata(string $html, array &$unique, string $path): void
    {
        foreach (['title' => '~<title>(.*?)</title>~s', 'description' => '~<meta name="description" content="([^"]+)"~'] as $key => $pattern) {
            self::assertSame(1, preg_match_all($pattern, $html, $matches), $path);
            $text = trim(html_entity_decode($matches[1][0]));
            self::assertNotSame('', $text);
            self::assertArrayNotHasKey($text, $unique[$key] ?? [], $path);
            $unique[$key][$text] = $path;
        }
    }

    public function test_seo_lock_ordinary_recording_stays_private_even_with_legacy_public_flag_and_pin(): void
    {
        $member = User::factory()->create(['role' => 'user', 'is_active' => true, 'is_test' => false]);
        $clip = ($this->recordingFactory($member))('ordinary-legacy-pin', 'pop', 100);
        $audio = $clip->mediaAssets()->firstOrFail();
        \Illuminate\Support\Facades\Storage::fake('media_private')->put($audio->storage_key, 'fixture');
        $clip->update(['allow_download' => true]);
        $this->get('/player/'.$clip->slug)->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex');
        $this->get($audio->delivery_url)->assertNotFound();
        $this->get($audio->download_url)->assertNotFound();
        foreach (['/', '/discover', '/styles/pop', '/sitemap.xml'] as $path) {
            $this->get($path)->assertOk()->assertDontSee($clip->slug);
        }
        $this->actingAs($member)->get($audio->delivery_url)->assertOk();
        $this->get($audio->download_url)->assertOk();
    }

    public function test_seo_lock_style_examples_take_six_distinct_lyrics_from_kept_songs(): void
    {
        $make = $this->recordingFactory();
        foreach (range(1, 8) as $n) {
            $make("original-$n", 'pop', 20 + $n)->update(['lyrics_input' => "سلام نړۍ $n"."\nAnother line for the search minimum"]);
            $make("alternate-$n", 'pop', $n)->update(['lyrics_input' => "سَلام،   نړۍ $n!"."\nAnother line for the search minimum"]);
        }

        $map = $this->get('/sitemap.xml')->assertOk()->getContent();
        $html = $this->get('/styles/pop')->assertOk()->getContent();
        preg_match_all('~data-song-link href="([^"]+)"~', $html, $links);
        self::assertCount(6, $links[1]);
        $groups = [];
        foreach ($links[1] as $url) {
            self::assertStringContainsString('<loc>'.$url.'</loc>', $map);
            self::assertSame(1, preg_match('~/player/(?:original|alternate)-([1-8])$~', $url, $match));
            $groups[] = $match[1];
        }
        self::assertCount(6, array_unique($groups));
    }

    public function test_seo_lock_song_examples_and_create_selection(): void
    {
        app(LanguageService::class)->setInterfaceEnabled('ps', true);
        $make = $this->recordingFactory();
        $make('old', 'pop', 8);
        $make('copy', 'pop', 4);
        $make('wrong', 'folk', 3)->update(['lyrics_input' => 'New lyrics'."\nAnother line for the search minimum"]);
        $make('hidden', 'pop', 2)->update(['visibility' => 'private']);
        $make('other', 'pop', 1)->update(['language' => 'ps', 'lyrics_input' => 'Different'."\nAnother line for the search minimum"]);
        $this->get('/sitemap.xml')->assertSee('/player/copy')->assertDontSee('/player/old');
        $this->get('/styles/pop')->assertOk()->assertSee('/player/copy')->assertDontSee('/player/old')
            ->assertDontSee('/player/wrong')->assertDontSee('/player/hidden')->assertDontSee('/player/other');
        $this->get('/player/hidden')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex');
        $this->get('/player/old')->assertSee('/styles/pop');
        $metadata = [];
        foreach (['one', 'two'] as $slug) {
            $make($slug, 'pop', 1)->update(['title' => 'Shared name', 'lyrics_input' => 'Song '.$slug."\nAnother line for the search minimum"]);
            $page = $this->get('/player/'.$slug)->assertOk()->assertHeaderMissing('X-Robots-Tag');
            $this->uniqueMetadata($page->getContent(), $metadata, $slug);
        }
        foreach (['modern-ghazal'=>'ghazal','modern-tappa'=>'tappa','modern-chaharpareh'=>'soft-pop',
            'chaharpareh'=>'soft-pop','badala'=>'rubab-tabla','charbeta'=>'attan','pashto-folk'=>'rubab-tabla','recitation'=>'automatic'] as $from=>$to) {
            $this->get('/ps/styles/'.$from)->assertStatus(301)->assertRedirect('/ps/styles/'.$to);
            $this->get('/ps/styles/'.$to)->assertOk();
        }
        $query = '?lang=ps&style=modern_ghazal&mode=song&fresh=1';
        $this->get('/ps/styles/ghazal')->assertSee(url('/create').$query);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        $this->get('/ps/styles/slow-ghazal')->assertOk()->assertSee('ورو غزل')->assertSee('style=slow_ghazal');
        $this->get('/create?lang=ps&style=slow_ghazal')->assertViewHas('prefilledStyle', 'slow_ghazal');
        $this->get('/create?lang=ps&style=badala')->assertViewHas('prefilledStyle', null);
        $this->get('/create'.$query)->assertOk()->assertViewHas('defaultSongLanguage', 'ps')
            ->assertSee('data-selected="modern_ghazal"', false);
        $this->get('/create?lang=en&style=slow_ghazal')->assertViewHas('prefilledStyle', null);
    }

    public function test_public_admin_and_test_songs_without_showcase_are_indexable_in_all_interfaces(): void
    {
        app(LanguageService::class)->setInterfaceEnabled('ps', true);
        $admin = User::factory()->create(['is_active' => true, 'role' => 'admin']);
        $test = User::factory()->create(['is_active' => true, 'role' => 'user', 'is_test' => true]);
        $this->recordingFactory($admin)('internal', 'pop', 19);
        $sample = $this->recordingFactory($test)('sample', 'pop', 18);
        $sample->update(['lyrics_input' => 'A separate recording'."\nAnother line for the search minimum"]);
        foreach (range(1, 8) as $number) {
            $this->recordingFactory($admin)('slot-'.$number, 'pop', $number)
                ->update(['lyrics_input' => 'Example words '.$number."\nAnother line for the search minimum"]);
        }
        $this->get('/sitemap.xml')->assertOk()->assertSee('/player/internal')->assertSee('/player/sample');
        foreach (['', '/ps'] as $prefix) {
            foreach (['internal', 'sample'] as $slug) {
                $this->get($prefix.'/player/'.$slug)->assertOk()->assertHeaderMissing('X-Robots-Tag')
                    ->assertDontSee('content="noindex', false)
                    ->assertSee('rel="canonical" href="'.url('/player/'.$slug).'"', false);
            }
        }
        $sample->update(['visibility' => 'private']);
        $this->get('/player/sample')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('/player/sample');
    }

    public function test_normalized_lyrics_choose_showcase_then_oldest_across_styles_and_languages(): void
    {
        app(LanguageService::class)->setInterfaceEnabled('ps', true);
        $admin = User::factory()->create(['is_active' => true, 'role' => 'admin']);
        $create = $this->recordingFactory($admin);
        $first = $create('old', 'pop', 25);
        $first->update(['lyrics_input' => "سَلام،   نړۍ!\nزما کور"."\nAnother line for the search minimum"]);
        $preferred = $create('preferred', 'rock', 20);
        $preferred->update(['lyrics_input' => "سلام نړۍ  زما\tکور\nAnother line for the search minimum", 'language' => 'ps']);
        $later = $create('later', 'pop', 19);
        $later->update(['lyrics_input' => 'سلام نړۍ زما کور؟'."\nAnother line for the search minimum"]);
        $create('unrelated', 'pop', 18)->update(['lyrics_input' => 'سلام نړۍ زما ښار'."\nAnother line for the search minimum"]);
        foreach (range(1, 8) as $number) {
            $create('slot-'.$number, 'rock', $number)->update(['lyrics_input' => 'Example words '.$number."\nAnother line for the search minimum"]);
        }
        $this->get('/sitemap.xml')->assertSee('/ps/player/preferred')->assertSee('/player/unrelated')
            ->assertDontSee('/player/old')->assertDontSee('/player/later');
        foreach (['/player/old', '/ps/player/later', '/ps/player/preferred'] as $path) {
            $this->get($path)->assertOk()->assertHeaderMissing('X-Robots-Tag')
                ->assertDontSee('content="noindex', false)
                ->assertSee('rel="canonical" href="'.url('/ps/player/preferred').'"', false);
        }
        $this->get('/player/old')->assertSee('سَلام،   نړۍ!')->assertSee('audio/old.mp3', false);
        $preferred->update(['lyrics_public' => false]);
        $this->get('/sitemap.xml')->assertSee('/player/old')->assertDontSee('/player/later')
            ->assertDontSee('/ps/player/preferred');
        $this->get('/player/later')->assertSee('rel="canonical" href="'.url('/player/old').'"', false);
        $first->update(['visibility' => 'private']);
        $this->get('/sitemap.xml')->assertSee('/player/later')->assertDontSee('/player/old');
    }

    public function test_oldest_showcase_recording_wins_even_if_another_appears_first(): void
    {
        $create = $this->recordingFactory();
        $create('early', 'pop', 7)->update(['lyrics_input' => 'Here, now!'."\nAnother line for the search minimum"]);
        $create('recent', 'pop', 2)->update(['lyrics_input' => 'Here now'."\nAnother line for the search minimum"]);
        $this->get('/')->assertSee('/player/early')->assertSee('/player/recent');
        $this->get('/sitemap.xml')->assertSee('/player/early')->assertDontSee('/player/recent');
        $this->get('/player/recent')->assertOk()->assertHeaderMissing('X-Robots-Tag')
            ->assertSee('rel="canonical" href="'.url('/player/early').'"', false);
    }

    public function test_public_recording_metadata_related_links_and_latest_homepage(): void
    {
        $create = $this->recordingFactory();
        $current = $create('current', 'pop', 12);
        $create('same-style', 'pop', 11)->update(['title' => $current->title]);
        foreach (range(1, 7) as $age) {
            $create('other-'.$age, 'rock', $age);
        }
        $create('private', 'pop', 0)->update(['visibility' => 'private']);
        $create('hidden', 'pop', 0)->update(['moderation_status' => 'hidden']);
        $create('elsewhere', 'pop', 0)->update(['language' => 'ps']);
        $create('no-lyrics', 'rock', 9)->update(['lyrics_input' => '  ']);

        $player = $this->get('/player/current')->assertOk()
            ->assertSee('Morning &amp; light', false)->assertSee('data-song-create href="'.url('/create').'?lang=en"', false)
            ->assertSeeInOrder(['/player/same-style', '/player/other-1', '/player/other-5'], false)
            ->assertDontSee('/player/other-6')->assertDontSee('/player/private')
            ->assertDontSee('/player/hidden')->assertDontSee('/player/elsewhere');
        self::assertSame(6, substr_count($player->getContent(), 'data-song-link'));
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $player->getContent(), $scripts);
        [$recording, $trail] = array_map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR), $scripts[1]);
        self::assertSame('MusicRecording', $recording['@type']);
        self::assertSame('en', $recording['inLanguage']);
        self::assertSame('Pop', $recording['genre']);
        self::assertSame('PT60S', $recording['duration']);
        self::assertSame($current->created_at->toDateString(), $recording['datePublished']);
        self::assertSame('BreadcrumbList', $trail['@type']);
        self::assertSame($recording['url'], $trail['itemListElement'][2]['item']);
        $this->get('/player/same-style')->assertSee('<title>Listen to Title current · ', false)
            ->assertSee('name="description" content="Listen to Title current · English', false)
            ->assertDontSee(' · #2');
        $current->update(['title' => '', 'lyrics_input' => "Title current\nSecond line"."\nAnother line for the search minimum"]);
        $this->get('/player/same-style')->assertSee('<title>Listen to Title current · ', false)
            ->assertSee('name="description" content="Listen to Title current · English', false)
            ->assertDontSee(' · #2');
        $this->get('/sitemap.xml')->assertDontSee('/player/no-lyrics')->assertDontSee('/player/private');
        $home = $this->get('/')->assertOk();
        preg_match_all('/data-song-link href="([^"]+)"/', $home->getContent(), $links);
        self::assertSame(array_map(fn ($n) => url('/player/other-'.$n), range(1, 6)), $links[1]);
    }

    public function test_help_question_schema_uses_the_rendered_heading_and_answer(): void
    {
        $response = $this->get('/help/getting-started/what-is-shrang')->assertOk();
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $response->getContent(), $script);
        $faq = json_decode($script[1], true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('https://schema.org', $faq['@context']);
        self::assertSame('FAQPage', $faq['@type']);
        $question = $faq['mainEntity'][0];
        self::assertSame('What is Shrang?', $question['name']);
        self::assertSame('Answer', $question['acceptedAnswer']['@type']);
        self::assertNotEmpty($question['acceptedAnswer']['text']);
        $this->get('/help/files-covers-and-reels/cover-art')->assertOk()->assertDontSee('FAQPage');
    }

    public function test_direct_member_switch_preserves_preference_without_changing_it_on_unrelated_visits(): void
    {
        app(LanguageService::class)->setInterfaceEnabled('ps', true);
        $user = User::factory()->create(['is_active' => true, 'preferred_language' => 'en']);
        $this->actingAs($user)->withCookie('locale', 'en')->from(url('/pricing'))->get('/ps/pricing')->assertOk();
        self::assertSame('ps', $user->fresh()->preferred_language);
        $this->from(url('/ps/pricing'))->get('/about')->assertOk();
        self::assertSame('ps', $user->fresh()->preferred_language);
        $this->get('/dashboard?ui=en')->assertOk()->assertCookie('locale', 'en');
        self::assertSame('en', $user->fresh()->preferred_language);
    }

    public function test_openai_click_and_test_parameters_survive_cleanup_without_changing_canonicals(): void
    {
        app(LanguageService::class)->setInterfaceEnabled('ps', true);
        $query = 'oppref=abc%2B123&oppcref=abc-12&oaiq_test_session_id=test123&oaiq_test_pixel_id=pixel123&utm_source=example';
        foreach (['/', '/pricing', '/ps/pricing'] as $path) {
            $this->get($path.'?junk=x&'.$query.'&oaiq_other=y')->assertStatus(301)->assertRedirect($path.'?'.$query);
            $this->get($path.'?'.$query)->assertOk()->assertSee('rel="canonical" href="'.url($path).'"', false);
        }
    }

    public function test_public_cleanup_retains_campaigns_search_filters_and_direct_switches(): void
    {
        $languages = app(LanguageService::class);
        foreach (['ps', 'pt'] as $code) {
            $languages->setInterfaceEnabled($code, true);
        }
        $this->get('/pricing')->assertOk()->assertSee('href="'.url('/pt/pricing').'"', false)
            ->assertDontSee('/lang/', false);
        $this->get('/pt/pricing')->assertOk()->assertCookie('locale', 'pt')->assertSessionHas('locale', 'pt');
        $this->get('/pricing')->assertOk()->assertCookie('locale', 'en');
        $keep = 'gclid=a&gbraid=b&wbraid=c&utm_source=d&utm_future=e&fbclid=f&campaign=g';
        $this->get('/ps/pricing?_gl=1&'.$keep.'&gz=x&bdsid=z&unknown=1')->assertStatus(301)
            ->assertRedirect('/ps/pricing?'.$keep);
        $this->get('/?unknown=1')->assertStatus(301)->assertRedirect('/');
        $filters = 'page=2&q=two%20words&type=song&sort=latest&lang=ur&language=ps';
        $this->get('/discover?'.$filters.'&_bd_prev_page=5')->assertStatus(301)->assertRedirect('/discover?'.$filters);
        $this->get('/discover?'.$filters)->assertOk()->assertSee('/ps/discover?page=2&amp;q=two', false);
        foreach (['/help?q=music', '/register?lang=ps&mode=bed', '/reset-password/example?email=a%40example.org'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/ps/forgot-password')->assertOk()->assertSee('rel="canonical" href="'.url('/ps/forgot-password').'"', false)
            ->assertSee('hreflang="x-default"', false);
        $this->get('/unknown-page?gz=1')->assertNotFound();
        $this->get('/player/unknown?gz=1')->assertNotFound();
        foreach (['/article99/db0zc-919/', '/treatment294/ooaau-40817/', '/remote.xhtmlxx', '/ps/REMOTE.XHTML/test'] as $url) {
            $this->get($url)->assertStatus(410);
        }
        $this->get('/article99/abcd-919/')->assertNotFound();
        $this->get('/pricing?q=remote.xhtml')->assertOk();
    }

    public function test_legacy_returns_require_real_pages_and_always_send_noindex(): void
    {
        app(LanguageService::class)->setInterfaceEnabled('ps', true);
        foreach (['//elsewhere.test', 'https://shrang.com/about', '/not-real', '/ps/not-real',
            '/lang/en', '/help/missing', '/player/missing', '/admin', '/auth/google', '/\\bad', '/%2fhost',
            '/about/../pricing', '/help/getting-started/missing', '/s/fake'] as $return) {
            $this->from('/pricing')->get('/lang/ps?return='.rawurlencode($return))
                ->assertRedirect('/ps')->assertHeader('X-Robots-Tag', 'noindex');
        }
        $this->get('/lang/ps?return=%2Fhelp%2Fgetting-started%2Fwhat-is-shrang')
            ->assertRedirect('/ps/help/getting-started/what-is-shrang');
        $this->get('/lang/ps?return[]=1')->assertRedirect('/ps');
        $this->get('/lang/ps?return=%2Fpricing')->assertRedirect('/ps/pricing')->assertCookie('locale', 'ps');
        $this->get('/lang/bad/extra')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
    }

    public function test_persian_and_pashto_brand_spellings_on_public_pages_and_media(): void
    {
        foreach (['fa' => 'شرنگ', 'fa-ir' => 'شرنگ', 'ps' => 'شرنګ'] as $locale => $brand) {
            app(LanguageService::class)->setInterfaceEnabled($locale, true);
            $this->get('/'.$locale)->assertOk()
                ->assertSee($locale === 'fa-ir' ? ' | '.$brand.'</title>' : ' | '.$brand.' (Shrang)</title>', false)
                ->assertSee('alt="'.$brand.'" class="sh-nav__logo-icon"', false)
                ->assertDontSee($locale === 'ps' ? 'شرنگ' : 'شرنګ');
            $this->get('/'.$locale.'/help')->assertOk()->assertSee($brand);
            self::assertSame($brand, __('ui.home.brand', [], $locale));
            self::assertStringContainsString($brand, __('pages.mail.welcome_subject', [], $locale));
            self::assertSame($brand, \App\Services\Reels\ReelHeader::endCard($locale)['brand']);
        }
    }

    public function test_hindi_homepage_preserves_brand_and_hindi_letters(): void
    {
        app(LanguageService::class)->setInterfaceEnabled('hi', true);
        $this->get('/hi')->assertOk()
            ->assertSee('<title>अपनी कविता से हिंदी गाना बनाएँ | श्रंग (Shrang)</title>', false)
            ->assertSee('अपनी कविता से हिंदी गाना बनाएं')
            ->assertSee('अपनी कविता या बोल को सुर और संगीत के साथ गाने में बदलें।');
    }

    public function test_regional_headings_only_override_the_selected_search_text(): void
    {
        foreach (['fa' => 'پیام خطا آمده، چه کنم؟', 'fa-ir' => 'پیام خطا می‌بینم، چه کار کنم؟'] as $locale => $heading) {
            app(LanguageService::class)->setInterfaceEnabled($locale, true);
            $this->get('/'.$locale.'/help/fixing-problems/error-message')->assertOk()
                ->assertSee('<title>'.$heading.' · ', false)
                ->assertSee('<h1 class="sh-heading">'.$heading.'</h1>', false);
        }
        $this->get('/fa/help/fixing-problems')->assertOk()
            ->assertSee('<meta name="description" content="برای مشکل ساخت آهنگ راه‌حل پیدا کنید.">', false);
        $this->get('/fa-ir/help/fixing-problems')->assertOk()
            ->assertSee('<meta name="description" content="راه‌حل خطاهای ساخت آهنگ را پیدا کنید.">', false);
    }

    public function test_iranian_catalogue_preserves_dari_keys_placeholders_amounts_and_credit_terms(): void
    {
        $files = glob(lang_path('fa/*.php'));
        $files[] = lang_path('fa.json');
        $read = static fn (string $file) => str_ends_with($file, '.json')
            ? json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR)
            : \Illuminate\Support\Arr::dot(require $file);
        $terms = static function (string $text): array {
            preg_match_all('/:[a-zA-Z_]+|\{\{\w+\}\}|\p{N}+|کریدیت(?: شرنگ)?/u', $text, $matches);
            sort($matches[0]);

            return $matches[0];
        };
        foreach ($files as $file) {
            $source = $read($file);
            $translated = $read(str_replace('/lang/fa', '/lang/fa-ir', $file));
            self::assertSame(array_keys($source), array_keys($translated), basename($file));
            if (basename($file) === 'seo.php') {
                // The approved Iranian heading names the song cost instead of the credit unit.
                self::assertSame('قیمت و مصرف کریدیت', $source['headings.pricing']);
                self::assertSame('تعرفه‌ها و هزینهٔ ساخت آهنگ', $translated['headings.pricing']);
                unset($source['headings.pricing'], $translated['headings.pricing']);
            }
            self::assertSame(array_map($terms, $source), array_map($terms, $translated), basename($file));
        }
    }

    public function test_disabled_locale_keeps_saved_preference_and_old_links_work(): void
    {
        $user = User::factory()->create(['is_active' => true, 'preferred_language' => 'ps']);
        $this->actingAs($user)->get('/ps')->assertNotFound();
        $this->get('/lang/ps')->assertRedirect('/');
        $this->get('/lang/ps?return=%2Fpricing')->assertRedirect('/pricing');
        $this->get('/account')->assertOk()->assertDontSee('name="preferred_language"', false);
        $this->get('/')->assertOk()->assertDontSee('id="sh-lang-wrap"', false);
        $this->get('/create')->assertOk()->assertSee('lang="en" dir="ltr"', false);
        $this->assertSame('ps', $user->fresh()->preferred_language);
        $this->assertContains('ps', LanguageService::GENERATION);
    }

    public function test_admin_can_preview_without_enabling_or_saving_a_preference(): void
    {
        $this->post('/admin/languages/ps/preview')->assertRedirect('/login');
        $admin = User::factory()->create(['is_active' => true, 'role' => 'admin', 'preferred_language' => 'en']);
        $this->actingAs($admin)->get('/admin/languages')->assertOk()->assertSee('translated');
        $this->post('/admin/languages/ps/preview')->assertRedirect('/ps');
        $this->get('/ps')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('lang="ps" dir="rtl"', false)->assertDontSee('hreflang=');
        foreach (['/ps/login', '/ps/register'] as $path) {
            $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->post($path)->assertRedirect('/dashboard');
        }
        $this->get('/create')->assertOk()->assertSee('lang="ps" dir="rtl"', false);
        $this->assertSame('en', $admin->fresh()->preferred_language);
        $this->post('/admin/languages/stop-preview')->assertRedirect('/admin/languages');
        $this->get('/ps')->assertNotFound();
        $this->patch('/admin/languages/ps', ['enabled' => 1])->assertRedirect();
        $this->get('/ps')->assertOk()->assertHeaderMissing('X-Robots-Tag');
        $this->patch('/admin/languages/ps', ['enabled' => 0])->assertRedirect();
        $this->get('/ps')->assertNotFound();
    }

    public function test_spanish_is_private_in_preview_and_uses_its_profile(): void
    {
        app(LanguageService::class)->setInterfaceEnabled('ps', true);
        $this->get('/es')->assertNotFound();
        $this->get('/es/pricing')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('/es/');
        $admin = User::factory()->create(['is_active' => true, 'role' => 'admin', 'credit_balance' => 200, 'song_language' => 'es']);
        $this->actingAs($admin)->post('/admin/languages/es/preview')->assertRedirect('/es');
        $this->get('/es')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('lang="es" dir="ltr"', false)
            ->assertSee('Convierte tus palabras en una canción')
            ->assertDontSee('hreflang=');
        $this->get('/es/about')->assertOk()->assertSee('Acerca de Shrang')
            ->assertDontSee('el alegre tintineo de pulseras y tobilleras');
        $this->get('/es/pricing')->assertOk()->assertSee('<span>Canción — 60 segundos</span><span>8 créditos</span>', false);
        $this->get('/admin/languages')->assertOk()->assertSee('>Spanish</h2>', false);
        $this->get('/es/no-existe')->assertNotFound()->assertSee('No encontramos la página');
        $create = $this->get('/create')->assertOk()->assertSee('data-language="es"', false)
            ->assertSee('placeholder="'.e(__('create_start.lyrics_example', [], 'es')).'"', false)
            ->assertSee('Estilos para canciones en español');
        $this->assertMatchesRegularExpression('/id="create-v2-selected-english"\s+hidden/', $create->getContent());
        $this->assertSame('Melodía pegadiza con sintetizadores brillantes.', __('style_descriptions.pop'));
        $this->assertSame('Voz íntima con piano y cuerdas cálidas.', __('style_descriptions.ballad'));
        $this->get('/es')->assertSeeInOrder(['Convierte tus palabras en una canción', 'id="song-languages"', 'data-locale="es"', 'aria-current="page"', 'Español', 'پښتو'], false);
        $date = \Carbon\CarbonImmutable::parse('2027-03-07');
        $this->assertSame('7 de marzo de 2027', \App\Services\InterfaceFormat::date($date, 'M j, Y'));
        $this->assertSame('1,000', \App\Services\InterfaceFormat::number(1000));
        $this->assertSame('$2.99', \App\Services\InterfaceFormat::price(299, 'USD'));
        $this->assertArrayNotHasKey('es', app(LanguageService::class)->interfaceLocales());
    }

    public function test_portuguese_admin_preview_uses_brazilian_numbers_and_dates(): void
    {
        app(LanguageService::class)->setInterfaceEnabled('ps', true);
        $this->get('/pt')->assertNotFound();
        $this->get('/pt/help')->assertNotFound();
        $admin = User::factory()->create(['is_active' => true, 'role' => 'admin', 'credit_balance' => 200, 'song_language' => 'pt']);
        \App\Models\CreditPackage::create([
            'name' => 'Starter', 'credits' => 1000, 'price_cents' => 299, 'currency' => 'USD', 'is_active' => true,
        ]);

        $this->actingAs($admin)->post('/admin/languages/pt/preview')->assertRedirect('/pt');
        $this->get('/pt')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('lang="pt" dir="ltr"', false)->assertSee('Transforme suas palavras em música')
            ->assertSee('Prévia: Português')->assertDontSee('Prévia: Portuguese')
            ->assertSeeInOrder(['Transforme suas palavras em música', 'id="song-languages"', 'data-locale="pt"', 'aria-current="page"', 'Português', 'English', 'پښتو'], false)
            ->assertSee('US$'."\u{00A0}".'2,99')->assertSee('1.000 créditos');
        $this->get('/create')->assertOk()->assertSee('placeholder="'.e(__('create_start.lyrics_example', [], 'pt')).'"', false)
            ->assertSee('Estilos para músicas em português');
        $this->get('/pt/about')->assertOk()->assertSee('Sobre o Shrang')
            ->assertDontSee('o tilintar alegre de pulseiras e tornozeleiras');
        $this->get('/pt/help/getting-started/what-is-shrang')->assertOk()->assertSee('O que é o Shrang?');
        $this->get('/pt/nao-existe')->assertNotFound()->assertSee('Página não encontrada');
        $this->assertSame('7 de março de 2027', \App\Services\InterfaceFormat::date(\Carbon\CarbonImmutable::parse('2027-03-07'), 'M j, Y'));
        $this->assertArrayNotHasKey('pt', app(LanguageService::class)->interfaceLocales());
    }

    public function test_french_preview_is_private_and_formats_french_text(): void
    {
        $this->get('/fr')->assertNotFound();
        $this->get('/fr/help')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('/fr/');
        $this->get('/')->assertDontSee('hreflang="fr"', false);

        $admin = User::factory()->create(['is_active' => true, 'role' => 'admin']);
        $this->actingAs($admin)->post('/admin/languages/fr/preview')->assertRedirect('/fr');
        $this->get('/fr')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('lang="fr" dir="ltr"', false)->assertSee('Aperçu'."\u{00A0}".': Français')
            ->assertSeeInOrder(['Faites de vos mots une chanson', 'id="song-languages"', 'data-locale="fr"', 'aria-current="page"', 'Français', 'English'], false)
            ->assertDontSee('hreflang=');
        $this->get('/admin/languages')->assertOk()->assertSee('>French</h2>', false);
        $this->get('/fr/help/getting-started/what-is-shrang')->assertOk()->assertSee('Qu’est-ce que Shrang');
        $this->get('/fr/introuvable')->assertNotFound()->assertSee('Page introuvable');

        $this->assertSame('7 mars 2027', \App\Services\InterfaceFormat::date(\Carbon\CarbonImmutable::parse('2027-03-07'), 'M j, Y'));
        $this->assertSame("2,99\u{00A0}$\u{00A0}US", \App\Services\InterfaceFormat::price(299, 'USD'));
        $this->assertSame("1\u{00A0}000", \App\Services\InterfaceFormat::number(1000));
        $this->assertSame('0 clip', \App\Services\ArabicCount::choice('ui.dashboard_text_labels.clip_count', 0));
        $this->assertSame('1 crédit', \App\Services\ArabicCount::label('ui.pricing_live.credits', ['credits' => 1]));
        $this->assertSame('21 crédits', \App\Services\ArabicCount::label('ui.pricing_live.credits', ['credits' => 21]));
    }

    public function test_german_preview_is_private_and_uses_german_formats(): void
    {
        $this->get('/de')->assertNotFound();
        $this->get('/de/help')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('/de/');
        $this->get('/')->assertDontSee('hreflang="de"', false);

        $admin = User::factory()->create(['is_active' => true, 'role' => 'admin']);
        $this->actingAs($admin)->post('/admin/languages/de/preview')->assertRedirect('/de');
        $this->get('/de')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('lang="de" dir="ltr"', false)
            ->assertSee('Vorschau: Deutsch')
            ->assertSeeInOrder(['Mach aus deinen Worten einen Song', 'English', 'Deutsch']);
        $this->get('/admin/languages')->assertOk()
            ->assertViewHas('coverage', fn (array $coverage) => $coverage['de'] === 100);
        $this->get('/de/help/getting-started/what-is-shrang')->assertOk()->assertSee('Was ist Shrang?');
        $this->get('/de/fehlt')->assertNotFound()->assertSee('Seite nicht gefunden');

        $this->assertArrayNotHasKey('de', app(LanguageService::class)->interfaceLocales());
        $this->assertSame('7. März 2027', \App\Services\InterfaceFormat::date(\Carbon\CarbonImmutable::parse('2027-03-07'), 'M j, Y'));
        $this->assertSame("2,99\u{00A0}US-$", \App\Services\InterfaceFormat::price(299, 'USD'));
        $this->assertSame('1.000', \App\Services\InterfaceFormat::number(1000));
    }

    public function test_japanese_preview_is_private_and_searches_localized_help(): void
    {
        $this->get('/ja')->assertNotFound();
        $this->get('/ja/help')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('/ja/');
        $this->get('/')->assertDontSee('hreflang="ja"', false);

        $admin = User::factory()->create(['is_active' => true, 'role' => 'admin']);
        $this->actingAs($admin)->post('/admin/languages/ja/preview')->assertRedirect('/ja');
        $this->get('/ja')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('lang="ja" dir="ltr"', false)
            ->assertSee('プレビュー：日本語')
            ->assertSee('あなたの言葉を歌にしよう');
        $this->get('/admin/languages')->assertOk()
            ->assertViewHas('coverage', fn (array $coverage) => $coverage['ja'] === 100);
        $this->get('/ja/help?'.http_build_query(['q' => 'カバー画像']))->assertOk()
            ->assertSee('「カバー画像」の検索結果')
            ->assertSee('カバー画像について');
        $this->get('/ja/about')->assertOk()->assertSee('Shrangについて')
            ->assertDontSee('Shrang（シュラング）');
        $this->get('/ja/missing')->assertNotFound()->assertSee('ページが見つかりません');

        $this->assertArrayNotHasKey('ja', app(LanguageService::class)->interfaceLocales());
        $this->assertSame('2027年3月7日', \App\Services\InterfaceFormat::date(\Carbon\CarbonImmutable::parse('2027-03-07'), 'M j, Y'));
        $this->assertSame('2.99米ドル', \App\Services\InterfaceFormat::price(299, 'USD'));
        $this->assertSame('1,000', \App\Services\InterfaceFormat::number(1000));
        $this->assertSame('3分のフル楽曲1曲', __('ui.pricing_live.package_songs', ['songs' => 1]));
        $this->assertSame('3件の記事', trans_choice('ui.help.article_count', 3));
    }

    public function test_korean_preview_is_private_and_uses_korean_copy(): void
    {
        $this->get('/ko')->assertNotFound();
        $this->get('/ko/help')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('/ko/');
        $this->get('/')->assertDontSee('hreflang="ko"', false);

        $admin = User::factory()->create(['is_active' => true, 'role' => 'admin']);
        $this->actingAs($admin)->post('/admin/languages/ko/preview')->assertRedirect('/ko');
        $this->get('/ko')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('lang="ko" dir="ltr"', false)->assertSee('나만의 글을 노래로 만들어 보세요');
        $this->get('/admin/languages')->assertOk()
            ->assertViewHas('coverage', fn (array $coverage) => $coverage['ko'] === 100);
        $this->get('/ko/help?'.http_build_query(['q' => '커버 이미지']))->assertOk()
            ->assertSee('“커버 이미지” 검색 결과')->assertSeeText('커버 이미지');
        $this->get('/ko/about')->assertOk()->assertSee('Shrang 소개')
            ->assertDontSee('Shrang(슈랑)');
        $this->get('/ko/pricing')->assertOk()->assertSee('미국 달러(USD)');

        $this->assertArrayNotHasKey('ko', app(LanguageService::class)->interfaceLocales());
        $this->assertSame('2027년 3월 7일', \App\Services\InterfaceFormat::date(\Carbon\CarbonImmutable::parse('2027-03-07'), 'M j, Y'));
        $this->assertSame('2.99달러', \App\Services\InterfaceFormat::price(299, 'USD'));
        $this->assertSame('1,000', \App\Services\InterfaceFormat::number(1000));
    }

    public function test_menu_switch_preserves_page_and_query_and_seo_is_reciprocal(): void
    {
        app(LanguageService::class)->setInterfaceEnabled('ps', true);
        $this->get('/pricing')->assertOk()->assertSee('sh-lang-wrap')->assertSee('hreflang="ps"', false);
        $this->get('/lang/ps?return=%2Fdiscover%3Flang%3Dur')->assertRedirect('/ps/discover?lang=ur');
        Lang::get('seo.title_formats.title_shrang_2', [], 'ps');
        Lang::addLines(['search.pricing' => 'Localized page title', 'seo.descriptions.pricing' => 'Localized page description'], 'ps');
        $this->get('/ps/pricing?campaign=test')->assertOk()->assertSee('lang="ps" dir="rtl"', false)
            ->assertSee('href="'.url('/ps/pricing').'"', false)->assertSee('hreflang="x-default"', false);
        $this->get('/ps/pricing')->assertSee('<title>Localized page title | شرنګ</title>', false)
            ->assertSee('Localized page description', false);
        $this->get('/sitemap.xml')->assertOk()->assertSee(url('/ps/pricing'));
        $this->get('/pricing?lang=ps')->assertOk()->assertSee('lang="en" dir="ltr"', false);
    }

    public function test_new_song_slugs_transliterate_titles_and_leave_old_links_alone(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $create = fn ($title) => app(\App\Actions\CreateClipAction::class)->execute([
            'user_id' => $owner->id, 'title' => $title, 'language' => 'ja',
            'job_class' => \App\Jobs\GenerateSongJob::class,
        ])['clip'];
        $old = $create('');
        $this->assertSame('clip', $old->slug);
        $old->update(['title' => 'Updated name']);
        $this->assertSame('clip', $old->fresh()->slug);
        $this->assertSame('sakura', $create('さくら')->slug);
        $this->assertSame('sakura-2', $create('さくら')->slug);
        $this->assertSame('cafe-azul', $create('Café Azul')->slug);
        foreach (['زما ښکلی وطن', 'آهنگ من', '사랑해', 'मेरा गीत', str_repeat('さ', 200)] as $title) {
            $slug = $create($title)->slug;
            $this->assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug);
            $this->assertFalse(str_starts_with($slug, 'clip'));
            $this->assertLessThanOrEqual(255, strlen($slug));
        }
    }

    private function recordingFactory(?User $owner = null): \Closure
    {
        static $disk;
        if ($disk !== app('filesystem')) {
            $disk = app('filesystem');
            \Illuminate\Support\Facades\Storage::fake('media_private');
        }
        $owner ??= User::factory()->create(['is_active' => true, 'role' => 'user', 'is_test' => true]);
        return function (string $slug, string $style, int $age) use ($owner) {
            $clip = Clip::create([
                'user_id' => $owner->id, 'slug' => $slug, 'title' => 'Title '.$slug, 'language' => 'en',
                'lyrics_input' => 'Morning & light'."\nAnother line for the search minimum", 'lyrics_public' => true,
                'status' => 'ready', 'visibility' => 'public', 'moderation_status' => 'active',
            ]);
            $clip->forceFill(['created_at' => now()->subDays($age)])->save();
            if ($owner->role === 'user') {
                $clip->feature()->create(['featured_by' => $owner->id, 'featured_at' => now()]);
            }
            $job = $clip->generationJobs()->create(['user_id' => $owner->id, 'job_class' => \App\Jobs\GenerateSongJob::class,
                'ai_provider' => 'lyria', 'status' => 'done', 'request_metadata' => ['style' => $style]]);
            \Illuminate\Support\Facades\Storage::disk('media_private')->put("audio/$slug.mp3", 'synthetic');
            $clip->mediaAssets()->create(['user_id' => $owner->id, 'storage_disk' => 'media_private',
                'generation_job_id' => $job->id, 'storage_key' => "audio/$slug.mp3", 'type' => 'song_audio',
                'is_primary' => true, 'is_temp' => false, 'lifecycle_status' => 'ready', 'duration_seconds' => 60]);

            return $clip;
        };
    }

    public function test_indexnow_only_sends_current_indexable_songs_and_sitemap_for_withdrawals(): void
    {
        Http::fake(['api.indexnow.org/*' => Http::response('', 202)]);
        $key = NotifyIndexNow::verification();
        self::assertTrue($this->get('/'.$key.'.txt')->getContent() === $key);
        $sync = fn () => app()->call([new NotifyIndexNow, 'handle']);
        $sync();
        $create = $this->recordingFactory();
        $first = $create('original', 'pop', 4);
        $second = $create('another', 'pop', 2);
        $second->update(['lyrics_input' => 'Another song'."\nAnother line for the search minimum"]);
        $create('hidden', 'rock', 1)->update(['visibility' => 'private']);
        $sync();
        $sync();
        $this->travel(5)->minutes();
        $first->update(['title' => 'New title']);
        $sync();
        $first->update(['visibility' => 'private']);
        $sync();
        $second->delete();
        $sync();
        self::assertSame([
            [url('/player/original'), url('/player/another')],
            [url('/player/original')],
            [url('/sitemap.xml')],
            [url('/sitemap.xml')],
        ], Http::recorded()->map(fn ($pair) => $pair[0]['urlList'])->all());
    }

    public function test_indexnow_budget_and_disabled_switch(): void
    {
        Http::fake(['api.indexnow.org/*' => Http::response('', 200)]);
        $sync = fn () => app()->call([new NotifyIndexNow, 'handle']);
        $sync();
        $create = $this->recordingFactory();
        $create('one', 'pop', 4);
        $create('two', 'rock', 2)->update(['lyrics_input' => 'Second song'."\nAnother line for the search minimum"]);
        Cache::put('indexnow:sent:'.now('UTC')->toDateString(), 199);
        $sync();
        $sync();
        Http::assertSentCount(1);
        self::assertCount(1, Http::recorded()->first()[0]['urlList']);
        $this->travel(1)->day();
        $sync();
        Http::assertSentCount(2);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee('Tell search engines');
        $this->post(route('admin.settings.update'), ['key' => 'indexnow_enabled', 'value' => 0])
            ->assertRedirect(route('admin.settings.index'))->assertSessionHasNoErrors();
        $create('off', 'folk', 1)->update(['lyrics_input' => 'Third song'."\nAnother line for the search minimum"]);
        $sync();
        Http::assertSentCount(2);
    }

    public function test_same_lyrics_use_the_current_showcase_representative_and_keep_other_players_public(): void
    {
        $create = $this->recordingFactory();
        $later = $create('later', 'pop', 2);
        $first = $create('first', 'pop', 4);
        $create('different', 'rock', 3);
        $this->get('/sitemap.xml')->assertDontSee('/player/first')->assertDontSee('/player/different')->assertSee('/player/later');
        $this->get('/player/later')->assertOk()->assertHeaderMissing('X-Robots-Tag')
            ->assertDontSee('<meta name="robots" content="noindex">', false)->assertSee('audio/later.mp3', false)
            ->assertSee('Title later')->assertSee('name="description" content="Listen to Title later', false);
        $this->get('/player/first')->assertOk()->assertHeaderMissing('X-Robots-Tag');
        $first->update(['visibility' => 'private']);
        $this->get('/player/later')->assertOk()->assertHeaderMissing('X-Robots-Tag');
        $this->get('/sitemap.xml')->assertSee('/player/later')->assertDontSee('/player/first');
        $later->update(['lyrics_public' => false]);
        $this->get('/player/later')->assertDontSee('Morning &amp; light', false)->assertHeader('X-Robots-Tag', 'noindex');
    }

    public function test_switch_links_and_account_pages_have_crawl_directives(): void
    {
        self::assertNotContains('Disallow: /lang/', file(public_path('robots.txt'), FILE_IGNORE_NEW_LINES));
        app(LanguageService::class)->setInterfaceEnabled('ps', true);
        $home = $this->get('/')->assertOk()->assertDontSee('content="noindex', false);
        $document = new \DOMDocument;
        $document->loadHTML($home->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $links = (new \DOMXPath($document))->query('//a[contains(@href, "/lang/")]');
        self::assertSame(0, $links->length);
        $links = (new \DOMXPath($document))->query('//a[@href="'.url('/login').'" or @href="'.url('/register').'"]');
        self::assertGreaterThan(0, $links->length);
        foreach ($links as $link) {
            self::assertSame('nofollow', $link->getAttribute('rel'));
        }
        $tag = '<meta name="robots" content="noindex">';
        foreach (['', '/ps'] as $prefix) {
            foreach (['/login', '/register', '/forgot-password', '/reset-password/example'] as $path) {
                $account = $this->get($prefix.$path)->assertOk()->assertSee($tag, false);
                $document->loadHTML($account->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
                $switches = (new \DOMXPath($document))->query('//div[@class="pub-footer__langs"]/a');
                self::assertGreaterThan(0, $switches->length);
                foreach ($switches as $switch) {
                    self::assertSame('nofollow', $switch->getAttribute('rel'));
                    self::assertStringEndsWith($path, $switch->getAttribute('href'));
                }
            }
        }
        $member = User::factory()->create(['email_verified_at' => null, 'preferred_language' => 'ps', 'is_active' => true]);
        $this->actingAs($member)->get('/email/verify')->assertOk()->assertSee($tag, false);
    }

    public function test_sitemap_lists_each_song_once_and_localizes_static_and_help_pages(): void
    {
        $enabled = ['en', 'ps', 'fa', 'fa-ir', 'ur', 'ar'];
        foreach (array_slice($enabled, 1) as $locale) {
            app(LanguageService::class)->setInterfaceEnabled($locale, true);
        }

        $topic = HelpTopic::where('slug', 'getting-started')->firstOrFail();
        foreach (['unpublished' => ['en', false], 'pashto-only' => ['ps', true]] as $slug => [$locale, $published]) {
            $topic->articles()->create([
                'title' => $slug, 'slug' => $slug, 'body' => 'Example.', 'locale' => $locale,
                'published' => $published, 'related_article_ids' => [], 'error_keys' => [],
            ]);
        }
        $owner = User::factory()->create(['is_active' => true, 'role' => 'admin']);
        $member = User::factory()->create(['is_active' => true, 'role' => 'user', 'is_test' => true]);
        $featured = Clip::create([
            'user_id' => $member->id, 'slug' => 'listed-song', 'title' => 'Listed song', 'lyrics_input' => 'Visible words for a complete recording', 'language' => 'en', 'lyrics_public' => true,
            'status' => 'ready', 'visibility' => 'public', 'moderation_status' => 'active',
        ]);
        $featured->feature()->create(['featured_by' => $owner->id, 'featured_at' => now()]);
        $featured->generationJobs()->create(['user_id' => $member->id, 'job_class' => \App\Jobs\GenerateSongJob::class,
            'ai_provider' => 'lyria', 'status' => 'done']);
        \Illuminate\Support\Facades\Storage::fake('media_private')->put('audio/listed-song.mp3', 'synthetic');
        $featured->mediaAssets()->create(['user_id' => $member->id, 'storage_disk' => 'media_private',
            'storage_key' => 'audio/listed-song.mp3', 'type' => 'song_audio', 'is_primary' => true,
            'is_temp' => false, 'lifecycle_status' => 'ready']);

        $private = Clip::create([
            'user_id' => $owner->id, 'slug' => 'unlisted-song', 'title' => 'Unlisted song', 'language' => 'en',
            'status' => 'ready', 'visibility' => 'private', 'moderation_status' => 'active',
        ]);
        $private->feature()->create(['featured_by' => $owner->id, 'featured_at' => now()]);
        $private->forceFill(['share_token' => 'synthetic-old-share-token'])->save();

        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml');
        $xml = simplexml_load_string($response->getContent());
        $inventory = array_fill_keys($enabled, []);
        foreach ($xml->url as $entry) {
            $url = (string) $entry->loc;
            $path = parse_url($url, PHP_URL_PATH) ?? '';
            preg_match('~^/(ps|fa-ir|fa|ur|ar|hi)(/.*)?$~', $path, $localized);
            $locale = $localized[1] ?? 'en';
            $this->assertContains($locale, $enabled);
            $page = $localized ? ($localized[2] ?? '') : $path;
            if (str_starts_with($page, '/styles/')) {
                continue; // Variable inventory verified by the SEO lock below.
            }
            $this->assertArrayNotHasKey($page, $inventory[$locale], "Duplicate sitemap page: {$url}");
            $inventory[$locale][$page] = $url;
        }

        $this->assertSame(url('/player/listed-song'), $inventory['en']['/player/listed-song']);
        unset($inventory['en']['/player/listed-song']);
        $englishPages = array_keys($inventory['en']);
        sort($englishPages);
        foreach ($enabled as $locale) {
            $pages = array_keys($inventory[$locale]);
            sort($pages);
            $this->assertSame($englishPages, $pages, "Sitemap pages for {$locale} must match English.");
        }
        $this->assertCount(43, $englishPages);
        $this->assertContains('/help/creating-songs/paste-your-poem', $englishPages);
        $this->assertContains('/help/creating-songs/birthday-song', $englishPages);
        self::assertDoesNotMatchRegularExpression('~/lang/|/reset-password/|/email/verify/~', $response->getContent());
        $this->assertNotContains('/help/languages-and-pronunciation/experimental-languages', $englishPages);
        foreach (['/pricing', '/about', '/support', '/terms', '/privacy', '/help', '/help/getting-started',
            '/help/getting-started/what-is-shrang'] as $page) {
            $this->assertContains($page, $englishPages);
        }
        foreach (['/login', '/register', '/forgot-password', '/reset-password', '/email/verify',
            '/dashboard', '/account', '/create', '/admin/languages', '/player/unlisted-song',
            '/s/synthetic-old-share-token', '/help/getting-started/unpublished', '/help/getting-started/pashto-only'] as $page) {
            $this->assertNotContains($page, $englishPages);
        }

        $this->get('/ps/discover?page=2')->assertOk()
            ->assertSee('rel="canonical" href="'.url('/ps/discover').'?page=2"', false)
            ->assertSee('hreflang="en" href="'.url('/discover').'?page=2"', false);
        $metadata = [];
        foreach ($englishPages as $page) {
            foreach ($enabled as $locale) {
                $url = $inventory[$locale][$page];
                $document = $this->get($url)->assertOk()->assertHeaderMissing('X-Robots-Tag')
                    ->assertDontSee('<meta name="robots" content="noindex', false);
                $this->uniqueMetadata($document->getContent(), $metadata, $url);
                $document->assertSee('<link rel="canonical" href="'.$url.'">', false);
                if (in_array($page, ['', '/', '/pricing'], true)) {
                    $document->assertSee('what-is-shrang', false);
                    $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $document->getContent(), $json));
                    $data = json_decode($json[1], true, flags: JSON_THROW_ON_ERROR);
                    self::assertSame('https://schema.org', $data['@context']);
                    $graph = $data['@graph'];
                    $this->assertSame(['Organization', 'WebSite', 'SoftwareApplication'], array_column(array_slice($graph, 0, 3), '@type'));
                    if ($page !== '/pricing') {
                        $this->assertSame('FAQPage', $graph[3]['@type']);
                        $this->assertCount(6, $graph[3]['mainEntity']);
                        foreach ($graph[3]['mainEntity'] as $faq) {
                            $document->assertSee($faq['name'])->assertSee($faq['acceptedAnswer']['text']);
                        }
                    }
                }
                foreach ($enabled as $alternate) {
                    $tag = ['fa' => 'fa-AF', 'fa-ir' => 'fa-IR'][$alternate] ?? $alternate;
                    $document->assertSee('hreflang="'.$tag.'" href="'.$inventory[$alternate][$page].'"', false);
                }
                $document->assertSee('hreflang="x-default" href="'.$inventory['en'][$page].'"', false);
            }
        }
        foreach (['en' => '', 'ps' => '/ps', 'fa_af' => '/fa', 'fa' => '/fa', 'fa_ir' => '/fa-ir', 'de' => ''] as $language => $prefix) {
            $featured->update(['language' => $language]);
            $this->get('/lang/ps?return=%2Fplayer%2Flisted-song')->assertRedirect('/ps/player/listed-song');
            $canonical = url($prefix.'/player/listed-song');
            $map = $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.$canonical.'</loc>', false);
            $this->assertSame(1, substr_count($map->getContent(), '/player/listed-song</loc>'));
            foreach (['', '/ar', $prefix] as $alias) {
                $player = $this->get($alias.'/player/listed-song')->assertOk()
                    ->assertSee('<link rel="canonical" href="'.$canonical.'">', false)
                    ->assertSee('hreflang="x-default" href="'.url('/player/listed-song').'"', false)
                    ->assertSee('hreflang="ps" href="'.url('/ps/player/listed-song').'"', false)
                    ->assertSee('property="og:url" content="'.$canonical.'"', false);
                $this->assertSame(1, substr_count($player->getContent(), 'rel="canonical"'));
            }
        }
        app(LanguageService::class)->setInterfaceEnabled('fa-ir', false);
        $featured->update(['language' => 'fa_ir']);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/fa-ir/')
            ->assertSee('<loc>'.url('/player/listed-song').'</loc>', false);
        $this->get('/fa/player/listed-song')->assertOk()
            ->assertSee('<link rel="canonical" href="'.url('/player/listed-song').'">', false);
        Http::assertNothingSent();
    }

    public function test_pashto_signup_uses_pashto_for_the_account_and_welcome_mail(): void
    {
        app(LanguageService::class)->setInterfaceEnabled('ps', true);
        \Illuminate\Support\Facades\Mail::fake();
        Notification::fake();
        $this->mock(\App\Services\TurnstileVerifier::class)->shouldReceive('passes')->once()->andReturn(true);

        $this->get('/ps/register')->assertOk()->assertSee('lang="ps" dir="rtl"', false);
        $this->post('/ps/register', [
            'name' => 'Test registration', 'email' => 'locale@example.test',
            'password' => 'test-password', 'password_confirmation' => 'test-password',
        ])->assertSessionHasNoErrors();
        $user = User::where('email', 'locale@example.test')->firstOrFail();
        $this->assertSame('ps', $user->preferred_language);
        \Illuminate\Support\Facades\Mail::assertNotSent(\App\Mail\WelcomeMail::class);
        $user->markEmailAsVerified();
        app(\App\Services\SignupBonusService::class)->grant($user);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\WelcomeMail::class, fn ($mail) => $mail->locale === 'ps');
    }

    public function test_localized_password_login_persists_choice_and_mail_uses_enabled_locale(): void
    {
        app(LanguageService::class)->setInterfaceEnabled('ps', true);
        $user = User::factory()->create(['is_active' => true, 'password' => 'password', 'preferred_language' => 'en']);
        $this->get('/ps/login')->assertOk()->assertSee(url('/ps/login'));
        $this->post('/ps/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/create');
        $this->get('/create')->assertOk()->assertSee('lang="ps" dir="rtl"', false);
        $user->refresh();
        Lang::addLines([
            'pages.mail.verify_subject' => 'Localized subject',
            'confirmation.message' => 'Localized body',
        ], 'ps');
        app()->setLocale('en');
        $transport = \Illuminate\Support\Facades\Mail::mailer('array')->getSymfonyTransport();
        Notification::sendNow($user, new \App\Notifications\VerifyEmail);
        $message = $transport->messages()->last()->getOriginalMessage();
        $this->assertSame('Localized subject', $message->getSubject());
        $this->assertStringContainsString('Localized body', $message->getHtmlBody());
        $this->assertSame('ps', $user->preferredLocale());
        app(LanguageService::class)->setInterfaceEnabled('ps', false);
        Notification::sendNow($user, new \App\Notifications\VerifyEmail);
        $message = $transport->messages()->last()->getOriginalMessage();
        $this->assertSame('Confirm your email for Shrang', $message->getSubject());
        $this->assertStringNotContainsString('Localized body', $message->getHtmlBody());
        $this->assertSame('en', $user->preferredLocale());
        $this->assertSame('ps', $user->fresh()->preferred_language);
    }
}
