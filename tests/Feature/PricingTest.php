<?php

namespace Tests\Feature;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Mail\WelcomeMail;
use App\Models\AuditLog;
use App\Models\Clip;
use App\Models\CreditPackage;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\AI\LyriaModeResolver;
use App\Services\CreditService;
use App\Services\GenerationBillingService;
use App\Services\PricingService;
use App\Services\ReelDailyLimit;
use App\Services\TurnstileVerifier;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class PricingTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    public function test_inactive_pack_is_hidden_and_old_links_offer_a_localized_choice_until_reactivated(): void
    {
        $this->app->instance(\App\Services\GeoLiteCountry::class, $this->fakeCheckoutCountry());
        foreach ([['Mini',30,149], ['Starter',70,299], ['Creator',200,799], ['Pro',450,1699]] as $i => [$name,$credits,$price]) {
            $packs[] = CreditPackage::create(compact('name', 'credits') + [
                'price_cents' => $price, 'sort_order' => $i, 'currency' => 'USD', 'is_active' => true,
            ]);
        }
        [$mini,$starter,$creator,$pro] = $packs;
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $state = route('admin.packages.state', $mini);
        $this->actingAs($admin)->patch($state, ['state' => 'deactivate'])->assertSessionHasNoErrors();
        auth()->logout();
        $buyer = $this->owner(0);
        foreach (array_keys(config('interface.locales')) as $locale) {
            if ($locale !== 'en') app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, true);
            $link = fn ($page, $params = []) => \App\Services\InterfaceLinks::route($page, $params, locale: $locale);
            $message = __('checkout.choose_another', [], $locale);
            $this->post($link('pricing.start', $mini))->assertRedirect($link('pricing'));
            $this->get($link('pricing'))->assertOk()->assertSee($message);
            foreach (['home','pricing'] as $page) {
                $this->get($link($page))->assertOk()->assertDontSee($mini->id)->assertDontSee('1.49')
                    ->assertSeeInOrder([$starter->id, $creator->id, $pro->id])->assertSee(__('checkout.popular', [], $locale));
            }
            $buyer->update(['preferred_language' => $locale]);
            $this->actingAs($buyer)->post(route('credits.buy'), ['package_id' => $mini->id])
                ->assertRedirect($link('credits'))->assertSessionHasNoErrors();
            $this->get($link('credits'))->assertOk()->assertSee($message)->assertDontSee($mini->id)
                ->assertSeeInOrder([$starter->id, $creator->id, $pro->id]);
            $offer = $this->get($link('create'))->assertOk()->assertDontSee($mini->id)
                ->assertSeeInOrder([$starter->id, $creator->id, $pro->id])
                ->assertDontSee('<a data-other-packs', false)->assertSee(__('offer.later', [], $locale));
            self::assertNull(\App\Console\Commands\LiveCheck::contentFailure('Create', new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(200, [], $offer->getContent()))));
            $this->get($link('help.article', ['topic'=>'credits-and-payments', 'article'=>'buying-credits']))
                ->assertOk()->assertDontSee('1.49')->assertDontSee('Mini');
            auth()->logout();
        }
        $this->actingAs($buyer)->withSession(['pricing.package' => ['id' => $mini->id, 'locale' => 'ps']])
            ->get(route('pricing.resume'))->assertRedirect(url('/ps/pricing'))->assertSessionHas('choose_another_pack');
        $this->get(route('gifts.create', $mini))->assertRedirect()->assertSessionHas('choose_another_pack');
        $this->post(route('credits.checkout'), ['package_id' => $mini->id])->assertRedirect()->assertSessionHas('choose_another_pack');
        $this->assertDatabaseCount('payment_orders', 0);
        $this->actingAs($admin)->patch($state, ['state' => 'activate'])->assertSessionHasNoErrors();
        $this->actingAs($buyer)->get('/create')->assertOk()->assertSeeInOrder([$mini->id,$starter->id,$creator->id])
            ->assertSee('<a data-other-packs', false);
        $this->get('/credits')->assertSeeInOrder([$mini->id,$starter->id,$creator->id,$pro->id]);
    }

    public function test_late_pack_payment_grants_snapshot_and_thanks_once_after_a_generic_reminder(): void
    {
        Mail::fake();
        $buyer = $this->owner(0);
        $mini = CreditPackage::create(['name'=>'Mini', 'credits'=>30, 'price_cents'=>149, 'currency'=>'USD', 'is_active'=>true]);
        $session = 'cs_test_'.Str::random(12);
        $order = \App\Models\PaymentOrder::create([
            'user_id'=>$buyer->id, 'credit_package_id'=>$mini->id, 'amount_cents'=>149, 'currency'=>'USD',
            'stripe_payment_intent_id'=>$session, 'purchased_credits'=>30, 'package_name_snapshot'=>'Mini', 'status'=>'pending',
        ]);
        $mini->update(['is_active'=>false]);
        foreach (array_keys(config('interface.locales')) as $lang) {
            $mail = \App\Services\EmailExamples::reminder($buyer, \App\Services\Reminders::settings(), 'unfinished_purchase', $lang, null, false);
            $content = $mail->contentData;
            self::assertDoesNotMatchRegularExpression('/Mini|1[.,]49/i', $content['title'].$content['body'].$content['button']);
            self::assertSame(\App\Services\InterfaceLinks::route('credits', locale: $lang), $content['action']);
        }
        $intent = 'pi_'.Str::random(12);
        foreach ([1,2] as $attempt) {
            $event = \App\Models\WebhookEvent::create([
                'source'=>'stripe', 'event_type'=>'payment_intent.succeeded', 'idempotency_key'=>Str::uuid(),
                'payload'=>['type'=>'payment_intent.succeeded', 'data'=>['object'=>[
                    'id'=>$intent, 'payment_details'=>['order_reference'=>$session],
                ]]], 'signature_verified'=>true, 'status'=>'received', 'created_at'=>now(),
            ]);
            (new \App\Jobs\ProcessWebhookJob($event->id))->handle(app(\App\Actions\TopUpCreditsAction::class));
        }
        self::assertSame('paid', $order->fresh()->status);
        self::assertSame('Mini', $order->fresh()->package_name_snapshot);
        self::assertSame(30, (int) $buyer->fresh()->credit_balance);
        self::assertSame(1, $buyer->creditTransactions()->where('payment_order_id', $order->id)->count());
        Mail::assertSent(\App\Mail\ShrangTransactionalMail::class, 1);
        $thanks = Mail::sent(\App\Mail\ShrangTransactionalMail::class)->sole();
        self::assertSame('emails.purchase-thanks', $thanks->viewName);
        self::assertStringContainsString('30', $thanks->templateData['fields'][1]);
    }

    public function test_privacy_links_to_db_ip_in_every_interface_language(): void
    {
        foreach (array_keys(config('interface.locales')) as $locale) {
            if ($locale !== 'en') {
                app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, true);
            }
            $this->assertTrue(\Illuminate\Support\Facades\Lang::hasForLocale('legal.ip_attribution', $locale));
            $this->get(\App\Services\InterfaceLinks::route('privacy', locale: $locale))->assertOk()
                ->assertSee('href="https://db-ip.com/"', false)
                ->assertSee(__('legal.ip_attribution', [], $locale));
        }
    }

    public function test_gift_switch_does_not_override_location_or_remove_direct_links(): void
    {
        $this->app->instance(\App\Services\GeoLiteCountry::class, $this->fakeCheckoutCountry());
        $package = CreditPackage::create(['name' => 'Creator', 'credits' => 100, 'price_cents' => 500, 'currency' => 'USD', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $member = $this->owner();
        $gift = route('gifts.create', $package);
        $change = ['key' => \App\Models\CreditGift::EVERYONE, 'value' => 1];
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8']);
        $this->get('/pricing')->assertOk()->assertSeeInOrder([__('pages.pricing.free_to_start'), __('checkout.popular')])
            ->assertDontSee($gift)->assertDontSee(__('gifts.intro'));
        $this->actingAs($member)->get($gift)->assertOk();
        $this->post(route('admin.settings.update'), $change)->assertForbidden();
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee('Gift credits for everyone');
        $this->post(route('admin.settings.update'), $change)->assertRedirect()->assertSessionHasNoErrors();
        foreach (['/', '/pricing', '/credits'] as $path) {
            $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->get($path)->assertOk()->assertSee($gift);
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->get($path)->assertOk()->assertDontSee($gift)->assertDontSee(__('gifts.intro'));
            $this->withServerVariables(['REMOTE_ADDR' => '202.86.16.1'])->get($path)->assertOk()
                ->assertSee(__('checkout.ask'))->assertDontSee(__('gifts.buy'))->assertDontSee(__('gifts.intro'));
        }
        $change['value'] = 0;
        $this->post(route('admin.settings.update'), $change)->assertRedirect();
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->get('/pricing')->assertOk()
            ->assertSeeInOrder([__('checkout.popular'), __('pages.pricing.free_to_start')])->assertDontSee($gift);
    }

    public function test_full_song_top_up_is_once_only_and_shown_on_next_login(): void
    {
        Mail::fake();
        Notification::fake();
        AuditLog::where('action', 'first_full_song.applied')->delete();
        $gift = $this->owner(4);
        $low = $this->owner(3);
        $high = $this->owner(5);
        $admin = User::factory()->create(['role' => 'admin', 'credit_balance' => 4]);
        $paid = $this->owner(4);
        $refunded = $this->owner(4);
        $legacy = $this->owner(4);
        DB::table('credit_transactions')->insert([
            'id' => Str::uuid(), 'user_id' => $legacy->id, 'type' => 'credit',
            'reason' => 'stripe_payment', 'amount' => 30, 'created_at' => now(),
        ]);
        foreach (['paid' => $paid, 'refunded' => $refunded] as $status => $buyer) {
            DB::table('payment_orders')->insert([
                'id' => Str::uuid(), 'user_id' => $buyer->id, 'amount_cents' => 149,
                'currency' => 'USD', 'status' => $status, 'paid_at' => now(),
            ]);
        }
        $plan = require database_path('migrations/2026_12_20_230000_apply_first_full_song_plan.php');
        $plan->up();
        $later = $this->owner(4);
        $plan->up();
        self::assertSame(10, $gift->fresh()->credit_balance);
        foreach ([$low, $high, $admin, $paid, $refunded, $legacy, $later] as $other) {
            self::assertSame($other->credit_balance, $other->fresh()->credit_balance);
        }
        self::assertSame(1, DB::table('credit_transactions')->where('reason', 'first-full-song top-up')->count());
        $this->assertDatabaseHas('credit_transactions', [
            'user_id' => $gift->id, 'amount' => 6, 'type' => 'credit', 'reason' => 'first-full-song top-up',
        ]);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Notification::assertNothingSent();
        $line = 'You now have 10 credits — enough for a full song.';
        $this->actingAs($gift)->get(route('create'))->assertOk()->assertDontSeeText($line);
        auth()->login($gift->fresh());
        $this->get(route('create'))->assertOk()->assertSeeText($line)->assertSee('aria-label="Dismiss"', false);
        $this->get(route('create'))->assertOk()->assertDontSeeText($line);
        auth()->login($gift->fresh());
        $this->get(route('create'))->assertOk()->assertDontSeeText($line);
        auth()->login($paid);
        $this->get(route('create'))->assertOk()->assertDontSeeText($line);
    }

    public function test_leftover_check_uses_current_price_and_never_rejects_remainders(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        $package = CreditPackage::create(['name' => 'Sample', 'credits' => 70, 'price_cents' => 299, 'currency' => 'USD']);
        $read = function () {
            $html = $this->get(route('admin.packages.index'))->assertOk()->assertSee('Leftover check')->getContent();
            return preg_replace('/\s+/u', ' ', strip_tags(explode('</table>', explode('id="leftover-check"', $html)[1])[0]));
        };
        $clean = $read();
        self::assertStringContainsString('Free credits 10 1 0', $clean);
        self::assertStringContainsString('Sample 70 7 0', $clean);
        $package->update(['credits' => 73]);
        self::assertStringContainsString('Sample 73 7 3 ⚠️', $read());
        app(AdminSettingsService::class)->setPricing('free_tier_bonus', 16, null, 'system');
        self::assertStringContainsString('Free credits 16 1 6 ⚠️', $read());
        app(AdminSettingsService::class)->setPricing('credit_cost_song_180', 8, null, 'system');
        self::assertStringContainsString('Sample 73 9 1 ⚠️', $read());
    }

    public function test_three_pack_offer_creates_matching_checkout_without_payment(): void
    {
        $this->app->instance(\App\Services\GeoLiteCountry::class, $this->fakeCheckoutCountry());
        $this->withServerVariables(['REMOTE_ADDR' => '202.86.16.1']);
        $packs = [];
        foreach (['Mini'=>[30,149], 'Starter'=>[70,299], 'Creator'=>[200,799], 'Pro'=>[450,1699]] as $name => [$credits,$price]) {
            $packs[] = CreditPackage::create(['name'=>$name,'credits'=>$credits,'price_cents'=>$price,'currency'=>'USD','is_active'=>true]);
        }
        $buyer = $this->owner(0);
        $this->actingAs($buyer);
        $clip = $this->ready($buyer);
        foreach (array_keys(config('interface.locales')) as $locale) {
            if ($locale !== 'en') app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, true);
            $buyer->update(['preferred_language'=>$locale]);
            foreach ([0,2] as $balance) {
                $buyer->update(['credit_balance'=>$balance]);
                if (($directory = getenv('SHRANG_OFFER_BROWSER_DIR')) && in_array($locale, ['en','ps'], true)) {
                    $studio = $this->get(route('studio.show', $clip))->assertOk();
                    file_put_contents("$directory/$locale-$balance-studio.html", $studio->getContent());
                }
                foreach (['song'=>'/create', 'bed'=>'/create?mode=bed', 'dialog'=>'/credits'] as $kind => $path) {
                    $response = $this->get($path)->assertOk();
                    $response->assertSee('data-action-line', false);
                    if ($kind !== 'dialog') {
                        $title = !$balance ? __('offer.title') : __('offer.'.$kind.'_need', ['needed'=>6,'balance'=>$balance]);
                        $response->assertSeeTextInOrder([$title, __('offer.'.$kind.'_line'), $packs[0]->displayName(), $packs[1]->displayName(), $packs[2]->displayName()])
                            ->assertDontSee($packs[3]->id);
                    }
                    if ($directory = getenv('SHRANG_OFFER_BROWSER_DIR')) {
                        file_put_contents("$directory/$locale-$balance-$kind.html", $response->getContent());
                    }
                }
            }
        }
        $buyer->update(['credit_balance'=>0,'preferred_language'=>'en']);
        $response = $this->get('/create')->assertOk();
        $doc = new \DOMDocument();
        @$doc->loadHTML($response->getContent());
        $forms = $doc->getElementById('song-offer')->getElementsByTagName('form');
        self::assertSame(3, $forms->length);
        $fake = new class extends \App\Services\PaymentService {
            public array $sessions = [];
            protected function createCheckoutSessionAtProvider(array $parameters): object
            {
                $this->sessions[] = $parameters;
                return (object) ['id'=>'cs_test_offer_'.count($this->sessions),'payment_intent'=>null,'url'=>'https://checkout.example.test/session'];
            }
        };
        $this->app->instance(\App\Services\PaymentService::class, $fake);
        foreach ($forms as $i => $form) {
            $fields = [];
            foreach ($form->getElementsByTagName('input') as $input) {
                $fields[$input->getAttribute('name')] = $input->getAttribute('value');
            }
            self::assertSame($packs[$i]->id, $fields['package_id']);
            self::assertSame(route('credits.buy'), $form->getAttribute('action'));
            $this->post($form->getAttribute('action'), $fields)->assertRedirect('https://checkout.example.test/session');
            $checkout = $fake->sessions[$i];
            self::assertSame($packs[$i]->id, $checkout['metadata']['credit_package_id']);
            self::assertSame($packs[$i]->price_cents, $checkout['line_items'][0]['price_data']['unit_amount']);
            self::assertSame('usd', $checkout['line_items'][0]['price_data']['currency']);
            $this->assertDatabaseHas('payment_orders', ['credit_package_id'=>$packs[$i]->id, 'purchased_credits'=>$packs[$i]->credits]);
        }
        foreach (['/pricing','/credits','/'] as $url) {
            $prices = $this->get($url)->assertOk();
            foreach ([3,7,20,45] as $number) {
                $prices->assertSeeText("$number full 3-minute songs");
            }
        }
        self::assertSame(0, (int)$buyer->fresh()->credit_balance);
        Http::assertNothingSent();
    }

    public function test_full_song_offer_in_all_interfaces(): void
    {
        foreach (array_keys(config('interface.locales')) as $locale) {
            $promise = explode(' · ', __('pages.home.hero_promise', [], $locale))[0];
            foreach (['pages.home.free_desc', 'pages.mail.welcome_pending', 'pages.mail.welcome_credits',
                'pages.pricing.signup_offer', 'pages.pricing.free_intro', 'ui.auth.register_sub',
                'ui.verification_notices.granted', 'ui.verification_notices.pending',
                'questions.2.1', 'reminders.verify_reminder.1', 'reminders.first_song.1'] as $key) {
                $copy = __($key, ['credits' => 10, 'bonus' => 10], $locale);
                self::assertStringContainsString($promise, $copy, "$locale $key");
                self::assertDoesNotMatchRegularExpression('/14|۱۴|١٤|१४/u', $copy);
            }
            self::assertTrue(\Illuminate\Support\Facades\Lang::hasForLocale('plan.notice', $locale));
        }
    }

    public function test_free_plan_grants_and_full_length_access(): void
    {
        $this->assertSame(10, app(\App\Services\SignupBonusService::class)->amount());
        foreach (array_keys(config('interface.locales')) as $lang) {
            foreach (['first_song', 'verify_reminder'] as $type) {
                $fields = \App\Services\EmailExamples::fields((object) [], $type, $lang);
                $this->assertStringContainsString('{credits}', $fields[1]);
                $this->assertStringContainsString('10', \App\Services\EmailExamples::personalize($fields, $type, $lang, 'Test', 10)[1]);
            }
        }
        $old = str_replace(["\n", ' Your first full song is free.'], ["\r\n", ''], __('reminders.first_song.1'));
        $previous = (object) ['texts' => ['en' => ['first_song' => ['Title', $old, 'Button']]]];
        self::assertSame(__('reminders.first_song.1'), \App\Services\EmailExamples::fields($previous, 'first_song', 'en')[1]);
        $saved = (object) ['texts' => ['en' => ['first_song' => ['Title', 'You have 20 free credits.', 'Button']]]];
        $this->assertSame('You have {credits} free credits.', \App\Services\EmailExamples::fields($saved, 'first_song', 'en')[1]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->post(route('admin.settings.update'), [
            'key' => 'free_three_minute_songs', 'value' => 1,
        ])->assertSessionHasErrors('key');
        \App\Models\AdminSetting::create(['key' => 'free_three_minute_songs', 'value' => '0', 'cast' => 'bool', 'label' => 'Old override']);
        $member = $this->owner(10);
        $this->assertFalse($member->hasPaidAccess());
        $job = $this->responseJob($this->actingAs($member)->post(route('create.song'), ['visibility' => 'private',
            'submission_token' => (string) Str::uuid(), 'language' => 'en',
            'lyrics' => 'Synthetic words', 'song_length' => 180,
        ]));
        $this->assertSame(180, $job->request_metadata['requested_duration']);
        $this->assertSame(10, $job->credits_reserved);
        Bus::assertDispatched(GenerateSongJob::class, 1);
    }

    public function test_free_three_minute_regeneration_reserves_the_same_cost(): void
    {
        $member = $this->owner(10);
        $clip = $this->ready($member, 180, 180);
        $job = $this->responseJob($this->actingAs($member)->post(route('studio.audio.regenerate', $clip), [
            'submission_token' => (string) Str::uuid(),
        ]));
        $this->assertSame(180, $job->request_metadata['requested_duration']);
        $this->assertSame(10, $job->credits_reserved);
        Bus::assertDispatched(GenerateSongJob::class, 1);
    }

    public function test_free_three_minute_song_requires_the_normal_credit_balance(): void
    {
        $this->actingAs($this->owner(9))->post(route('create.song'), ['visibility' => 'private',
            'submission_token' => (string) Str::uuid(), 'language' => 'en',
            'lyrics' => 'Synthetic words', 'song_length' => 180,
        ])->assertSessionHasErrors(['credits' => __('ui.credits_messages.insufficient_credits_you_need_cost_credits_but', [
            'cost' => 10, 'balance' => 9,
        ])]);
        Bus::assertNotDispatched(GenerateSongJob::class);
        $this->assertDatabaseCount('credit_reservations', 0);
    }

    public function test_free_members_see_three_minutes_in_every_interface(): void
    {
        $member = $this->owner(14);
        $this->assertFalse($member->hasPaidAccess());
        foreach (array_keys(config('interface.locales')) as $locale) {
            if ($locale !== 'en') {
                app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, true);
            }
            $member->update(['preferred_language' => $locale]);
            $this->actingAs($member)->get('/create')->assertOk()
                ->assertSee('name="song_length" value="180"', false)
                ->assertSeeText(__('ui.create_lengths.three_minutes', [], $locale))
                ->assertDontSee('data-paid-length', false)->assertDontSee('data-unlock-full', false)
                ->assertDontSeeText('For paid users');
        }
    }

    public function test_full_song_from_studio_preserves_the_original_choices_before_and_after_purchase(): void
    {
        $this->app->instance(\App\Services\GeoLiteCountry::class, $this->fakeCheckoutCountry());
        $member = $this->owner(14);
        $pack = CreditPackage::create(['name' => 'Starter', 'credits' => 100, 'price_cents' => 500,
            'currency' => 'USD', 'is_active' => true, 'sort_order' => 1]);
        $directory = getenv('SHRANG_WIZARD_BROWSER_DIR');
        $clip = $this->ready($member, 60, 60);
        $clip->generationJobs()->first()->update(['request_metadata' => [
            'requested_duration' => 60, 'style' => 'acoustic', 'voice' => 'female',
        ]]);
        $this->actingAs($member)->get(route('studio.show', $clip))->assertOk()
            ->assertSeeText(__('song_edit.another'))
            ->assertSee('value="acoustic"  selected',false)
            ->assertSee('value="female" selected',false)
            ->assertSee('value="60" data-cost="8" data-price="8 credits" selected',false)
            ->assertSee('value="180" data-cost="10"',false);
        foreach (['1', '0'] as $free) {
            $this->post(route('studio.reuse-lyrics', $clip), ['full_song' => 1])
                ->assertSessionHasInput('lyrics', 'Synthetic words')->assertSessionHasInput('language', 'en')
                ->assertSessionHasInput('song_length', 180)->assertSessionHasInput('style', 'acoustic')
                ->assertSessionHasInput('voice', 'female')->assertSessionHasInput('_progress_step', 6);
            $page = $this->get('/create')->assertOk()->assertDontSee('data-paid-length', false)
                ->assertSee('data-prefill-step="6"', false)->assertSee($pack->id);
            $page->assertDontSeeText('For paid users')->assertSee('name="song_length" value="180" checked', false);
            if ($directory) {
                file_put_contents($directory.'/blank-'.$free.'.html', $this->get('/create')->assertOk()->getContent());
                file_put_contents($directory.'/full-'.$free.'.html', $page->getContent());
            }
            if ($free === '1') {
                \App\Models\PaymentOrder::create(['status' => 'paid', 'paid_at' => now(), 'user_id' => $member->id,
                    'credit_package_id' => $pack->id, 'amount_cents' => 500, 'currency' => 'USD',
                    'purchased_credits' => 100, 'package_name_snapshot' => 'Starter']);
            }
        }
    }

    public function test_create_preserves_first_break_and_invisible_characters_in_clip_and_job(): void
    {
        $this->actingAs($this->owner());
        foreach (["\r", "\r\n", "\n", "\u{2028}", "\u{2029}", "\u{0085}", "\v", "\f", ''] as $break) {
            $lyrics = "First\u{200C}line".$break."Second\u{200D}line\nThird\u{200B}line\nFourth\u{FEFF}line";
            $job = $this->responseJob($this->post(route('create.song'), [
                'submission_token' => (string) Str::uuid(), 'visibility' => 'private',
                'language' => 'en', 'lyrics' => $lyrics, 'song_length' => 30,
            ]));
            self::assertSame($lyrics, $job->clip->lyrics_input);
            self::assertSame($lyrics, $job->retry_request['input']['lyrics']);
            Bus::assertDispatched(GenerateSongJob::class, function ($command) use ($job, $lyrics) {
                $params = (new \ReflectionProperty($command, 'params'))->getValue($command);
                return $params['generation_job_id'] === $job->id && $params['lyrics'] === $lyrics;
            });
        }
    }

    public function test_fallback_title_ends_at_the_first_lyric_break(): void
    {
        foreach (["\r", "\r\n", "\n", "\u{2028}", "\u{2029}", "\u{0085}", "\v", "\f"] as $break) {
            $clip = new Clip(['lyrics_input' => "First".$break."Second\nThird"]);
            self::assertSame('First', $clip->display_title);
            $clip->title = 'My own title';
            self::assertSame('My own title', $clip->display_title);
        }
    }

    public function test_create_shows_the_withheld_bonus_reason_once_per_account(): void
    {
        $this->app->instance(\App\Services\GeoLiteCountry::class, $this->fakeCheckoutCountry());
        CreditPackage::create(['name'=>'Small', 'credits'=>90, 'price_cents'=>425, 'currency'=>'USD', 'is_active'=>true]);
        foreach (array_keys(config('interface.locales')) as $locale) {
            foreach (['offer.needed', 'ui.verification_notices.blocked_email', 'ui.verification_notices.blocked_ip'] as $key) {
                self::assertTrue(\Illuminate\Support\Facades\Lang::hasForLocale($key, $locale), $locale.' '.$key);
            }
        }
        foreach (['blocked_ip', 'blocked_email'] as $status) {
            $user = $this->owner(0);
            $user->forceFill(['signup_bonus_status'=>$status])->save();
            $message = __('ui.verification_notices.'.$status);
            $this->actingAs($user)->get('/create')->assertOk()->assertSeeTextInOrder([$message, __('offer.title')]);
            $this->flushSession();
            $this->actingAs($user)->get('/create?mode=bed')->assertOk()->assertDontSeeText($message)->assertSeeText(__('offer.title'));
            $this->assertSame($status, $user->fresh()->signup_bonus_status);
        }
        $this->assertDatabaseCount('credit_transactions', 0);
    }

    public function test_song_offer_gates_entry_and_preserves_short_and_unverified_paths(): void
    {
        $this->app->instance(\App\Services\GeoLiteCountry::class, $this->fakeCheckoutCountry());
        $this->get('/create')->assertRedirect();
        $member = $this->owner(0);
        $this->actingAs($member);
        $pack = CreditPackage::create(['name'=>'Small', 'credits'=>90, 'price_cents'=>425, 'currency'=>'USD', 'is_active'=>true]);
        CreditPackage::create(['name'=>'Starter', 'credits'=>200, 'price_cents'=>800, 'currency'=>'USD', 'is_active'=>true]);
        app(\App\Services\AdminSettingsService::class)->set('create_v2_enabled', 1);
        foreach (['/create', '/create?lang=ps&style=ghazal', '/create?mode=bed'] as $path) {
            $this->get($path)->assertOk()->assertSee($pack->id)->assertDontSee('id="create-v2"', false)
                ->assertSeeText(__('offer.title'))->assertSeeText('9 full 3-minute songs')
                ->assertSeeText('$4.25')->assertSeeText('Buy')->assertDontSee('<dialog id="song-offer"', false);
        }
        foreach (['create.song','create.bed'] as $action) {
            $this->post(route($action))->assertRedirect(route('create'));
        }
        $this->assertDatabaseCount('generation_jobs', 0);
        $member->forceFill(['email_verified_at'=>null, 'signup_bonus_status'=>'pending'])->save();
        $this->get('/create')->assertOk()->assertSeeText('Verify your email')->assertDontSee($pack->id)
            ->assertDontSeeText(__('offer.title'));
        $member->forceFill(['email_verified_at'=>now(), 'credit_balance'=>app(\App\Services\CreditService::class)->minimumSongCost()])->save();
        $this->get('/create')->assertOk()->assertSee('id="create-v2"', false)
            ->assertSee('<dialog id="song-offer"', false)->assertDontSee('class="create-v2__buy"', false);
    }

    public function test_low_balance_ties_keep_starter_then_last_paid_first(): void
    {
        $this->app->instance(\App\Services\GeoLiteCountry::class, $this->fakeCheckoutCountry());
        $member = $this->owner(0);
        $pack = ['credits' => 100, 'price_cents' => 500, 'currency' => 'USD', 'is_active' => true];
        $creator = CreditPackage::create(['name' => 'Creator', 'sort_order' => 1] + $pack);
        $starter = CreditPackage::create(['name' => 'Starter', 'sort_order' => 2] + $pack);
        $this->actingAs($member)->get('/create')->assertOk()->assertSee('data-credit-offer', false)
            ->assertSeeInOrder([$starter->id, $creator->id])->assertSee(__('offer.packs'));
        $order = ['user_id' => $member->id, 'credit_package_id' => $creator->id, 'amount_cents' => 500,
            'currency' => 'USD', 'purchased_credits' => 100, 'package_name_snapshot' => 'Creator'];
        $paid = \App\Models\PaymentOrder::create(['status' => 'paid', 'paid_at' => now()] + $order);
        $pending = \App\Models\PaymentOrder::create(['status' => 'pending', 'credit_package_id' => $starter->id] + $order);
        $this->get('/create')->assertOk()->assertSeeInOrder([$creator->id, $starter->id]);
        $this->get(route('credits', ['success' => 1, 'order' => $pending->id]))->assertOk()->assertDontSee('location.replace(target.href)', false);
        $this->get(route('credits', ['success' => 1, 'order' => $paid->id]))->assertOk()->assertSee('location.replace(target.href)', false);
        $creator->update(['is_active' => false]);
        $this->get('/create')->assertOk()->assertSee($starter->id)->assertDontSee($creator->id);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->get('/create')
            ->assertOk()->assertDontSee('data-credit-offer')->assertSee(__('checkout.restricted'));
    }

    public function test_shared_pack_survives_sign_in_and_does_not_start_a_purchase(): void
    {
        $pack = CreditPackage::create(['name' => 'Starter', 'price_cents' => 299, 'currency' => 'USD', 'credits' => 50, 'is_active' => true]);
        $buyer = $this->owner();
        $email = 'recipient@example.test';
        $url = route('gifts.create', ['package' => $pack, 'to' => encrypt('gift:'.$pack->id.':'.$email, false)]);
        $this->get($url)->assertRedirect();
        $this->assertSame($url, \App\Http\Controllers\Payments\PricingCheckoutController::afterAuth(request(), route('create')));
        $this->get($url)->assertRedirect();
        $this->post(route('login.store'), ['email' => $buyer->email, 'password' => 'password'])->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('value="'.$email.'"', false);
        $this->assertDatabaseCount('payment_orders', 0);
    }

    public function test_country_checkout_and_gift_request_in_four_languages(): void
    {
        $this->app->instance(\App\Services\GeoLiteCountry::class, $this->fakeCheckoutCountry());
        $pack = CreditPackage::create(['name' => 'Starter', 'price_cents' => 299, 'currency' => 'USD', 'credits' => 50, 'is_active' => true]);
        $recipient = $this->owner();
        $buyer = $this->owner();
        foreach (['en', 'ps', 'fa', 'fa-ir'] as $locale) {
            if ($locale !== 'en') {
                app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, true);
            }
            $recipient->update(['preferred_language' => $locale]);
            $buyer->update(['preferred_language' => $locale]);
            $this->actingAs($recipient);
            foreach ([\App\Services\InterfaceLinks::route('pricing', locale: $locale), route('credits')] as $page) {
                $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->get($page)->assertOk()
                    ->assertSee(route('credits.buy'))->assertDontSee('data-copy-gift')->assertDontSee('checkout-restricted-note');
                $af = $this->withServerVariables(['REMOTE_ADDR' => '202.86.16.1'])->get($page)->assertOk()
                    ->assertSee(__('checkout.afghanistan', [], $locale))->assertSee(__('checkout.ask', [], $locale))
                    ->assertSee(route('credits.buy'))->assertSee('https://wa.me/')->assertSee('mailto:?body=');
                $this->assertSame(1, substr_count($af->getContent(), 'checkout-afghanistan-note'));
                $this->assertSame(1, preg_match('/data-copy-gift="([^"]+)"/', $af->getContent(), $match));
                $url = html_entity_decode($match[1]);
                $this->assertStringStartsWith(route('gifts.create', $pack).'?', $url);
                $this->assertStringNotContainsString($recipient->email, urldecode($url));
                $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->get($page)->assertOk()
                    ->assertSee(__('checkout.restricted', [], $locale))->assertDontSee(route('credits.buy'))
                    ->assertDontSee(route('gifts.create', $pack))->assertDontSee('data-copy-gift');
            }
            $selection = ['pricing.package' => ['id' => $pack->id, 'locale' => $locale]];
            $this->withSession($selection)->withServerVariables(['REMOTE_ADDR' => '202.86.16.1'])
                ->get(route('pricing.resume'))->assertOk()->assertSee(__('checkout.ask', [], $locale))
                ->assertSee(route('credits.buy'))->assertDontSee('requestSubmit');
            $this->withSession($selection)->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])
                ->get(route('pricing.resume'))->assertOk()->assertSee(__('checkout.restricted', [], $locale))
                ->assertDontSee(route('credits.buy'))->assertDontSee('data-copy-gift');
            $this->actingAs($buyer)->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->get($url)
                ->assertOk()->assertSee(__('gifts.title', [], $locale))->assertSee('value="'.$recipient->email.'"', false);
        }
    }

    public function test_restricted_checkout_never_reaches_payment_transport(): void
    {
        $geo = $this->fakeCheckoutCountry();
        $this->app->instance(\App\Services\GeoLiteCountry::class, $geo);
        $pack = CreditPackage::create(['name' => 'Starter', 'price_cents' => 299, 'currency' => 'USD', 'credits' => 50, 'is_active' => true]);
        $this->app->instance(\App\Services\PaymentService::class, new class extends \App\Services\PaymentService
        {
            protected function createCheckoutSessionAtProvider(array $parameters): object
            {
                TestCase::fail('Unexpected hosted payment');
            }

            protected function createPaymentIntentAtProvider(array $parameters): object
            {
                TestCase::fail('Unexpected payment intent');
            }
        });
        $this->actingAs($this->owner());
        foreach ([1, 2, 3, 4, 5] as $number) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$number]);
            $this->post(route('credits.buy'), ['package_id' => $pack->id])->assertRedirect(route('credits'));
            $this->postJson(route('credits.checkout'), ['package_id' => $pack->id])->assertForbidden();
            $this->get(route('gifts.create', $pack))->assertRedirect(route('credits'));
            $this->post(route('gifts.store', $pack), ['recipient_email' => 'friend@example.test', 'locale' => 'en'])
                ->assertRedirect(route('credits'));
        }
        $this->assertDatabaseCount('payment_orders', 0);
        $this->assertDatabaseCount('credit_gifts', 0);
        foreach (['43', '40', '14', '09', '30', null] as $region) {
            $geo->region = $region;
            $request = \Illuminate\Http\Request::create('/', server: ['REMOTE_ADDR' => '192.0.2.5']);
            $blocked = ! in_array($region, ['30', null], true);
            $this->assertSame($blocked, app(\App\Services\CheckoutLocation::class)->blocked($request));
            $other = \Illuminate\Http\Request::create('/', server: ['REMOTE_ADDR' => '192.0.2.6']);
            $this->assertSame($blocked, app(\App\Services\CheckoutLocation::class)->blocked($other));
            $flags = app(\App\Services\UserRegions::class)->signup($request, $this->owner());
            $this->assertSame($blocked, $flags['signup_restricted_region']);
            $this->assertSame($blocked, $flags['last_restricted_region']);
        }
    }


    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $compiled = sys_get_temp_dir().'/shrang-core-smoke-views-'.getmypid();
        if (! is_dir($compiled)) {
            mkdir($compiled, 0700, true);
        }
        config(['view.compiled' => $compiled]);
        $this->assertStringStartsWith($compiled.'/', $this->app['blade.compiler']->getCompiledPath(resource_path('views/pages/studio/index.blade.php')));
        config(['logging.default' => 'null', 'mail.default' => 'array',
            'cache.default' => 'array', 'session.driver' => 'array', 'session.domain' => null, 'session.secure' => false,
            'services.stripe.secret' => '', 'services.stripe.key' => '', 'app.debug' => false, 'app.key' => 'base64:'.base64_encode(str_repeat('S', 32))]);
        Http::preventStrayRequests();
        Schema::dropAllTables();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            // SQLite stores enum values as text. This migration only widens MySQL's enum.
            if (basename($path) === '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                continue;
            }
            (require $path)->up();
        }
        $this->useIsolatedMediaDisks();
        Bus::fake([GenerateSongJob::class, GenerateBedMusicJob::class, GenerateCoverImageJob::class, GenerateReelJob::class]);
        DB::table('admin_settings')->updateOrInsert(['key' => 'reel_vinyl_spin_enabled'], ['value' => '1', 'cast' => 'bool', 'label' => 'Vinyl Spin']);
        DB::table('admin_settings')->updateOrInsert(['key' => 'create_v2_enabled'], ['value' => '1', 'cast' => 'bool', 'label' => 'Create v2']);
    }

    private function owner(int $credits = 1000): User
    {
        return User::factory()->create(['is_active' => true, 'credit_balance' => $credits]);
    }

    private function ready(User $user, int $seconds = 60, ?int $recorded = null, bool $bed = false): Clip
    {
        $clip = Clip::create(['user_id' => $user->id, 'title' => 'Synthetic pricing song', 'lyrics_input' => 'Synthetic words', 'language' => 'en', 'script_direction' => 'ltr', 'status' => 'ready', 'visibility' => 'private', 'slug' => (string) Str::uuid()]);
        $job = GenerationJob::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'job_class' => $bed ? GenerateBedMusicJob::class : GenerateSongJob::class, 'status' => 'done', 'request_metadata' => $recorded ? ['requested_duration' => $recorded] : [], 'credits_reserved' => 0]);
        $key = 'synthetic/'.$clip->id.'.mp3';
        Storage::disk('media_private')->put($key, 'synthetic audio fixture');
        MediaAsset::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'generation_job_id' => $job->id, 'type' => $bed ? 'bed_audio' : 'song_audio', 'storage_disk' => 'media_private', 'storage_key' => $key, 'duration_seconds' => $seconds, 'is_primary' => true, 'lifecycle_status' => 'ready']);

        return $clip;
    }

    private function responseJob($response): GenerationJob
    {
        $response->assertSessionHasNoErrors()->assertRedirect();

        return GenerationJob::findOrFail(basename($response->headers->get('Location')));
    }

    public function test_credits_lead_the_package_cards_in_every_interface_language(): void
    {
        $package = CreditPackage::create([
            'name' => 'Mini', 'credits' => 30, 'price_cents' => 149, 'currency' => 'USD', 'is_active' => true,
        ]);
        $member = $this->owner();
        $this->actingAs($member);
        $locales = array_keys(config('interface.locales'));
        self::assertCount(13, $locales);
        foreach ($locales as $locale) {
            if ($locale !== 'en') {
                app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, true);
            }
            $member->update(['preferred_language' => $locale]);
            $direction = in_array($locale, ['ps', 'fa', 'fa-ir', 'ur', 'ar'], true) ? 'rtl' : 'ltr';
            foreach ([\App\Services\InterfaceLinks::route('home', locale: $locale), \App\Services\InterfaceLinks::route('pricing', locale: $locale), route('credits')] as $url) {
                $response = $this->get($url)->assertOk();
                self::assertSame($locale, app()->getLocale());
                $response->assertSee('dir="'.$direction.'"', false)
                    ->assertDontSee('pages.pricing.song_definition')
                    ->assertDontSee('pages.home.pricing_song_note')
                    ->assertSeeInOrder([
                        'class="credits-package__credits"',
                        e(\App\Services\ArabicCount::points(30, 'ui.home.credits_word')),
                        'class="sh-text-muted"',
                        e(\App\Services\ArabicCount::label('ui.pricing_live.package_songs', ['songs' => 3])),
                        'action="'.route('credits.buy').'"',
                        'name="package_id" value="'.$package->id.'"',
                    ], false);
            }
        }
        Http::assertNothingSent();
    }

    public function test_homepage_and_pricing_use_the_localized_checkout_actions(): void
    {
        $package = CreditPackage::create([
            'name' => 'Starter', 'credits' => 50, 'price_cents' => 500, 'currency' => 'USD', 'is_active' => true,
        ]);
        $locales = array_keys(config('interface.locales'));
        foreach ($locales as $locale) {
            if ($locale !== 'en') {
                app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, true);
            }
            $home = \App\Services\InterfaceLinks::route('home', locale: $locale);
            $start = \App\Services\InterfaceLinks::route('pricing.start', $package, locale: $locale);
            $this->get($home)->assertOk()
                ->assertSee('action="'.$start.'"', false)
                ->assertSee(__('pages.pricing.get_started', [], $locale))
                ->assertDontSee('href="'.route('gifts.create', $package).'"', false)
                ->assertDontSee('action="'.route('credits.buy').'"', false);
        }

        $member = $this->owner();
        $this->actingAs($member);
        foreach ($locales as $locale) {
            $home = \App\Services\InterfaceLinks::route('home', locale: $locale);
            $pricing = \App\Services\InterfaceLinks::route('pricing', locale: $locale);
            foreach ([$home, $pricing] as $url) {
                $this->get($url)->assertOk()
                    ->assertSee('action="'.route('credits.buy').'"', false)
                    ->assertSee(__('ui.credits.buy_package', ['name' => $package->displayName()], $locale))
                    ->assertDontSee('href="'.route('gifts.create', $package).'"', false)
                    ->assertSee('href="'.$pricing.'" class="sh-nav__credits-pill"', false)
                    ->assertDontSee('/pricing/start/');
            }
            $this->assertAuthenticatedAs($member);
        }
    }

    public function test_existing_account_can_log_in_and_resume_the_guest_pack(): void
    {
        $package = CreditPackage::create([
            'name' => 'Starter', 'credits' => 50, 'price_cents' => 500, 'currency' => 'USD', 'is_active' => true,
        ]);
        $member = $this->owner();
        $this->post(route('pricing.start', $package))->assertRedirect(route('register'));
        $this->get(route('login'))->assertOk();
        $this->post(route('login.store'), ['email' => $member->email, 'password' => 'password'])
            ->assertRedirect(route('pricing.resume'));
        $this->get(route('pricing.resume'))->assertOk()->assertSee($package->id);
        $this->assertAuthenticatedAs($member);
    }

    public function test_checkout_notes_follow_geolite_country_in_every_interface_language(): void
    {
        $this->app->instance(\App\Services\GeoLiteCountry::class, $this->fakeCheckoutCountry());
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin);
        foreach (array_keys(config('interface.locales')) as $locale) {
            if ($locale !== 'en') {
                $this->patch('/admin/languages/'.$locale, ['enabled' => 1])->assertRedirect();
            }
            $url = ($locale === 'en' ? '' : '/'.$locale).'/pricing';
            $paymentNote = __('checkout.payment_methods', [], $locale);
            $afghanistanNote = __('checkout.afghanistan', [], $locale);
            $this->assertDoesNotMatchRegularExpression('/iran|irán|irã|ایران|إيران|ईरान|イラン|이란/iu', $afghanistanNote);
            if ($locale === 'ps') {
                $this->assertStringStartsWith('دلته د افغانستان د بانکونو کارتونه نه کار کوي.', $afghanistanNote);
            }
            if ($locale === 'fa-ir') {
                $this->assertStringContainsString('رایگان‌تان', __('checkout.restricted', [], $locale));
            }

            $this->withServerVariables(['REMOTE_ADDR' => '202.86.16.1'])->get($url)->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertSee($paymentNote)->assertSee($afghanistanNote);
            $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->get($url)->assertOk()
                ->assertSee($paymentNote)->assertDontSee('checkout-afghanistan-note', false);
        }

        $member = $this->owner();
        $member->update(['preferred_language' => 'ps']);
        $this->actingAs($member)->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->get(route('credits'))
            ->assertOk()->assertSee(__('checkout.payment_methods', [], 'ps'))->assertDontSee('checkout-afghanistan-note', false);
        $this->withServerVariables(['REMOTE_ADDR' => '202.86.16.1'])->get(route('credits'))
            ->assertOk()->assertSee(__('checkout.afghanistan', [], 'ps'));
    }

    public function test_checkout_context_is_local_and_signed_test_payment_grants_once(): void
    {
        $this->app->instance(\App\Services\GeoLiteCountry::class, $this->fakeCheckoutCountry());
        $package = CreditPackage::create(['name' => 'Test checkout', 'price_cents' => 299, 'currency' => 'USD', 'credits' => 50, 'is_active' => true]);
        $buyer = $this->owner(0);
        $this->app->instance(\App\Services\PaymentService::class, new class extends \App\Services\PaymentService
        {
            protected function createCheckoutSessionAtProvider(array $parameters): object
            {
                TestCase::assertArrayNotHasKey('payment_method_types', $parameters);
                TestCase::assertArrayNotHasKey('checkout_context', $parameters['metadata']);

                return (object) ['id' => 'cs_test_checkout_context', 'payment_intent' => null, 'url' => 'https://checkout.example.test/session'];
            }

            protected function createPaymentIntentAtProvider(array $parameters): object
            {
                return (object) ['id' => 'pi_test_direct_context', 'client_secret' => 'synthetic'];
            }
        });

        $this->actingAs($buyer)->withServerVariables(['REMOTE_ADDR' => '202.86.16.1'])
            ->post(route('credits.buy'), ['package_id' => $package->id], ['User-Agent' => 'Mozilla/5.0 (iPhone) Mobile'])
            ->assertRedirect('https://checkout.example.test/session');
        $order = \App\Models\PaymentOrder::where('stripe_payment_intent_id', 'cs_test_checkout_context')->sole();
        $this->assertSame(['checkout_context' => ['country' => 'AF', 'device' => 'mobile']], $order->stripe_response);

        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])
            ->postJson(route('credits.checkout'), ['package_id' => $package->id], ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0)'])
            ->assertOk();
        $direct = \App\Models\PaymentOrder::where('stripe_payment_intent_id', 'pi_test_direct_context')->sole();
        $this->assertSame(['checkout_context' => ['country' => 'US', 'device' => 'desktop']], $direct->stripe_response);

        config(['services.stripe.webhook_secret' => 'synthetic-checkout-webhook']);
        foreach (['evt_test_checkout_context', 'evt_test_checkout_context', 'evt_test_checkout_context_second'] as $eventId) {
            $payload = json_encode([
                'id' => $eventId, 'type' => 'payment_intent.succeeded', 'livemode' => false,
                'data' => ['object' => ['id' => 'pi_test_checkout_context', 'payment_details' => ['order_reference' => 'cs_test_checkout_context']]],
            ], JSON_THROW_ON_ERROR);
            $timestamp = time();
            $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', "$timestamp.$payload", config('services.stripe.webhook_secret'));
            $this->call('POST', '/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $payload)
                ->assertOk();
        }
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame($order->stripe_response, $order->fresh()->stripe_response);
        $this->assertSame(50, (int) $buyer->fresh()->credit_balance);
        $this->assertSame(1, $buyer->creditTransactions()->where('payment_order_id', $order->id)->count());

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->get(route('admin.payments.show', $order))->assertOk()
            ->assertSeeInOrder(['Checkout country', 'AF', 'Checkout device', 'Mobile'])->assertDontSee('VPN?');
        $buyer->forceFill(['signup_country' => 'US'])->save();
        $this->get(route('admin.payments.index'))->assertOk()->assertSee('VPN?');
        $this->get(route('admin.payments.show', $order))->assertOk()->assertSee('VPN?');
        $this->get(route('admin.payments.show', $direct))->assertOk()->assertDontSee('VPN?');
    }

    private function fakeCheckoutCountry(): \App\Services\GeoLiteCountry
    {
        return new class extends \App\Services\GeoLiteCountry
        {
            public ?string $region = '43';

            public function subdivision(\Illuminate\Http\Request $request): ?string
            {
                return $this->region;
            }

            public function lookup(?string $ip): ?string
            {
                return match ($ip) {
                    '202.86.16.1' => 'AF',
                    '8.8.8.8' => 'US',
                    '192.0.2.1' => 'IR',
                    '192.0.2.2' => 'CU',
                    '192.0.2.3' => 'KP',
                    '192.0.2.4' => 'SY',
                    '192.0.2.5' => 'UA',
                    '192.0.2.6' => 'RU',
                    default => null,
                };
            }
        };
    }

    public function test_create_title_and_credit_history_use_customer_facing_labels(): void
    {
        $user = $this->owner();
        foreach ([
            'debit' => 'bed_music_generation',
            'credit' => 'stripe_payment',
            'refund' => 'stripe_refund',
            'manual_adjust' => 'internal_adjustment_code',
        ] as $type => $reason) {
            $user->creditTransactions()->create(['type' => $type, 'amount' => 1, 'reason' => $reason]);
        }

        $this->actingAs($user)->get(route('create'))->assertOk()
            ->assertSee('<title>Create — Shrang</title>', false);

        $this->get(route('credits'))->assertOk()
            ->assertSeeText('Debit')
            ->assertSeeText('Refund')
            ->assertSeeText('Credit adjustment')
            ->assertSeeText('Background music generation')
            ->assertSeeText('Credit purchase')
            ->assertSeeText('Payment refund')
            ->assertDontSeeText('Manual_adjust')
            ->assertDontSeeText('internal adjustment code')
            ->assertDontSeeText('stripe payment')
            ->assertDontSeeText('bed music generation');
    }

    public function test_each_new_action_reserves_approved_price_and_ignores_generic_song_setting(): void
    {
        $u = $this->withPaidOrder($this->owner());
        $this->actingAs($u);
        DB::table('admin_settings')->updateOrInsert(['key' => 'credit_cost_song'], ['value' => '999', 'cast' => 'int', 'label' => 'Legacy song']);
        Cache::flush();
        foreach ([30 => 6, 60 => 8, 180 => 10] as $length => $cost) {
            $job = $this->responseJob($this->post(route('create.song'), ['visibility' => 'private', 'submission_token' => (string) Str::uuid(), 'lyrics' => 'Synthetic winter song', 'language' => 'en', 'song_length' => $length]));
            $this->assertDatabaseHas('credit_reservations', ['generation_job_id' => $job->id, 'amount' => $cost]);
            $this->assertSame($length, $job->request_metadata['requested_duration']);
            $this->assertTrue($job->request_metadata['auto_cover_included']);
            $this->assertFalse(GenerationJob::where('parent_generation_job_id', $job->id)->exists());
        }
        $bed = $this->responseJob($this->post(route('create.bed'), ['submission_token' => (string) Str::uuid(), 'language' => 'en', 'description' => 'Synthetic instrumental']));
        $this->assertSame(6, $bed->credits_reserved);
        $clip = $this->ready($u);
        $cover = $this->responseJob($this->post(route('studio.cover', $clip), ['submission_token' => (string) Str::uuid(), 'style' => 'painting', 'text_on_cover' => 'none', 'quoted_cost' => 3]));
        $this->assertSame(3, $cover->credits_reserved);
        $reel = $this->responseJob($this->post(route('studio.reel', $clip), ['submission_token' => (string) Str::uuid()]));
        $this->assertSame(0, $reel->credits_reserved);
        Http::assertNothingSent();
    }

    public function test_regeneration_uses_recorded_length_then_measured_boundaries_and_same_provider_mode(): void
    {
        $u = $this->withPaidOrder($this->owner());
        $this->actingAs($u);
        foreach ([[20, 180, 180, 10], [40, null, 30, 6], [41, null, 60, 8], [120, null, 60, 8], [121, null, 180, 10]] as [$measured,$recorded,$length,$cost]) {
            $clip = $this->ready($u, $measured, $recorded);
            $this->get(route('studio.show', $clip))->assertOk()->assertSee('data-regeneration-cost="'.$cost.'"', false);
            $job = $this->responseJob($this->post(route('studio.audio.regenerate', $clip), ['submission_token' => (string) Str::uuid()]));
            $this->assertSame($cost, $job->credits_reserved);
            $this->assertSame($length, $job->request_metadata['requested_duration']);
            Bus::assertDispatched(GenerateSongJob::class, function ($worker) use ($job, $length) {
                $r = new \ReflectionObject($worker);
                if ($r->getProperty('generationJobId')->getValue($worker) !== $job->id) {
                    return false;
                }

                return $r->getProperty('params')->getValue($worker)['generation_mode'] === LyriaModeResolver::SONG_LENGTH_MODES[$length];
            });
        }
        $bed = $this->ready($u, 180, null, true);
        $job = $this->responseJob($this->post(route('studio.audio.regenerate', $bed), ['submission_token' => (string) Str::uuid()]));
        $this->assertSame(6, $job->credits_reserved);
        $bad = $this->ready($u, 0);
        $this->post(route('studio.audio.regenerate', $bad), ['submission_token' => (string) Str::uuid()])->assertSessionHasErrors('credits');
    }

    public function test_existing_running_reservation_commits_original_amount_after_setting_change(): void
    {
        $u = $this->owner();
        $clip = $this->ready($u);
        $job = GenerationJob::create(['user_id' => $u->id, 'clip_id' => $clip->id, 'job_class' => GenerateReelJob::class, 'status' => 'running', 'credits_reserved' => 0]);
        $billing = app(GenerationBillingService::class);
        $billing->checkAndReserve($u, 'reel', $job->id, null, 5);
        app(PricingService::class)->save('credit_cost_reel', 0, null, 'system');
        $repeat = $billing->checkAndReserve($u, 'reel', $job->id);
        $this->assertSame(5, $repeat['cost']);
        $this->assertSame(5, app(CreditService::class)->commitReservation($job->id));
        $this->assertDatabaseHas('credit_transactions', ['reference_id' => $job->id, 'amount' => 5]);
        $this->assertSame(995, $u->fresh()->credit_balance);
    }

    public function test_free_reel_cap_is_atomic_idempotent_deletion_safe_and_resets_at_utc_midnight(): void
    {
        $this->travelTo(now('UTC')->startOfDay()->addHour());
        $u = $this->owner(0);
        $this->actingAs($u);
        for ($i = 1; $i <= 10; $i++) {
            $clip = $this->ready($u);
            $input = ['submission_token' => (string) Str::uuid()];
            $response = $this->post(route('studio.reel', $clip), $input);
            $job = $this->responseJob($response);
            $this->assertSame(0, $job->credits_reserved);
            $this->post(route('studio.reel', $clip), $input)->assertRedirect($response->headers->get('Location'));
            $this->assertSame($i, app(ReelDailyLimit::class)->used($u->id));
            // Model the existing clip deletion path: jobs disappear; the quota must not.
            $clip->generationJobs()->delete();
            $clip->delete();
        }
        $clip = $this->ready($u);
        $this->post(route('studio.reel', $clip), ['submission_token' => (string) Str::uuid()])->assertSessionHasErrors(['reel' => "You've made 10 reels today. You can make more tomorrow."]);
        $this->assertSame(10, app(ReelDailyLimit::class)->used($u->id));
        $this->withCookie(config('session.cookie'), session()->getId())->get(route('studio.show', $clip))->assertOk()->assertSee("You've made 10 reels today. You can make more tomorrow.");
        $this->assertSame(0, $u->fresh()->credit_balance);
        $other = $this->owner(0);
        $this->actingAs($other);
        $this->responseJob($this->post(route('studio.reel', $this->ready($other)), ['submission_token' => (string) Str::uuid()]));
        $this->travel(1)->days();
        $this->actingAs($u);
        $this->assertSame(0, app(ReelDailyLimit::class)->used($u->id));
        $this->responseJob($this->post(route('studio.reel', $clip), ['submission_token' => (string) Str::uuid()]));
        $this->travelBack();
    }

    public function test_configured_reel_cap_is_public_and_admins_can_submit_above_it(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()
            ->assertSee('Reels per day (normal users)')
            ->assertSee('name="key" value="reel_daily_limit"', false);
        $this->post(route('admin.settings.update'), ['key' => 'reel_daily_limit', 'value' => 2])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('admin_settings', ['key' => 'reel_daily_limit', 'value' => '2']);
        DB::table('reel_daily_usage')->insert(['user_id' => $admin->id, 'utc_day' => now('UTC')->toDateString(), 'used' => 10]);
        for ($i = 0; $i < 2; $i++) {
            $clip = $this->ready($admin);
            $this->get(route('studio.show', $clip))->assertOk()->assertDontSee('No daily reel limit')->assertDontSee('2 reels per day');
            $this->responseJob($this->post(route('studio.reel', $clip), ['submission_token' => (string) Str::uuid()]));
        }
        $this->assertSame(10, app(ReelDailyLimit::class)->used($admin->id));

        foreach (array_keys(config('interface.locales')) as $locale) {
            if ($locale !== 'en') {
                $this->patch('/admin/languages/'.$locale, ['enabled' => 1])->assertRedirect();
            }
            app()->setLocale($locale);
            $label = \App\Services\ArabicCount::label('ui.pricing_live.daily', ['limit' => 2]);
            $this->assertNotSame('ui.pricing_live.daily', $label);
            $this->get(($locale === 'en' ? '' : '/'.$locale).'/pricing')->assertOk()->assertSee($label);
        }

        app()->setLocale('en');
        // The preceding pricing requests leave a Korean locale in this session.
        $normal = $this->owner(0);
        $normal->forceFill(['preferred_language' => 'en'])->save();
        $this->actingAs($normal);
        for ($i = 0; $i < 2; $i++) {
            $this->responseJob($this->post(route('studio.reel', $this->ready($normal)), ['submission_token' => (string) Str::uuid()]));
        }
        $this->post(route('studio.reel', $this->ready($normal)), ['submission_token' => (string) Str::uuid()])
            ->assertSessionHasErrors(['reel' => "You've made 2 reels today. You can make more tomorrow."]);
        $this->assertSame(2, app(ReelDailyLimit::class)->used($normal->id));
        Bus::assertDispatchedTimes(GenerateReelJob::class, 4);
        Http::assertNothingSent();
    }

    public function test_pricing_admin_edit_is_audited_and_package_math_is_live_on_all_cards(): void
    {
        foreach ([50 => 299, 150 => 799, 400 => 1799, 1000 => 3999] as $credits => $cents) {
            CreditPackage::create(['name' => 'Synthetic package', 'credits' => $credits, 'price_cents' => $cents, 'currency' => 'USD', 'is_active' => true]);
        }
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin);
        $this->get(route('admin.settings.index'))->assertOk()->assertSee('Song — 30 seconds')->assertSee('name="key" value="credit_cost_cover_new"', false)->assertDontSee('name="key" value="credit_cost_song"', false);
        foreach ([5, 15, 40, 100] as $n) {
            $this->get(route('credits'))->assertOk()->assertSee($n.' full 3-minute songs');
            $this->get(route('pricing'))->assertOk()->assertSee($n.' full 3-minute songs');
            $this->get('/')->assertOk()->assertSee($n.' full 3-minute songs');
        }
        $this->post(route('admin.settings.update'), ['key' => 'credit_cost_song_180', 'value' => 9])->assertSessionHasNoErrors()->assertRedirect();
        $audit = DB::table('audit_logs')->where('action', 'pricing.setting.updated')->latest('id')->first();
        $this->assertSame(['credit_cost_song_180' => 10], json_decode($audit->before, true));
        $this->assertSame(['credit_cost_song_180' => 9], json_decode($audit->after, true));
        $this->assertSame($admin->id, $audit->actor_id);
        $this->get(route('pricing'))->assertSee('44 full 3-minute songs')->assertDontSee('1 song = 60 seconds with cover');
        $this->post(route('admin.settings.update'), ['key' => 'credit_cost_song_180', 'value' => 0])->assertRedirect();
        $this->get(route('pricing'))->assertOk()->assertSee('Songs are currently free');
        $this->post(route('admin.settings.update'), ['key' => 'credit_cost_song', 'value' => 17])->assertSessionHasErrors('key');
        $user = $this->owner();
        $this->actingAs($user)->post(route('admin.settings.update'), ['key' => 'credit_cost_bed', 'value' => 6])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_legacy_create_no_generic_price_and_current_quote_endpoint_and_stale_price_validation(): void
    {
        $u = $this->withPaidOrder($this->owner());
        $this->actingAs($u);
        app(AdminSettingsService::class)->set('create_v2_enabled', false);
        DB::table('admin_settings')->updateOrInsert(['key' => 'credit_cost_song'], ['value' => '999', 'cast' => 'int', 'label' => 'Legacy song']);
        Cache::flush();
        $this->get(route('create'))->assertOk()->assertDontSee('data-action-cost="999"', false);
        $job = $this->responseJob($this->post(route('create.song'), ['visibility' => 'private', 'submission_token' => (string) Str::uuid(), 'lyrics' => 'Synthetic words', 'language' => 'en']));
        $this->assertSame(8, $job->credits_reserved);
        $this->getJson(route('create.pricing'))->assertOk()->assertJsonPath('prices.credit_cost_song_60', 8)->assertJsonMissingPath('prices.credit_cost_song');
        app(AdminSettingsService::class)->set('create_v2_enabled', true);
        $before = DB::table('credit_reservations')->count();
        $this->post(route('create.song'), ['visibility' => 'private', 'submission_token' => (string) Str::uuid(), 'lyrics' => 'Synthetic words', 'language' => 'en', 'song_length' => 180, 'quoted_cost' => 6])->assertSessionHasErrors('credits');
        $this->assertSame($before, DB::table('credit_reservations')->count());
    }

    public function test_failed_structured_audit_rolls_back_price_and_malformed_key_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->assertSame(8, app(AdminSettingsService::class)->songCreditCost(60));
        AuditLog::creating(function ($audit) {
            if ($audit->action === 'pricing.setting.updated') {
                throw new \RuntimeException('Synthetic audit persistence failure');
            }
        });
        try {
            try {
                app(PricingService::class)->save('credit_cost_song_60', 11, $admin->id);
                $this->fail('An unaudited price must not persist');
            } catch (\RuntimeException $e) {
                $this->assertSame('Synthetic audit persistence failure', $e->getMessage());
            }
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertSame('8', DB::table('admin_settings')->where('key', 'credit_cost_song_60')->value('value'));
        $this->assertSame(8, app(AdminSettingsService::class)->songCreditCost(60));
        $this->actingAs($admin)->post(route('admin.settings.update'), ['key' => ['credit_cost_song_60'], 'value' => 11])->assertSessionHasErrors('key');
    }

    public function test_signup_bonus_uses_audited_setting_only_for_new_accounts_and_live_copy(): void
    {
        app(\App\Services\LanguageService::class)->setInterfaceEnabled('ps', true);
        foreach (['/' => '10 free credits', '/pricing' => '10 free credits', '/ps' => '10 وړیا کریډیټ', '/ps/pricing' => '10 وړیا کریډیټ'] as $path => $copy) {
            $page = $this->get($path)->assertOk()->assertSee($copy);
            if ($directory = getenv('SHRANG_WIZARD_BROWSER_DIR')) {
                file_put_contents($directory.'/plan'.str_replace('/', '-', $path).'.html', $page->getContent());
            }
        }
        $existing = $this->owner(28);
        app(AdminSettingsService::class)->setPricing('free_tier_bonus', 20, null, 'system');
        $this->assertSame(28, $existing->fresh()->credit_balance);
        $this->get('/')->assertOk()->assertSee('Your first full song is free · No subscription · You choose who can listen')->assertSee('20 Credits');
        $this->get(route('register'))->assertOk()->assertSee('New accounts can get 20 free credits.');
        $this->get(route('pricing'))->assertOk()->assertSee('20 free credits');
        $this->get(route('help.article', ['topic' => 'getting-started', 'article' => 'free-credits']))
            ->assertOk()->assertSee('Eligible new accounts can get 20 free credits');
        Mail::fake();
        Notification::fake();
        $this->mock(TurnstileVerifier::class)->shouldReceive('passes')->once()->andReturn(true);
        $this->post(route('register.store'), ['name' => 'Synthetic signup', 'email' => 'pricing-signup@example.test', 'password' => 'Synthetic-password-2026', 'password_confirmation' => 'Synthetic-password-2026', 'cf-turnstile-response' => 'synthetic', 'language' => 'en'])->assertSessionHasNoErrors()->assertRedirect();
        $new = User::where('email', 'pricing-signup@example.test')->firstOrFail();
        $this->assertSame(0, $new->credit_balance);
        $new->markEmailAsVerified();
        app(\App\Services\SignupBonusService::class)->grant($new);
        $this->assertSame(20, $new->fresh()->credit_balance);
        $this->assertSame(28, $existing->fresh()->credit_balance);
        Mail::assertSent(WelcomeMail::class, fn ($mail) => $mail->credits === 20 && $mail->user->hasVerifiedEmail());
        $receipt = (new WelcomeMail($existing, 28))->render();
        $this->assertStringContainsString('28 free credits', $receipt);
        Http::assertNothingSent();
    }
}
