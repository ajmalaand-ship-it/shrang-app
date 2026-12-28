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
        config(['app.key' => 'base64:'.base64_encode(str_repeat('h', 32))]);
        Http::preventStrayRequests();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
    }

    public function test_song_privacy_and_retention_follow_the_interface_for_english_article_records(): void
    {
        $content = app(\App\Services\HelpContent::class);
        $privacy = HelpArticle::where('slug', 'song-privacy')->firstOrFail();
        $retention = HelpArticle::where('slug', 'file-retention')->firstOrFail();
        foreach (array_keys(config('interface.locales')) as $locale) {
            app()->setLocale($locale);
            $this->assertSame(__('pages.studio_help.song-privacy'), $content->body($privacy), $locale);
            $this->assertStringContainsString(__('questions.4.1'), $content->body($privacy));
            $this->assertStringContainsString(__('publication.keep'), __('questions.4.1'));
            $this->assertStringNotContainsString('reminder_days', $content->body($retention));
            $policy = $content->body(HelpArticle::where('slug', 'buying-credits')->firstOrFail());
            $this->assertNotEmpty($policy);
            $this->assertStringContainsString('support@shrang.com', __('pages.legal.terms'));
            $this->assertStringNotContainsString('OpenAI', __('pages.legal.privacy'));
            $this->assertSame(array_keys(__('publication', [], 'en')), array_keys(require lang_path($locale.'/publication.php')));
            $this->assertStringContainsString(mb_substr($content->body($retention), 0, 18), __('pages.legal.privacy'));
            $this->assertStringContainsString(mb_substr($content->body($retention), 0, 18), __('pages.legal.terms'));
            $this->assertMatchesRegularExpression('/90|۹۰|٩٠/u', $content->body($retention));
            $this->assertMatchesRegularExpression('/90|۹۰|٩٠/u', __('studio_design.retention'));
        }
    }

    public function test_legacy_how_it_works_url_redirects_to_the_homepage_section(): void
    {
        $this->get('/how-it-works')->assertStatus(301)->assertRedirect('/#how');
        $this->get('/')->assertOk()->assertSee('id="how"', false);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/how-it-works');
    }

    public function test_public_auth_and_member_pages_share_the_same_footer(): void
    {
        $footer = function (string $url): string {
            $html = $this->get($url)->assertOk()
                ->assertDontSee('Create Music')
                ->assertDontSee('Turn your poetry and lyrics into downloadable music, reels, and visual assets.')
                ->assertDontSee('/how-it-works')
                ->getContent();
            $count = preg_match_all('~<footer class="pub-footer">.*?</footer>~s', $html, $matches);
            $this->assertSame(1, $count, $url);

            return $matches[0][0];
        };

        $homeFooter = $footer('/');
        foreach (['Turn your words into songs, in your language.', 'Create a song', 'Discover', 'Pricing',
            'How it works', 'Help', 'Contact us', 'About Shrang', 'Terms of Service', 'Privacy Policy',
            '© '.date('Y').' Shrang. All rights reserved.', '/favicons/shrang-mark-flat.png', 'href="/#how"'] as $text) {
            $this->assertStringContainsString($text, $homeFooter);
        }
        $this->assertSame(0, substr_count($homeFooter, '/lang/'));

        // Only the guest homepage sends the Create link directly to sign-up.
        $otherFooter = str_replace('href="'.route('register').'"', 'href="'.route('create').'"', $homeFooter, $changed);
        $this->assertSame(1, $changed);

        foreach (['/help', '/about', '/terms', '/privacy', '/support', '/discover', '/pricing',
            '/login', '/register', '/forgot-password'] as $url) {
            $this->assertSame($otherFooter, $footer($url), $url);
        }

        $this->actingAs(User::factory()->create(['is_active' => true]));
        foreach (['/', '/create', '/dashboard', '/credits', '/account'] as $url) {
            $this->assertSame($otherFooter, $footer($url), $url);
        }
    }

    public function test_english_copy_is_rendered_without_music_provider_labels(): void
    {
        foreach (['/', '/about', '/pricing', '/discover', '/help', '/support', '/login', '/register', '/terms'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/Lyria|Gemini|OpenAI|Google.s music/i', html_entity_decode(strip_tags($html)), $url);
        }
        $this->get('/about')->assertOk()->assertSeeText('Shrang turns your words into songs')
            ->assertSeeText('Make a song in the language you write in')->assertSeeText('Create a song');
        $article = HelpArticle::where('slug', 'song-languages')->firstOrFail();
        $old = $article->replicate();
        $old->slug = 'experimental-languages';
        $old->title = 'What does "Experimental" mean?';
        $old->save();
        $this->get($old->publicUrl())->assertStatus(301)->assertRedirect(route('help.index'));
        $this->get(route('help.index'))->assertOk()->assertDontSee('experimental-languages');
        $this->get($article->publicUrl())->assertOk()->assertDontSee('experimental-languages');
        $this->assertFalse(app(\App\Services\HelpContent::class)->published()->whereKey($old->id)->exists());
        $article->update(['body' => 'Choose your language. Some languages are marked Experimental — see the next article.']);
        $this->get($article->publicUrl())->assertOk()->assertSeeText('Choose your language.')->assertDontSeeText('Experimental');
        $article->update(['body' => "Shrang uses Google's music AI. Google officially supports singing in a few languages. Existing article text."]);
        $this->get($article->publicUrl())->assertOk()
            ->assertSeeText('The music AI behind Shrang officially supports singing in a few languages. Existing article text.')
            ->assertDontSeeText("Google's music AI");
        $this->assertStringContainsString("The music AI couldn't use these lyrics.", GenerationErrorCatalog::user('provider_rejected'));
        $admin = User::factory()->create(['is_active' => true, 'role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.error-messages'))->assertOk()
            ->assertSeeText("The music AI couldn't use these lyrics.")->assertDontSeeText('ui.errors.error_provider_rejected');
    }

    public function test_checkout_return_waits_for_its_own_paid_order(): void
    {
        $this->withoutExceptionHandling();
        $owner = User::factory()->create(['credit_balance' => 0, 'is_active' => true]);
        $other = User::factory()->create(['is_active' => true]);
        $order = \App\Models\PaymentOrder::create([
            'user_id' => $owner->id, 'purchased_credits' => 20, 'amount_cents' => 100,
            'currency' => 'USD', 'status' => 'pending',
        ]);
        $url = route('credits', ['success' => 1, 'order' => $order->id]);
        $this->actingAs($owner)->get($url)->assertOk()->assertSeeText('Payment received. Your credits will appear in a moment.')
            ->assertDontSeeText('Your credits have been added.');
        $order->update(['status' => 'paid', 'paid_at' => now()]);
        $owner->update(['credit_balance' => 20]);
        $this->get($url)->assertOk()->assertSeeText('Your credits have been added.');
        $this->actingAs($other)->get($url)->assertOk()->assertDontSeeText('Your credits have been added.');
    }

    public function test_user_mail_copy_uses_one_signature_and_translated_subjects(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $user = User::factory()->create(['name' => 'Sample']);
        $messages = [
            [new \App\Mail\WelcomeMail($user, 20), 'Welcome to Shrang', 'Turn your poem or lyrics into a song'],
            [(new \App\Notifications\VerifyEmail)->toMail($user), 'Confirm your email for Shrang', 'Confirm my email'],
            [(new \App\Notifications\ResetPassword('synthetic'))->toMail($user), 'Reset your Shrang password', 'Choose a new password'],
            [(new \App\Notifications\ConfirmGoogleLogin('123456'))->toMail($user), 'Your Shrang sign-in code', 'Here’s your code to finish Google sign-in.'],
            [new \App\Mail\AccountDeletedMail, 'Your Shrang account was deleted', 'We’ve deleted your account and its files as you asked.'],
            [new \App\Mail\ShrangTransactionalMail(__('pages.mail.support_subject'), 'emails.support-confirmation', [
                'ticket' => (object) ['name' => 'Sample', 'subject' => 'Example'],
            ]), 'We got your message', 'usually reply within 1–2 days.'],
        ];
        foreach ($messages as [$mail, $subject, $body]) {
            $this->assertSame($subject, $mail->envelope()->subject);
            $html = $mail->render();
            $this->assertStringContainsString($body, html_entity_decode(strip_tags($html)));
            $this->assertSame($body === 'Confirm my email' ? 0 : 1, substr_count($html, 'With warmth, The Shrang team'));
            $this->assertStringNotContainsString('Regards,', $html);
        }
    }

    public function test_create_guides_are_linked_and_localized_in_each_interface(): void
    {
        $articles = [
            'getting-started' => ['create-your-first-song'],
            'creating-songs' => ['paste-your-poem', 'birthday-song', 'write-for-me', 'style-and-voice', 'song-lengths', 'background-music'],
            'languages-and-pronunciation' => ['song-languages', 'pronunciation-tips'],
            'account-and-privacy' => ['song-privacy'],
        ];
        foreach (array_keys(config('interface.locales')) as $lang) {
            if ($lang !== 'en') {
                app(\App\Services\LanguageService::class)->setInterfaceEnabled($lang, true);
            }
            $prefix = $lang === 'en' ? '' : '/'.$lang;
            foreach ($articles as $topic => $slugs) {
                foreach ($slugs as $slug) {
                    $page = $this->get("$prefix/help/$topic/$slug")->assertOk()
                        ->assertSee('<article lang="'.$lang.'">', false);
                    if ($slug === 'pronunciation-tips') {
                        $page->assertSee(__('studio_design.another_song', [], $lang));
                    }
                    if ($slug === 'create-your-first-song') {
                        $page->assertSee("$prefix/help/creating-songs/paste-your-poem")
                            ->assertSee("$prefix/help/creating-songs/birthday-song")
                            ->assertSeeInOrder(array_map(fn ($key) => __($key, [], $lang), [
                                'ui.product.create_song', 'ui.song_choice.write', 'ui.song_choice.have',
                                'ui.product.background_music', 'create_start.continue', 'create_start.keep',
                                'publication.public', 'publication.private', 'ui.product.create_song',
                            ]));
                    }
                    if (in_array($slug, ['paste-your-poem', 'birthday-song'])) {
                        $title = $lang === 'en' ? __('purchase.'.$slug, [], $lang) : __('help.articles.'.$slug.'.title', [], $lang);
                        $page->assertSee($title)->assertSee(__($slug === 'birthday-song' ? 'ui.song_choice.write' : 'ui.song_choice.have', [], $lang));
                    }
                    if ($directory = getenv('SHRANG_WRITER_BROWSER_DIR')) {
                        file_put_contents($directory.'/'.$lang.'-'.$slug.'.html', $page->getContent());
                    }
                }
            }
        }
    }

    public function test_help_home_topics_search_and_redirect(): void
    {
        $this->assertDatabaseCount('help_topics', 7);
        $this->assertSame(27, HelpArticle::where('published', true)->count());
        $this->get('/faq')->assertStatus(301)->assertRedirect('/help');
        $this->get('/help')->assertOk()->assertSee('How can we help?')->assertSee('Browse by topic')
            ->assertSee('Pronunciation tips')->assertSee('Popular questions')->assertSee('See all error messages')
            ->assertSee("Ask Shrang's helper");
        $this->get('/help/getting-started')->assertOk()->assertSee('Create your first song');
        $this->get('/help?q=Vinyl+Spin')->assertOk()->assertSee('Making a reel')->assertDontSee('Free credits when you sign up');
        $this->get('/help?q=Buying+credits')->assertOk()->assertSee('Buying credits');
        $this->get('/help?q=%25')->assertOk()->assertSee('No published articles match your search.');
        $this->get('/support')->assertOk()->assertSee('Find answers in the Help center');
        $this->get('/about')->assertOk()->assertSee('Made for many languages');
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
        $this->get($article->publicUrl())->assertSee('Cover');
        app(\App\Services\LanguageService::class)->setInterfaceEnabled('fa', true);
        $this->get('/fa'.parse_url($article->publicUrl(), PHP_URL_PATH))->assertSee($fields['title']);
        $this->get('/fa/help?q=Couverture')->assertSee($fields['title']);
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
        $specific = ['known_work' => 'lyrics-not-accepted', 'provider_rejected' => 'lyrics-not-accepted', 'timeout' => 'song-taking-a-long-time', 'no_image' => 'cover-art', 'billing_insufficient_credits' => 'buying-credits'];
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
