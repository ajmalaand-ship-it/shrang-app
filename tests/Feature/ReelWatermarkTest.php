<?php

namespace Tests\Feature;

use App\Jobs\GenerateReelJob;
use App\Models\AdminSetting;
use App\Models\Clip;
use App\Models\CreditTransaction;
use App\Models\GenerationJob;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\Reels\ReelEnding;
use App\Services\Reels\ReelTemplates;
use App\Services\Reels\ReelWatermark;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

final class ReelWatermarkTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $views = sys_get_temp_dir().'/reel-watermark-views-'.getmypid();
        if (! is_dir($views)) {
            mkdir($views, 0700, true);
        }
        config(['view.compiled' => $views, 'app.key' => 'base64:'.base64_encode(str_repeat('W', 32))]);
        Http::preventStrayRequests();
        Bus::fake([GenerateReelJob::class]);
        Schema::dropAllTables();
        foreach (glob(database_path('migrations/*.php')) as $migration) {
            if (basename($migration) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $migration)->up();
            }
        }
        $this->useIsolatedMediaDisks();
    }

    public function test_admin_and_paid_order_without_ledger_unlock_clean_reels(): void
    {
        $owner = $this->owner();
        foreach (['admin', 'user'] as $role) {
            $owner->forceFill(['role' => $role])->save();
            if ($role === 'user') {
                PaymentOrder::create(['user_id' => $owner->id, 'status' => 'paid', 'paid_at' => now(),
                    'amount_cents' => 499, 'purchased_credits' => 100]);
            }
            $clip = $this->ready($owner);
            $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()
                ->assertSee('data-paid="1"', false)->assertDontSee('data-upgrade-dialog', false);
            $this->assertTrue($owner->hasPaidAccess());
            $job = $this->submit($owner, $clip, [ReelWatermark::CHOICE => 'clean']);
            $this->assertSame(['mode' => 'clean'], app(ReelWatermark::class)->forJob($job));
        }
    }

    public function test_logo_is_paid_private_replaceable_and_required_for_logo_jobs(): void
    {
        $owner = $this->owner();
        $url = route('studio.logo');
        $key = \App\Services\Reels\ReelLogo::key($owner->id);
        $upload = static fn ($name, $bytes) => ['logo' => \Illuminate\Http\UploadedFile::fake()->createWithContent($name, $bytes)];
        $image = file_get_contents(base_path('tests/Fixtures/Media/synthetic.webp'));
        $this->actingAs($owner)->postJson($url, $upload('logo.webp', $image))->assertForbidden();
        $this->get($url)->assertForbidden();
        $this->purchase($owner);
        $this->postJson($url, $upload('logo.php.png', $image))->assertUnprocessable();
        $this->postJson($url, $upload('invalid.png', 'not a PNG'))->assertUnprocessable();
        $this->postJson($url, $upload('big.webp', $image.str_repeat('x', 5120 * 1024)))->assertUnprocessable();
        $jpeg = (new \Symfony\Component\Process\Process(['/usr/bin/magick', '-size', '300x100', 'xc:blue', 'jpeg:-']))
            ->mustRun()->getOutput();
        $this->postJson($url, $upload('logo.jpg', $jpeg))->assertNoContent();
        $this->postJson($url, $upload('logo.webp', $image))->assertNoContent();
        Storage::disk('public')->assertMissing($key);
        $first = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();
        $this->assertSame(IMAGETYPE_PNG, getimagesizefromstring($first)[2]);
        $clip = $this->ready($owner);
        $job = $this->submit($owner, $clip, [ReelWatermark::CHOICE => 'logo']);
        $this->assertSame(['mode' => 'logo', 'digest' => hash('sha256', $first)], app(ReelWatermark::class)->forJob($job));
        $this->assertSame('logo', app(ReelWatermark::class)->defaults($owner->fresh())[ReelWatermark::CHOICE]);

        $other = $this->owner();
        $this->purchase($other);
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->deleteJson($url)->assertNoContent();
        $this->actingAs($owner)->postJson($url, $upload('brand.png', file_get_contents(public_path('favicons/shrang-mark-flat.png'))))->assertNoContent();
        $this->assertNotSame($first, $this->get($url)->assertOk()->getContent());
        $this->deleteJson($url)->assertNoContent();
        Storage::disk('media_private')->assertMissing($key);
        $this->assertSame('clean', app(ReelWatermark::class)->defaults($owner->fresh())[ReelWatermark::CHOICE]);
        $this->post(route('studio.reel', $this->ready($owner)), [ReelWatermark::CHOICE => 'logo'])
            ->assertSessionHasErrors(ReelWatermark::CHOICE);
    }

    public function test_free_submission_and_queue_tampering_cannot_remove_the_badge(): void
    {
        $owner = $this->owner();
        $this->purchase($owner, 'pending');
        CreditTransaction::create(['user_id' => $owner->id, 'type' => 'credit', 'amount' => 20, 'reason' => 'signup_bonus']);
        $clip = $this->ready($owner);
        $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()
            ->assertSee('Shrang badge')->assertSee('aria-haspopup="dialog"', false)->assertSee('What next?')
            ->assertDontSee('name="reel_watermark_choice"', false);

        $job = $this->submit($owner, $clip, [ReelWatermark::CHOICE => 'clean', 'paid' => true, ReelWatermark::NAME => 'https://test.invalid']);
        $this->assertArrayNotHasKey(ReelWatermark::CHOICE, $job->retry_request['input']);
        $this->assertSame(['mode' => 'brand'], app(ReelWatermark::class)->forJob($job));
        $job->retry_request = ['input' => [ReelWatermark::CHOICE => 'name', ReelWatermark::NAME => 'Fake name']];
        $this->assertSame(['mode' => 'brand'], app(ReelWatermark::class)->forJob($job));
        $this->assertNull($owner->fresh()->reel_watermark_name);
    }

    public function test_another_song_uses_live_cost_available_balance_and_original_language(): void
    {
        AdminSetting::updateOrCreate(['key' => 'credit_cost_song_30'], ['value' => '7', 'cast' => 'int', 'label' => 'Song', 'group' => 'pricing']);
        AdminSetting::updateOrCreate(['key' => 'create_v2_enabled'], ['value' => '1', 'cast' => 'bool', 'group' => 'creation', 'label' => 'Create']);
        $owner = $this->owner();
        $owner->update(['credit_balance' => 21]);
        $clip = $this->ready($owner);
        $clip->update(['language' => 'ar']);
        \App\Models\CreditReservation::create([
            'user_id' => $owner->id, 'generation_job_id' => Str::uuid(), 'status' => 'held',
            'amount' => 8, 'expires_at' => now()->addHour(),
        ]);
        $create = route('create', ['lang' => 'ar', 'fresh' => 1]);
        $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()
            ->assertSeeInOrder(['studio-next-title', 'data-open-reel', 'data-open-cover', 'data-another-song'], false)
            ->assertSee($create)->assertDontSeeText('You have 13 credits — enough for about 1 more song.');
        $this->get($create)->assertOk()->assertSee('data-choice-screen', false)
            ->assertSee('name="language" value="ar" checked', false)->assertDontSeeText('Test words');
        $owner->update(['credit_balance' => 22]);
        $job = GenerationJob::create(['user_id' => $owner->id, 'clip_id' => $clip->id,
            'job_class' => \App\Jobs\GenerateSongJob::class, 'status' => 'done', 'ai_provider' => 'test']);
        $this->get(route('progress.show', $job))->assertOk()
            ->assertSeeInOrder(['data-another-song', 'data-open '], false)
            ->assertSee($create)->assertDontSeeText('You have 14 credits — enough for about 2 more songs.');
        $this->assertDatabaseCount('credit_transactions', 0);
        $this->assertDatabaseHas('credit_reservations', ['amount' => 8, 'status' => 'held']);
        self::assertSame(22, $owner->fresh()->credit_balance);
    }

    public function test_another_song_offers_localized_credits_and_never_appears_on_failed_or_bed_pages(): void
    {
        $owner = $this->owner();
        $pack = \App\Models\CreditPackage::create(['name'=>'Starter', 'credits'=>100, 'price_cents'=>500, 'currency'=>'USD', 'is_active'=>true]);
        $owner->update(['credit_balance' => 2]);
        $clip = $this->ready($owner);
        $url = route('studio.show', $clip);
        CreditTransaction::create(['user_id'=>$owner->id, 'type'=>'manual_adjust', 'amount'=>10, 'reason'=>'support']);
        $this->actingAs($owner)->get($url)->assertOk()->assertDontSeeText(__('offer.free'))
            ->assertSeeText('You need credits for your next song. $5.00 gets you 10 full 3-minute songs. No subscription.');
        CreditTransaction::create(['user_id'=>$owner->id, 'type'=>'credit', 'amount'=>10, 'reason'=>'signup_bonus']);
        $this->get($url)->assertOk()->assertSeeText(__('offer.free'))
            ->assertSeeText('Make another song');
        \App\Models\PaymentOrder::create(['status'=>'paid','paid_at'=>now(),'user_id'=>$owner->id,
            'credit_package_id'=>$pack->id,'amount_cents'=>500,'currency'=>'USD','purchased_credits'=>100,'package_name_snapshot'=>'Starter']);
        $this->get($url)->assertOk()->assertSeeText(__('offer.paid'))->assertDontSeeText(__('offer.free'));
        foreach (['ps', 'ar', 'ur', 'fa', 'fa-ir'] as $locale) {
            app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, true);
            $owner->forceFill(['preferred_language' => $locale])->save();
            $this->get($url)->assertOk()->assertSee('dir="rtl"', false)
                ->assertSee('data-get-credits', false)
                ->assertSeeText(__('offer.get', [], $locale));
        }
        $clip->mediaAssets()->where('type', 'song_audio')->update(['type' => 'bed_audio']);
        $this->get($url)->assertOk()->assertDontSee('data-another-song', false);
        $clip->mediaAssets()->where('type', 'bed_audio')->update(['type' => 'song_audio']);
        $clip->update(['status' => 'failed']);
        $this->get($url)->assertOk()->assertDontSee('data-another-song', false);
    }

    public function test_another_song_is_private_and_includes_admin_and_test_owners(): void
    {
        $owner = $this->owner();
        $clip = $this->ready($owner);
        $clip->forceFill(['visibility' => 'public'])->save();
        $clip->feature()->create(['featured_by' => $owner->id, 'featured_at' => now()]);
        $this->get(route('player.show', $clip->slug))->assertNotFound()->assertDontSee('data-another-song', false);
        $this->actingAs($this->owner())->get(route('studio.show', $clip))->assertForbidden()
            ->assertDontSee('data-another-song', false);
        $clip->update(['language' => 'ps']);
        $owner->forceFill(['credit_balance' => 108, 'preferred_language' => 'ar'])->save();
        app(\App\Services\LanguageService::class)->setInterfaceEnabled('ar', true);
        foreach (['admin', 'user'] as $role) {
            $owner->forceFill(['role' => $role, 'is_test' => $role === 'user'])->save();
            $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()
                ->assertSee('data-another-song', false)->assertSeeText('أنشئ أغنية أخرى')
                ->assertSee('lang=ps')->assertSeeText('108');
            $this->get(route('player.show', $clip->slug))->assertDontSee('data-another-song', false);
        }
    }

    public function test_badge_and_next_steps_follow_the_interface_not_the_song_language(): void
    {
        $owner = $this->owner();
        $clip = $this->ready($owner);
        foreach (config('interface.locales') as $locale => $profile) {
            if ($locale !== 'en') {
                app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, true);
            }
            $owner->forceFill(['preferred_language' => $locale])->save();
            $this->assertStringContainsString($profile['brand'], __('reel_photo.made', [], $locale));
            $page = $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()
                ->assertSee(__('reel_photo.next', [], $locale))->assertSee(__('reel_photo.badge', [], $locale))
                ->assertSee(__('reel_photo.words', [], $locale))->assertSee(__('reel_photo.submit', [], $locale))
                ->assertSee(__('reel_photo.branding', [], $locale))->assertSee(__('reel_photo.skip', [], $locale));
            if ($directory = getenv('SHRANG_BADGE_BROWSER_DIR')) {
                file_put_contents($directory.'/studio-'.$locale.'.html', $page->getContent());
            }
        }
    }

    public function test_studio_badge_offer_and_paid_return_reuse_the_selected_style(): void
    {
        $owner = $this->owner();
        $clip = $this->ready($owner);
        $clip->mediaAssets()->where('type', 'song_audio')->update(['duration_seconds' => 60]);
        $pack = \App\Models\CreditPackage::create(['name' => 'Starter', 'credits' => 100,
            'price_cents' => 499, 'currency' => 'USD', 'is_active' => true, 'sort_order' => 1]);
        $job = $this->submit($owner, $clip, ['template' => 'vinyl_spin', 'opening_line_1' => 'Original line']);
        $job->update(['status' => 'done']);
        $clip->mediaAssets()->create(['user_id' => $owner->id, 'type' => 'reel_video',
            'generation_job_id' => $job->id, 'storage_disk' => 'media_private', 'storage_key' => 'synthetic/video.mp4',
            'mime_type' => 'video/mp4', 'lifecycle_status' => 'ready', 'is_primary' => true,
            'metadata' => ['template' => 'vinyl_spin']]);
        $url = route('studio.show', $clip);
        $free = $this->get($url)->assertOk()->assertSee('data-clean-download', false)
            ->assertSee('data-first="Original line"', false)->assertSee('data-upgrade-dialog', false)
            ->assertSee('data-change-card="studio-audio-regenerate"', false)
            ->assertSee('name="song_length"', false)->assertSee('value="180" data-cost=', false)->assertSee($pack->id);
        $owner->forceFill(['role' => 'admin'])->save();
        $admin = $this->get($url)->assertOk()->assertSee('data-paid="1"', false);
        $owner->forceFill(['role' => 'user'])->save();
        $order = $this->purchase($owner);
        $order->update(['credit_package_id' => $pack->id]);
        $confirmed = $this->get(route('credits', ['success' => 1, 'order' => $order->id]))->assertOk()
            ->assertSee('data-checkout-status="confirmed"', false)->assertSee('#clean-reel');
        $paid = $this->get($url)->assertOk()->assertSee('data-paid="1"', false)
            ->assertSee('value="clean"', false)->assertDontSee('data-upgrade-dialog', false);
        if ($directory = getenv('SHRANG_BADGE_BROWSER_DIR')) {
            foreach (compact('free', 'confirmed', 'paid', 'admin') as $state => $response) {
                file_put_contents($directory.'/'.$state.'.html', $response->getContent());
            }
            file_put_contents($directory.'/studio-path', parse_url($url, PHP_URL_PATH));
        }
        $new = $this->submit($owner, $clip, ['template' => 'photo_card', ReelWatermark::CHOICE => 'clean']);
        $this->assertSame('photo_card', $new->retry_request['input']['template']);
        $this->assertSame(['mode' => 'clean'], app(ReelWatermark::class)->forJob($new));
        Http::assertNothingSent();
    }

    public function test_paid_choices_are_snapshotted_and_saved_for_the_next_reel(): void
    {
        $owner = $this->owner();
        $order = $this->purchase($owner);
        $this->enableTemplate('vinyl_spin');
        $watermark = app(ReelWatermark::class);
        $clip = $this->ready($owner);
        $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()
            ->assertSee('Your name')->assertSee('No name')
            ->assertDontSee('data-buy>', false);
        $clean = $this->submit($owner, $clip);
        $this->assertSame(['mode' => 'clean'], $watermark->forJob($clean));

        $named = $this->submit($owner, $this->ready($owner), [ReelWatermark::CHOICE => 'name', ReelWatermark::NAME => 'احمد جان']);
        $this->assertSame(['mode' => 'name', 'name' => 'احمد جان'], $watermark->forJob($named));
        $this->assertSame('name', $owner->fresh()->reel_watermark_choice);
        $this->assertSame('احمد جان', $owner->fresh()->reel_watermark_name);
        $next = $this->submit($owner->fresh(), $this->ready($owner));
        $this->assertSame(['mode' => 'name', 'name' => 'احمد جان'], $watermark->forJob($next));

        $brand = $this->submit($owner->fresh(), $this->ready($owner), [ReelWatermark::CHOICE => 'brand']);
        $this->assertSame(['mode' => 'brand'], $watermark->forJob($brand));
        $this->assertSame('brand', $owner->fresh()->reel_watermark_choice);
        $this->assertSame('احمد جان', $owner->fresh()->reel_watermark_name);
        $this->assertSame(['mode' => 'name', 'name' => 'احمد جان'], $watermark->forJob($named));

        $order->update(['status' => 'refunded']);
        $this->assertSame(['mode' => 'brand'], $watermark->forJob($named));
        $order->update(['status' => 'paid', 'refund_status' => 'dispute_lost']);
        $this->assertSame(['mode' => 'brand'], $watermark->forJob($clean));
    }

    public function test_name_validation_rejects_links_markup_controls_and_excess_length(): void
    {
        $owner = $this->owner();
        $this->purchase($owner);
        $this->enableTemplate('vinyl_spin');
        $clip = $this->ready($owner);
        foreach (['https://test.invalid', 'example.com', 'mailto:owner', 'www.test', '<b>name</b>', "name\nextra", str_repeat('ښ', 25), ''] as $name) {
            $this->actingAs($owner)->post(route('studio.reel', $clip), [
                'submission_token' => (string) Str::uuid(), ReelWatermark::CHOICE => 'name', ReelWatermark::NAME => $name,
            ])->assertSessionHasErrors(ReelWatermark::NAME);
        }
        Bus::assertNotDispatched(GenerateReelJob::class);
        $allowed = str_repeat('ښ', 24);
        $job = $this->submit($owner, $clip, [ReelWatermark::CHOICE => 'name', ReelWatermark::NAME => $allowed]);
        $this->assertSame($allowed, app(ReelWatermark::class)->forJob($job)['name']);
    }

    public function test_off_templates_are_absent_and_enabled_template_uses_its_preview(): void
    {
        $owner = $this->owner();
        $clip = $this->ready($owner);
        $page = $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk();
        foreach (array_keys(ReelTemplates::LYRICS) as $template) {
            $page->assertDontSee('data-reel-template="'.$template.'"', false);
        }
        AdminSetting::create(['key' => ReelTemplates::setting('bold_words'), 'value' => '1', 'cast' => 'bool', 'label' => 'Bold Words']);
        app(AdminSettingsService::class)->flush(ReelTemplates::setting('bold_words'));
        $page = $this->get(route('studio.show', $clip))->assertOk();
        $this->assertTrue(str_contains($page->getContent(), 'data-reel-template="bold_words"'));
        $this->assertFalse(str_contains($page->getContent(), 'data-reel-template="vinyl_spin"'));
        $page->assertSee($clip->mediaAssets()->where('type', 'cover_image')->sole()->delivery_url);
    }

    public function test_video_card_first_preserves_picture_default_and_uploaded_selection(): void
    {
        $owner = $this->owner();
        $owner->forceFill(['role' => 'admin'])->save();
        $clip = $this->ready($owner);
        $url = route('studio.show', $clip);
        $this->actingAs($owner)->get($url)->assertOk()
            ->assertSeeInOrder(['data-another-song', 'data-pronunciation-note', 'data-video-card', 'value="full_picture" checked', 'value="moving_camera"'], false);

        // The isolated SQLite enum predates video uploads. Supply the ready preview to the view.
        view()->composer('pages.studio.index', static function ($view) {
            $view->with('uploadedVideo', (object) ['id' => 1, 'delivery_url' => '/synthetic/video.mp4']);
        });
        $this->get($url)->assertOk()
            ->assertSeeInOrder(['value="uploaded_video_basic"', 'value="full_picture" checked'], false);
        $this->withSession(['reel_video_selected' => true])->get($url)->assertOk()
            ->assertSee('value="uploaded_video_basic" checked', false)
            ->assertDontSee('value="full_picture" checked', false);
    }

    public function test_picture_styles_are_admin_first_and_use_the_same_gate_for_submissions(): void
    {
        $member = $this->owner();
        $clip = $this->ready($member);
        $this->actingAs($member)->get(route('studio.show', $clip))->assertOk()
            ->assertDontSee('data-reel-template="full_picture"', false)
            ->assertDontSee('data-reel-template="moving_camera"', false);
        foreach (array_keys(ReelTemplates::PICTURE) as $template) {
            $this->post(route('studio.reel', $clip), [
                'template' => $template, 'submission_token' => (string) Str::uuid(),
            ])->assertSessionHasErrors('reel');
        }
        Bus::assertNotDispatched(GenerateReelJob::class);
        $admin = $this->owner();
        $admin->forceFill(['role' => 'admin'])->save();
        $bed = $this->ready($admin);
        $bed->mediaAssets()->where('type', 'song_audio')->update(['type' => 'bed_audio']);
        $this->actingAs($admin)->get(route('studio.show', $bed))->assertOk()
            ->assertDontSee('data-pronunciation-note', false)
            ->assertSeeInOrder(['value="full_picture" checked', 'value="moving_camera"', 'value="light_leaks"'], false);
        $this->submit($admin, $bed);
        $this->post(route('admin.settings.update'), ['key' => ReelTemplates::AUDIENCE, 'value' => '1'])
            ->assertSessionHasNoErrors();
        $clip->update(['lyrics_input' => '']);
        $this->actingAs($member)->get(route('studio.show', $clip))->assertOk()
            ->assertSee('value="full_picture" checked', false);
        $this->submit($member, $clip, ['template' => 'moving_camera']);
        Bus::assertDispatchedTimes(GenerateReelJob::class, 2);
        foreach (Bus::dispatched(GenerateReelJob::class) as $job) {
            self::assertSame('cover-generation', $job->queue);
        }
        foreach (array_keys(config('interface.locales')) as $locale) {
            foreach (array_keys(ReelTemplates::PICTURE) as $key) {
                self::assertTrue(app('translator')->hasForLocale('ui.reel_template_labels.'.$key, $locale));
            }
        }
    }

    public function test_picker_and_submission_share_template_eligibility(): void
    {
        $owner = $this->owner();
        $song = $this->ready($owner);
        $instrumentalSong = $this->ready($owner);
        $instrumentalSong->update(['lyrics_input' => '[Intro]']);
        $bed = $this->ready($owner);
        // Bed Music can retain lyric text from an earlier audio version.
        $bed->mediaAssets()->where('type', 'song_audio')->update(['type' => 'bed_audio']);
        foreach (array_keys(ReelTemplates::LYRICS) as $template) {
            $this->enableTemplate($template);
        }
        $legacy = ['cover_glow', 'minimal_dark', 'poetry_poster'];
        $requiresLyrics = ['lyric_wave', 'cinematic_poster', 'bold_words'];

        foreach ([$song, $instrumentalSong, $bed] as $clip) {
            $this->actingAs($owner);
            $page = $this->get(route('studio.show', $clip))->assertOk();
            foreach (['vinyl_spin', 'now_playing'] as $template) {
                $page->assertSee('value="'.$template.'"', false);
            }
            foreach ($legacy as $template) {
                $page->assertDontSee('value="'.$template.'"', false);
            }
            foreach ($requiresLyrics as $template) {
                if ($clip->is($song)) {
                    $page->assertSee('value="'.$template.'"', false);
                } else {
                    $page->assertDontSee('value="'.$template.'"', false);
                }
            }
            $rejected = $clip->is($song) ? $legacy : [...$legacy, ...$requiresLyrics];
            foreach ($rejected as $template) {
                $this->post(route('studio.reel', $clip), [
                    'template' => $template, 'submission_token' => (string) Str::uuid(),
                ])->assertSessionHasErrors('reel');
            }
        }

        Bus::assertNotDispatched(GenerateReelJob::class);
        $this->submit($owner, $bed, ['template' => 'vinyl_spin']);
        $this->submit($owner, $instrumentalSong, ['template' => 'now_playing']);
        Bus::assertDispatchedTimes(GenerateReelJob::class, 2);
    }

    public function test_photo_reel_accepts_two_localized_opening_lines_and_rejects_overlength_input(): void
    {
        $owner = $this->owner();
        $clip = $this->ready($owner);
        $page = $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()
            ->assertSee('Opening line 1 (optional)')->assertSee('Opening line 2 (optional)');
        foreach (ReelTemplates::PHOTO as $template => $label) {
            $page->assertSee($label)->assertSee('value="'.$template.'"', false);
            $page->assertSee('data-reel-template="'.$template.'"', false);
        }
        $this->post(route('studio.reel', $clip), [
            'template' => 'light_leaks', 'opening_line_1' => str_repeat('字', 61),
        ])->assertSessionHasErrors('opening_line_1');
        Bus::assertNotDispatched(GenerateReelJob::class);
        $line = str_repeat('字', 60);
        $job = $this->submit($owner, $clip, ['template' => 'light_leaks',
            'opening_line_1' => $line, 'opening_line_2' => 'A dedication']);
        $this->assertSame($line, $job->retry_request['input']['opening_line_1']);
        $this->assertSame('A dedication', $job->retry_request['input']['opening_line_2']);
        $this->assertSame('en', $job->retry_request['input']['interface_locale']);
    }

    public function test_legacy_cover_glow_renders_with_and_without_a_cover(): void
    {
        $owner = $this->owner();
        $disk = Storage::disk('media_private');
        $audioPath = $disk->path('synthetic/legacy-glow.wav');
        $disk->makeDirectory('synthetic');
        (new \Symfony\Component\Process\Process([
            '/usr/bin/ffmpeg', '-y', '-v', 'error', '-f', 'lavfi', '-i', 'sine=d=1.4',
            '-af', 'apad=pad_dur=1', $audioPath,
        ]))->mustRun();
        foreach ([true, false] as $cover) {
            $clip = $this->ready($owner);
            $job = $this->submit($owner, $clip, ['opening_line_1' => 'Synthetic dedication']);
            (new GenerateReelJob($clip->id, $job->id, [
                'user_id' => $owner->id, 'audio_path' => $audioPath,
                'cover_path' => $cover ? public_path('images/nc-still.png') : null,
                'template' => 'cover_glow',
            ]))->handle(app(\App\Services\GenerationBillingService::class));
            $this->assertSame('done', $job->fresh()->status);
            $asset = $clip->mediaAssets()->where('type', 'reel_video')->sole();
            $this->assertSame('cover_glow', $asset->metadata['template']);
            $this->assertSame(2, $asset->duration_seconds);
            [$duration, $audible] = ReelEnding::probe(Storage::disk($asset->storage_disk)->path($asset->storage_key));
            $this->assertEqualsWithDelta(1.9, $duration, 0.05);
            $this->assertLessThan(1.0, $duration - $audible);
        }
    }

    public function test_showcase_replacement_is_free_and_old_file_is_kept_for_the_owner(): void
    {
        $this->freezeTime();
        Bus::fake([GenerateReelJob::class, \App\Jobs\PurgeReplacedShowcaseReel::class]);
        $owner = $this->owner();
        $owner->update(['role' => 'admin']);
        $clip = $this->ready($owner);
        $clip->update(['visibility' => 'public']);
        $clip->feature()->create(['featured_by' => $owner->id, 'featured_at' => now()]);
        $disk = Storage::disk('media_private');
        $audio = $clip->mediaAssets()->where('type', 'song_audio')->firstOrFail();
        $cover = $clip->mediaAssets()->where('type', 'cover_image')->firstOrFail();
        $cover->delete();
        (new \Symfony\Component\Process\Process([
            '/usr/bin/ffmpeg', '-y', '-v', 'error', '-f', 'lavfi', '-i', 'sine=d=1.4', $disk->path($audio->storage_key),
        ]))->mustRun();
        $original = GenerationJob::create(['user_id' => $owner->id, 'clip_id' => $clip->id,
            'job_class' => GenerateReelJob::class, 'status' => 'done', 'ai_provider' => 'ffmpeg']);
        $old = $clip->mediaAssets()->create(['user_id' => $owner->id, 'type' => 'reel_video', 'storage_disk' => 'media_private',
            'storage_key' => 'reels/old-showcase.mp4', 'generation_job_id' => $original->id,
            'lifecycle_status' => 'ready', 'is_primary' => true, 'metadata' => ['template' => 'cover_glow']]);
        $disk->put($old->storage_key, 'old reel bytes');

        $this->artisan('reels:remake-showcase', ['asset' => $old->id])->expectsOutput('Replaced: '.$clip->slug)->assertSuccessful();
        $this->assertSame(100, $owner->fresh()->credit_balance);
        $this->assertDatabaseCount('credit_transactions', 0);
        $this->assertSame('ready', $old->fresh()->lifecycle_status);
        $disk->assertExists($old->storage_key);
        $replacement = $clip->mediaAssets()->where('type', 'reel_video')->where('is_primary', true)->sole();
        $this->assertNotSame($old->storage_key, $replacement->storage_key);
        $disk->assertExists($replacement->storage_key);

        Bus::assertNotDispatched(\App\Jobs\PurgeReplacedShowcaseReel::class);
        $this->travel(8)->days();
        $this->assertSame(2, $clip->mediaAssets()->finishedReels()->count());
        $this->assertFalse(app(\App\Services\MediaStorageService::class)->isSuperseded($old));
        $disk->assertExists($old->storage_key);
    }

    public function test_existing_legacy_reels_still_stream_and_download(): void
    {
        $owner = $this->owner();
        foreach (['cover_glow', 'minimal_dark', 'poetry_poster'] as $template) {
            $clip = $this->ready($owner);
            $clip->update(['allow_download' => true]);
            $key = 'reels/'.$template.'.mp4';
            Storage::disk('media_private')->put($key, 'synthetic existing reel');
            $clip->mediaAssets()->create([
                'user_id' => $owner->id, 'type' => 'reel_video', 'storage_disk' => 'media_private',
                'storage_key' => $key, 'mime_type' => 'video/mp4', 'lifecycle_status' => 'ready',
                'is_primary' => true, 'metadata' => ['template' => $template],
            ]);
            $cover = $clip->mediaAssets()->where('type', 'cover_image')->sole();
            $cover->forceFill(['updated_at' => now()->addMinute()])->save();

            $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()
                ->assertSee(route('media.delivery', ['path' => $key]))
                ->assertSeeInOrder([
                    'id="studio-reel-creation"',
                    '<div class="sh-card__body">',
                    '<p>Make a new reel to use this cover.</p>',
                ], false);
            $this->get(route('media.delivery', ['path' => $key]), ['Range' => 'bytes=0-4'])
                ->assertStatus(206)->assertHeader('Content-Type', 'video/mp4');
            $file = $this->get(route('media.delivery', ['path' => $key, 'download' => 1]))
                ->assertOk()->assertDownload('Synthetic reel.mp4');
            self::assertSame(basename($key), $file->getFile()->getFilename());
            self::assertSame('synthetic existing reel', file_get_contents($file->getFile()->getPathname()));
        }
    }

    private function enableTemplate(string $template): void
    {
        $key = ReelTemplates::setting($template);
        AdminSetting::updateOrCreate(['key' => $key], [
            'value' => '1', 'cast' => 'bool', 'label' => ReelTemplates::LYRICS[$template],
        ]);
        app(AdminSettingsService::class)->flush($key);
    }

    public function test_youtube_is_separate_and_retries_only_missing_wide_pictures(): void
    {
        $owner = $this->owner();
        $clip = $this->ready($owner);
        $style = 'youtube_video';
        $this->actingAs($owner)->get(route('studio.show',$clip))->assertDontSee($style);
        $this->get(route('studio.sample',[$clip,$style]))->assertNotFound();
        $this->post(route('studio.reel',$clip),['template'=>$style,'scene_quote'=>12])->assertSessionHasErrors('reel');
        $owner->forceFill(['role'=>'admin'])->save();
        $this->actingAs($owner)->get(route('studio.sample',[$clip,$style]))->assertOk();
        $this->get(route('studio.show',$clip))->assertSee(__('scenes.wide_description'));
        $disk = Storage::disk('media_private');
        $key = $clip->mediaAssets()->whereType('cover_image')->value('storage_key');
        $disk->put($key,file_get_contents(public_path('images/nc-still.png')));
        $job = $this->submit($owner,$clip,['template'=>$style,'scene_quote'=>18]);
        $worker = Bus::dispatched(GenerateReelJob::class)->last();
        self::assertSame('wide-reels',$worker->queue);
        self::assertSame('wide',$worker->connection);
        self::assertGreaterThan($worker->timeout,config('queue.connections.wide.retry_after'));
        $input = $job->retry_request['input'];
        $dir = \App\Services\Reels\ReelScenes::directory($clip).'/'.$job->id;
        $image = (new \Symfony\Component\Process\Process(['/usr/bin/magick','-size','640x360','xc:blue','png:-']))->mustRun()->getOutput();
        $files = [];
        foreach ([0,1,3,4] as $i) {
            $disk->put("$dir/$i",$image);
            $files[$i] = strlen($image);
        }
        $job->update(['request_metadata'=>[...$job->request_metadata,'scene_cover'=>$input['scene_cover'],
            'scene_audio'=>$input['scene_audio'],'scene_files'=>$files,'scene_descriptions'=>encrypt(['one','two','three','four','five']),
            'scene_focus'=>[50,50]]]);
        app(\App\Services\GenerationTerminalService::class)->fail($job->id,'render_failed');
        $this->post(route('progress.retry',$job))->assertSessionHasNoErrors();
        $next = GenerationJob::whereStatus('pending')->whereJobClass(GenerateReelJob::class)->sole();
        $next = \App\Services\AccountWriteGuard::startGeneration($next->id);
        $reply = fn($part)=>['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[$part]]]]];
        config(['ai.gemini.api_key'=>'fake']);
        Http::fake(['*'=>Http::sequence()->push($reply(['inlineData'=>['data'=>base64_encode($image)]]))
            ->push($reply(['text'=>'{"result":"good"}']))]);
        $result = \App\Services\Reels\ReelScenes::prepare($next,$clip,$style,$disk->path($key),$next->retry_request['input'],[],dirname($disk->path($key)),300);
        Http::assertSentCount(2);
        self::assertSame([0.0,60.0,120.0,180.0,240.0],$result['starts']);
        self::assertCount(5,$next->refresh()->request_metadata['scene_files']);
        app(\App\Services\GenerationTerminalService::class)->fail($next->id,'render_failed');
        $this->post(route('progress.retry',$next))->assertSessionHasNoErrors();
        self::assertSame(0,(int)GenerationJob::whereStatus('pending')->whereJobClass(GenerateReelJob::class)->sole()->credits_reserved);
        self::assertSame(100,(int)$owner->fresh()->credit_balance);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('wideCases')]
    public function test_youtube_picture_fallback_and_whole_song(bool $allBad): void
    {
        $owner = $this->owner();
        $owner->forceFill(['role'=>'admin'])->save();
        $clip = $this->ready($owner);
        $clip->update(['lyrics_input'=>"Lake\nForest\nRiver\nSun\nClouds",'ai_metadata'=>['open_order_known'=>false]]);
        $disk = Storage::disk('media_private');
        $asset = $clip->mediaAssets()->whereType('song_audio')->sole();
        $asset->update(['duration_seconds'=>30]);
        $disk->put($clip->mediaAssets()->whereType('cover_image')->value('storage_key'),file_get_contents(public_path('images/nc-still.png')));
        (new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg','-v','error','-y','-f','lavfi','-i','anoisesrc=d=30:a=0.01',$disk->path($asset->storage_key)]))->mustRun();
        $reply = fn($part)=>['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[$part]]]]];
        $sequence = Http::sequence()->push($reply(['text'=>'{"x":42,"y":31,"scenes":["one","two","three","four","five"]}']));
        foreach (['red','blue','green','purple','yellow'] as $i=>$color) {
            $image = (new \Symfony\Component\Process\Process(['/usr/bin/magick','-size','640x360','xc:'.$color,'png:-']))->mustRun()->getOutput();
            foreach ($allBad ? ['extra','hands'] : ($i===2 ? ['extra','good'] : ['good']) as $result) {
                $sequence->push($reply(['inlineData'=>['data'=>base64_encode($image)]]))->push($reply(['text'=>json_encode(compact('result'))]));
            }
        }
        config(['ai.gemini.api_key'=>'synthetic','ai.gemini.base_url'=>'https://gemini.test']);
        Http::fake(fn($request)=>($request['contents'][0]['parts'][1]['inlineData']['mimeType'] ?? '')==='audio/wav'
            ? Http::response([],503) : $sequence($request));
        $job=$this->submit($owner,$clip,['template'=>'youtube_video','scene_quote'=>18]);
        self::assertSame(100,(int)$owner->fresh()->credit_balance);
        $this->get(route('progress.show',$job))->assertOk()->assertSee('0:30');
        Bus::dispatched(GenerateReelJob::class)->last()->handle(app(\App\Services\GenerationBillingService::class));
        self::assertSame('done',$job->refresh()->status,$job->request_metadata['scene_failure'] ?? '');
        self::assertTrue($sequence->isEmpty());
        self::assertCount(5,$job->request_metadata['scene_files']);
        self::assertCount($allBad ? 5 : 0,$job->request_metadata['scene_picture_errors'] ?? []);
        Http::assertSent(fn($r)=>($r['generationConfig']['imageConfig']['aspectRatio']??'')==='16:9'
            && isset($r['contents'][0]['parts'][0]['inlineData']) && str_contains($r['contents'][0]['parts'][1]['text'],'exact cover scene'));
        Http::assertSent(fn($r)=>str_contains($r['contents'][0]['parts'][1]['text']??'','No people'));
        $video = $clip->mediaAssets()->finishedReels()->sole();
        self::assertSame('youtube_video',$video->metadata['template']);
        self::assertGreaterThanOrEqual(30,$video->duration_seconds);
        $tracks = new \Symfony\Component\Process\Process(['/usr/bin/ffprobe','-v','error','-show_entries',
            'stream=duration','-of','csv=p=0',Storage::disk($video->storage_disk)->path($video->storage_key)]);
        $durations = explode("\n",trim($tracks->mustRun()->getOutput()));
        self::assertCount(2,$durations);
        foreach ($durations as $duration) {
            self::assertGreaterThanOrEqual(30,(float)$duration);
        }
        self::assertSame(82,(int)$owner->fresh()->credit_balance);
        self::assertStringEndsWith('#watch-'.$video->id,app(\App\Services\GenerationProgressService::class)->payload($job)['result_url']);
        $this->get(route('studio.show',$clip))->assertSee('data-wide-watch',false);
    }

    public static function wideCases(): iterable
    {
        yield 'one bad' => [false];
        yield 'all bad' => [true];
    }

    public function test_scene_access_price_and_double_tap(): void
    {
        $member = $this->owner();
        $clip = $this->ready($member);
        $clip->update(['lyrics_input' => "1\n2\n3\n4\n5"]);
        $this->actingAs($member)->get(route('studio.show', $clip))->assertDontSee('living_cover')->assertDontSee('story_reel')->assertDontSee('music_video');
        foreach (['living_cover', 'story_reel', 'music_video'] as $template) {
            $this->post(route('studio.reel', $clip), ['template' => $template, 'scene_quote' => 0])->assertSessionHasErrors('reel');
        }
        $admin = $this->owner();
        $admin->forceFill(['role' => 'admin'])->save();
        foreach (['story_reel_price' => 9, 'story_reel_everyone' => 1] as $key => $value) {
            $this->actingAs($admin)->post(route('admin.settings.update'), compact('key', 'value'))->assertSessionHasNoErrors();
        }
        $this->actingAs($member)->get(route('studio.show', $clip))->assertSee('data-cost="9"', false)->assertDontSee('living_cover');
        $this->post(route('studio.reel', $clip), ['template' => 'story_reel', 'scene_quote' => 0])->assertSessionHasErrors('reel');
        $job = $this->submit($member, $clip, ['template' => 'story_reel', 'scene_quote' => 9]);
        $this->submit($member, $clip, ['template' => 'story_reel', 'scene_quote' => 9]);
        Bus::assertDispatchedTimes(GenerateReelJob::class, 1);
        self::assertSame(9, (int) $job->credits_reserved);
        self::assertSame(100, (int) $member->fresh()->credit_balance);
        app(\App\Services\GenerationTerminalService::class)->fail($job->id, 'queue_dispatch_failed');
        self::assertSame(100, app(\App\Services\CreditService::class)->spendableBalance($member->fresh()));
    }

    public function test_scene_private_storage_and_free_reuse_after_charge(): void
    {
        $admin = $this->owner();
        $admin->forceFill(['role' => 'admin'])->save();
        $clip = $this->ready($admin);
        $job = $this->submit($admin, $clip, ['template' => 'living_cover', 'scene_quote' => 15]);
        $disk = Storage::disk('media_private');
        $disk->put('synthetic.mp4', 'silent');
        \App\Services\Reels\ReelScenes::publish($job, $clip, $job->retry_request['input'], [$disk->path('synthetic.mp4')]);
        $key = 'reel-scenes/'.$clip->id.'/'.$job->id.'/0';
        $disk->assertExists($key);
        Storage::disk(config('media.public_disk'))->assertMissing($key);
        $clip->mediaAssets()->create(['user_id' => $admin->id, 'generation_job_id' => $job->id,
            'type' => 'reel_video', 'storage_disk' => 'media_private', 'storage_key' => 'synthetic.mp4',
            'file_size_bytes' => 6, 'is_temp' => false, 'lifecycle_status' => 'ready']);
        $billing = app(\App\Services\GenerationBillingService::class);
        $billing->completeAfterDurableOutput($job->id, 'reel_video');
        $billing->completeAfterDurableOutput($job->id, 'reel_video');
        self::assertSame(85, (int) $admin->fresh()->credit_balance);
        $clip->update(['lyrics_input' => "1\n2\n3\n4"]);
        $this->get(route('studio.show', $clip))->assertSee(__('scenes.only_pictures'));
        $this->post(route('studio.reel', $clip), ['template' => 'music_video', 'scene_quote' => 20])->assertSessionHasErrors('reel');
        $reuse = $this->submit($admin, $clip, ['template' => 'living_cover', 'scene_quote' => 0, 'opening_line_1' => 'Changed']);
        self::assertSame(0, (int) $reuse->credits_reserved);
        self::assertNotEmpty($reuse->retry_request['input']['scene_saved']);
        app(\App\Services\MediaStorageService::class)->deleteClipAssets($clip);
        $disk->assertMissing($key);
        Http::assertNothingSent();
    }
    public function test_all_enabled_reels_for_short_and_unconfirmed_songs(): void
    {
        $owner = $this->owner();
        $owner->forceFill(['role'=>'admin'])->save();
        $clip = $this->ready($owner);
        $audio = $clip->mediaAssets()->where('type','song_audio')->sole();
        foreach (array_keys(ReelTemplates::LYRICS) as $template) $this->enableTemplate($template);
        $all = ReelTemplates::PICTURE + ReelTemplates::LYRICS + ReelTemplates::PHOTO + \App\Services\Reels\ReelScenes::PRICES;
        foreach (\App\Services\LanguageService::GENERATION as $lang) {
            $clip->language = $lang;
            foreach ([true,false] as $known) {
                $clip->ai_metadata = ['open_order_known'=>$known];
                self::assertEqualsCanonicalizing(array_keys($all),array_keys(ReelTemplates::available($clip,$audio,app(AdminSettingsService::class),$owner)));
            }
            foreach ([30,60,180,240,300] as $duration) {
                foreach ([1,2,3] as $n) {
                    $cues = array_fill(0,$n,['words'=>[['text'=>'Moon']]]);
                    $parts = \App\Services\Reels\ReelScenes::split($cues,$duration);
                    self::assertEquals([0,$duration/4,$duration/2,$duration*3/4],array_column($parts,'start'));
                    self::assertSame(array_fill(0,4,['Moon']),array_column($parts,'lines'));
                }
            }
        }
        Http::assertNothingSent();
    }

    public function test_failed_listening_stops_before_scenes_and_releases_credits(): void
    {
        $owner = $this->owner();
        $owner->forceFill(['role'=>'admin'])->save();
        $clip = $this->ready($owner);
        $clip->update(['ai_metadata'=>['open_order_known'=>false]]);
        $audio = $clip->mediaAssets()->where('type','song_audio')->sole();
        $cover = $clip->mediaAssets()->where('type','cover_image')->sole();
        $disk = Storage::disk('media_private');
        $disk->put($cover->storage_key, file_get_contents(public_path('images/nc-still.png')));
        (new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg','-v','error','-y','-f','lavfi','-i','sine=d=5',$disk->path($audio->storage_key)]))->mustRun();
        config(['ai.gemini.api_key'=>'synthetic','ai.gemini.base_url'=>'https://gemini.test']);
        Http::fake(['gemini.test/*'=>Http::response([],503)]);
        $job = $this->submit($owner,$clip,['template'=>'story_reel','scene_quote'=>10]);
        Bus::dispatched(GenerateReelJob::class)->last()->handle(app(\App\Services\GenerationBillingService::class));
        self::assertSame('failed',$job->refresh()->status);
        self::assertSame('alignment_failed',$job->error_message);
        $state = app(\App\Services\GenerationProgressService::class)->payload($job);
        self::assertSame(__('ui.errors.error_alignment_failed'),$state['failure_presentation']['message']);
        self::assertSame(100,app(\App\Services\CreditService::class)->spendableBalance($owner->fresh()));
        self::assertSame(0,$clip->mediaAssets()->finishedReels()->count());
        $this->get(route('studio.show',$clip))->assertOk()->assertSeeText(__('ui.errors.error_alignment_failed'));
        Http::assertSentCount(1);
    }


    public function test_scene_timing_follows_sung_order(): void
    {
        $cues = array_map(fn ($i) => ['start' => $i * 3, 'words' => [['text' => (string) $i]]], range(1, 9));
        $parts = \App\Services\Reels\ReelScenes::split($cues);
        self::assertEquals([0, 9, 15, 21], array_column($parts, 'start'));
        self::assertEquals(range(1, 9), array_merge(...array_column($parts, 'lines')));
    }

    public static function pictures(): iterable
    {
        yield 'all good'=>[['good','good','good'],[]];
        yield 'replacement'=>[['good','extra','good','good'],[]];
        yield 'bad twice'=>[['good','legs','hands','good'],[1]];
        yield 'all bad'=>[array_fill(0,6,'extra'),[0,1,2]];
        yield 'missing data'=>[['missing','missing','good','good'],[0]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pictures')]
    public function test_story_picture_fallback(array $results,array $fallback): void
    {
        $owner = $this->owner();
        $owner->forceFill(['role'=>'admin'])->save();
        $clip = $this->ready($owner);
        $clip->update(['lyrics_input'=>"Lake\nForest\nRiver\nSun"]);
        $clip->mediaAssets()->where('type','song_audio')->update(['duration_seconds'=>266]);
        $disk = Storage::disk('media_private');
        $key = $clip->mediaAssets()->where('type','cover_image')->value('storage_key');
        $disk->put($key,file_get_contents(public_path('images/nc-still.png')));
        $cover = $disk->path($key);
        $job = $this->submit($owner,$clip,['template'=>'story_reel','scene_quote'=>10]);
        $this->get(route('progress.show',$job))->assertOk()->assertSee('4:26')->assertDontSee('4.43333');
        $job = \App\Services\AccountWriteGuard::startGeneration($job->id);
        $image = (new \Symfony\Component\Process\Process(['/usr/bin/magick','-size','360x640','xc:blue','png:-']))->mustRun()->getOutput();
        $reply = fn($part)=>['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[$part]]]]];
        $sequence = Http::sequence()->push($reply(['text'=>'{"x":42,"y":31,"scenes":["one","two","three"]}']));
        foreach ($results as $result) {
            if ($result==='missing') {
                $sequence->push([],503);
                continue;
            }
            $sequence->push($reply(['inlineData'=>['data'=>base64_encode($image)]]));
            $sequence->push($reply(['text'=>json_encode(compact('result'))]));
        }
        config(['ai.gemini.api_key'=>'fake']);
        Http::fake(['*'=>$sequence]);
        $input = $job->retry_request['input'];
        $cues = array_map(fn($n)=>['start'=>$n,'end'=>$n+1,'words'=>[['text'=>'lake']]],range(0,3));
        $visuals = \App\Services\Reels\ReelScenes::prepare($job,$clip,'story_reel',$cover,$input,$cues,dirname($cover));
        self::assertCount(3,$visuals['files']);
        foreach ($visuals['files'] as $i=>$path) {
            self::assertSame(in_array($i,$fallback),$path===$cover);
            if ($path!==$cover) self::assertSame($image,file_get_contents($path));
        }
        self::assertTrue($sequence->isEmpty());
        if (count($results)>3) Http::assertSent(fn($r)=>str_contains($r['contents'][0]['parts'][1]['text']??'','No people'));
        if ($fallback) {
            $reason = $job->refresh()->request_metadata['scene_failure'];
            self::assertNotEmpty($reason);
            $this->get(route('admin.jobs.index'))->assertOk()->assertSee($reason)->assertDontSee('unexpected_error');
        }
        self::assertCount(3,$job->refresh()->request_metadata['scene_files']);
        self::assertSame(100,(int)$owner->fresh()->credit_balance);
        \App\Services\Reels\ReelScenes::publish($job,$clip,$input,$visuals['files']);
        $disk->put('ready.mp4','simulated');
        $clip->mediaAssets()->create(['user_id'=>$owner->id,'generation_job_id'=>$job->id,
            'type'=>'reel_video','storage_disk'=>'media_private','storage_key'=>'ready.mp4',
            'file_size_bytes'=>9,'is_temp'=>false,'lifecycle_status'=>'ready']);
        $billing = app(\App\Services\GenerationBillingService::class);
        foreach ([1,2] as $_) $billing->completeAfterDurableOutput($job->id,'reel_video');
        self::assertSame(90,(int)$owner->fresh()->credit_balance);
    }

    public static function retryParts(): iterable
    {
        yield 'one picture missing'=>[[0,2,3],10];
        yield 'pictures missing'=>[[3],10];
        yield 'all pictures refused'=>[[3],10,true];
        yield 'only clip missing'=>[[0,1,2],15];
        yield 'everything saved'=>[[0,1,2,3],0];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('retryParts')]
    public function test_music_video_retry_parts(array $saved,int $cost,bool $reject=false): void
    {
        $owner = $this->owner();
        $owner->forceFill(['role'=>'admin'])->save();
        $clip = $this->ready($owner);
        $clip->update(['lyrics_input'=>"Lake\nForest\nRiver\nSun"]);
        $disk = Storage::disk('media_private');
        $key = $clip->mediaAssets()->where('type','cover_image')->value('storage_key');
        $disk->put($key,file_get_contents(public_path('images/nc-still.png')));
        $cover = $disk->path($key);
        $first = $this->submit($owner,$clip,['template'=>'music_video','scene_quote'=>20]);
        $input = $first->retry_request['input'];
        $folder = \App\Services\Reels\ReelScenes::directory($clip).'/'.$first->id;
        $files = [];
        foreach ($saved as $slot) {
            $disk->put("$folder/$slot","fixture$slot");
            $files[$slot] = 8;
        }
        $first->update(['request_metadata'=>[...$first->request_metadata,'scene_cover'=>$input['scene_cover'],
            'scene_audio'=>$input['scene_audio'],'scene_files'=>$files,'scene_descriptions'=>encrypt(['one','two','three']),
            'scene_focus'=>[45,55],'loop_focus'=>[45,55]]]);
        app(\App\Services\GenerationTerminalService::class)->fail($first->id,'render_failed');
        self::assertSame(100,app(\App\Services\CreditService::class)->spendableBalance($owner->fresh()));
        $response = $this->post(route('progress.retry',$first))->assertSessionHasNoErrors()->assertRedirect();
        $job = GenerationJob::findOrFail(basename($response->headers->get('Location')));
        self::assertSame($cost,(int)$job->credits_reserved);
        self::assertSame($first->id,$job->retry_request['input']['scene_resume']);
        if ($cost===15) return;
        $job = \App\Services\AccountWriteGuard::startGeneration($job->id);
        $image = (new \Symfony\Component\Process\Process(['/usr/bin/magick','-size','360x640','xc:blue','png:-']))->mustRun()->getOutput();
        $reply = fn($part)=>['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[$part]]]]];
        $sequence = Http::sequence();
        foreach (array_diff([0,1,2],$saved) as $missing) {
            if ($reject) {
                $sequence->push([],503)->push([],503);
                continue;
            }
            $sequence->push($reply(['inlineData'=>['data'=>base64_encode($image)]]));
            $sequence->push($reply(['text'=>'{"result":"good"}']));
        }
        config(['ai.gemini.api_key'=>'fake']);
        Http::fake(['*'=>$sequence]);
        $cues = array_map(fn($n)=>['start'=>$n,'end'=>$n+1,'words'=>[['text'=>'lake']]],range(0,3));
        $input = $job->retry_request['input'];
        $visuals = \App\Services\Reels\ReelScenes::prepare($job,$clip,'music_video',$cover,$input,$cues,dirname($cover));
        self::assertCount(4,$visuals['files']);
        foreach ($visuals['files'] as $i=>$path) {
            self::assertSame(in_array($i,$saved)?"fixture$i":($reject ? file_get_contents($cover) : $image),file_get_contents($path));
        }
        Http::assertSentCount(2*(4-count($saved)));
        self::assertSame(100,(int)$owner->fresh()->credit_balance);
        self::assertCount(4,$job->refresh()->request_metadata['scene_files']);
        self::assertArrayNotHasKey('scene_error',$job->request_metadata);
    }

    public function test_scene_worker_renders_once_reuses_and_releases_on_unclear_response(): void
    {
        $owner = $this->owner();
        $owner->forceFill(['role' => 'admin'])->save();
        $clip = $this->ready($owner);
        $audio = $clip->mediaAssets()->where('type', 'song_audio')->sole();
        $cover = $clip->mediaAssets()->where('type', 'cover_image')->sole();
        $disk = Storage::disk('media_private');
        $disk->put($cover->storage_key, file_get_contents(public_path('images/nc-still.png')));
        (new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg', '-v', 'error', '-y', '-f', 'lavfi', '-i', 'sine=d=5', $disk->path($audio->storage_key)]))->mustRun();
        $lyrics = "1\n2\n3\n4";
        $lines = \App\Services\Reels\LyricTiming::lines($lyrics);
        $clip->update(['lyrics_input' => $lyrics, 'ai_metadata' => ['reel_lyric_timing_v1' => [
            'signature' => hash('sha256', json_encode([$audio->id, 'en', $lines, 5])),
            'gemini' => array_map(fn ($n) => ['line_id' => $n, 'start' => $n-0.7, 'end' => $n], range(1, 4)),
        ]]]);
        $image = (new \Symfony\Component\Process\Process(['/usr/bin/magick', '-size', '360x640', 'xc:blue', 'png:-']))->mustRun()->getOutput();
        $reply = fn ($part) => ['candidates' => [['content' => ['parts' => [$part]]]]];
        config(['ai.gemini.api_key' => 'fake']);
        $sequence = Http::sequence()->push($reply(['text' => '{"x":42,"y":31,"scenes":["one","two","three"]}']));
        foreach (range(1, 3) as $i) {
            $sequence->push($reply(['inlineData' => ['data' => base64_encode($image)]]));
            $sequence->push(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => '{"result":"good"}']]]]]]);
        }
        Http::fake(['*' => $sequence->push([], 503)]);
        foreach ([10, 0, 10] as $index => $cost) {
            $job = $this->submit($owner, $clip, ['template' => 'story_reel', 'scene_quote' => $cost, 'new_scenes' => $index === 2]);
            $worker = Bus::dispatched(GenerateReelJob::class)->last();
            self::assertSame(1, $worker->tries);
            $worker->handle(app(\App\Services\GenerationBillingService::class));
            $job->refresh();
            self::assertSame($index === 2 ? 'failed' : 'done', $job->status, $job->request_metadata['scene_failure'] ?? '');
            if ($index < 2) {
                $this->assertSame([42, 31], $index === 0 ? $job->request_metadata['scene_focus']
                    : GenerationJob::findOrFail(basename($job->retry_request['input']['scene_saved']))->request_metadata['scene_focus']);
            }
            self::assertSame(90, app(\App\Services\CreditService::class)->spendableBalance($owner->fresh()));
            if ($index < 2) {
                $worker->handle(app(\App\Services\GenerationBillingService::class));
            }
            $saved = $clip->mediaAssets()->finishedReels()->get();
            $this->assertCount(min($index+1, 2), $saved);
            foreach ($saved as $file) {
                Storage::disk($file->storage_disk)->assertExists($file->storage_key);
            }
            Http::assertSentCount($index === 2 ? 8 : 7);
            Http::assertSent(fn ($request)=>str_contains($request['contents'][0]['parts'][1]['text'] ?? '', 'Keep the reference identity')
                && str_contains($request['contents'][0]['parts'][1]['text'] ?? '', 'Moment:'));
        }
    }

    public function test_living_cover_refusal_is_safe_and_releases_credits(): void
    {
        $user = $this->owner();
        $user->forceFill(['role' => 'admin', 'credit_balance' => 15])->save();
        $clip = $this->ready($user);
        $clip->update(["lyrics_input" => ""]);
        $audio = $clip->mediaAssets()->where("type", "song_audio")->sole();
        (new \Symfony\Component\Process\Process(["/usr/bin/ffmpeg", "-v", "error", "-y", "-f", "lavfi", "-i", "sine=d=6", Storage::disk("media_private")->path($audio->storage_key)]))->mustRun();
        $cover = $clip->mediaAssets()->where('type', 'cover_image')->sole();
        Storage::disk('media_private')->put($cover->storage_key, file_get_contents(public_path('images/nc-still.png')));
        Http::fake(['*' => Http::response(['error' => ['code' => 400, 'status' => 'INVALID_ARGUMENT',
            'message' => 'private marker', 'details' => [['reason' => 'IMAGE_SAFETY']]]], 400)]);
        $job = $this->submit($user, $clip, ['template' => 'living_cover', 'scene_quote' => 15]);
        Bus::dispatched(GenerateReelJob::class)->sole()->handle(app(\App\Services\GenerationBillingService::class));
        $fields = \App\Services\JobFailureDetails::fields($job->refresh());
        self::assertSame(['http_status' => 400, 'error.code' => 400, 'status' => 'INVALID_ARGUMENT',
            'block_reason' => 'IMAGE_SAFETY'], $fields);
        self::assertStringNotContainsString('private marker', json_encode($job->request_metadata));
        self::assertSame(15, (int) $user->fresh()->credit_balance);
        $state = app(\App\Services\GenerationProgressService::class)->payload($job);
        self::assertFalse($state['can_retry']);
        self::assertSame(__('scenes.refused'), $state['failure_presentation']['message']);
        Http::assertSentCount(1);
        $invalid = \App\Services\Reels\SceneFailure::fields(400, ['error' => ['message' => 'Invalid image data.']]);
        self::assertFalse(\App\Services\Reels\SceneFailure::refused($invalid));
        self::assertSame('Invalid image data.', $invalid['message']);
        self::assertTrue(\App\Services\Reels\SceneFailure::refused(\App\Services\Reels\SceneFailure::fields(200,
            ['promptFeedback' => ['blockReason' => 'SAFETY']])));
    }

    public function test_living_cover_blocks_shortfall_and_renders_a_silent_private_loop(): void
    {
        $user = $this->owner();
        $user->forceFill(['role' => 'admin', 'credit_balance' => 14])->save();
        $clip = $this->ready($user);
        $clip->update(['lyrics_input' => '']);
        $input = ['template' => 'living_cover', 'scene_quote' => 15];
        $this->actingAs($user)->post(route('studio.reel', $clip), [...$input, 'submission_token' => (string) Str::uuid()])
            ->assertSessionHasErrors('credits');
        Bus::assertNotDispatched(GenerateReelJob::class);
        Http::assertNothingSent();
        $user->forceFill(['credit_balance' => 15])->save();
        $audio = $clip->mediaAssets()->where('type', 'song_audio')->sole();
        $cover = $clip->mediaAssets()->where('type', 'cover_image')->sole();
        $disk = Storage::disk('media_private');
        $disk->put($cover->storage_key, file_get_contents(public_path('images/nc-still.png')));
        (new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg', '-v', 'error', '-y', '-f', 'lavfi', '-i', 'sine=d=6', $disk->path($audio->storage_key)]))->mustRun();
        (new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg', '-v', 'error', '-y', '-f', 'lavfi', '-i', 'color=blue:s=720x1280:r=24:d=5',
            '-i', $disk->path($audio->storage_key), '-t', '5', '-threads', '2', $disk->path('sample.mp4')]))->mustRun();
        config(['ai.gemini.api_key' => 'fake']);
        $cover->update(['metadata' => ['source' => 'ai_generated']]);
        $initial = $disk->get($cover->storage_key);
        $replacement = (new \Symfony\Component\Process\Process(['/usr/bin/magick', '-size', '512x512', 'xc:orange', 'png:-']))->mustRun()->getOutput();
        $check = fn ($result) => ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode(compact('result'))]]]]]];
        Http::fake(['*' => Http::sequence()->push($check('legs'))
            ->push(['candidates' => [['content' => ['parts' => [['inlineData' => ['data' => base64_encode($replacement)]]]]]]])
            ->push($check('good'))
            ->push(['candidates' => [['content' => ['parts' => [
            ['text' => '{"motion":"clouds","x":50,"y":40}'],
        ]]]]])->push(['steps' => [['type' => 'model_output', 'content' => [
            ['type' => 'video', 'data' => base64_encode($disk->get('sample.mp4'))],
        ]]], 'usage' => ['total_input_tokens' => 300, 'total_output_tokens' => 28960]])]);
        $job = $this->submit($user, $clip, $input);
        Bus::dispatched(GenerateReelJob::class)->sole()->handle(app(\App\Services\GenerationBillingService::class));
        self::assertSame('done', $job->refresh()->status);
        self::assertSame(0, (int) $user->fresh()->credit_balance);
        $path = $disk->path('reel-scenes/'.$clip->id.'/'.$job->id.'/0');
        $probe = new \Symfony\Component\Process\Process(['/usr/bin/ffprobe', '-v', 'error', '-show_entries', 'stream=codec_type', '-of', 'csv=p=0', $path]);
        self::assertSame('video', trim($probe->mustRun()->getOutput()));
        Http::assertSentCount(5);
        self::assertSame(['legs'], $job->request_metadata['picture_checks']['start']['faults']);
        self::assertSame($initial, $disk->get($cover->storage_key));
        self::assertSame($replacement, file_get_contents(dirname($path).'/start'));
        Http::assertSent(fn ($request)=>str_contains($request['input'][2]['text'] ?? '', 'Seamless forward loop'));
        self::assertSame('clouds', $job->request_metadata['loop_motion']);
        Http::assertSent(fn ($request) => isset($request['input']) && $request['input'][0] === $request['input'][1]
            && $request['response_format'] === ['type' => 'video', 'duration' => '5s', 'aspect_ratio' => '9:16', 'resolution' => '720p']
            && $request['input'][0]['type'] === 'image' && $request['store'] === false);
    }

    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    public function test_music_video_uses_each_paid_part_once_and_recovers_from_a_failed_clip(bool $bundle): void
    {
        $admin = $this->owner();
        $admin->forceFill(['role' => 'admin'])->save();
        $clip = $this->ready($admin);
        $audio = $clip->mediaAssets()->where('type', 'song_audio')->sole();
        $cover = $clip->mediaAssets()->where('type', 'cover_image')->sole();
        $disk = Storage::disk('media_private');
        $disk->put($cover->storage_key, file_get_contents(public_path('images/nc-still.png')));
        $run = static fn ($args) => (new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg', '-v', 'error', '-y', '-f', 'lavfi', '-i', ...$args]))->mustRun();
        $run(['sine=d=15', $disk->path($audio->storage_key)]);
        $run(['color=blue:s=720x1280:r=24:d=5', '-threads', '2', $disk->path('loop.mp4')]);
        $lyrics = "1\n2\n3\n4";
        $clip->update(['lyrics_input' => $lyrics, 'ai_metadata' => ['reel_lyric_timing_v1' => [
            'signature' => hash('sha256', json_encode([$audio->id, 'en', \App\Services\Reels\LyricTiming::lines($lyrics), 15])),
            'gemini' => array_map(fn ($n) => ['line_id' => $n, 'start' => 3*$n-2, 'end' => 3*$n], range(1, 4)),
        ]]]);
        $image = (new \Symfony\Component\Process\Process(['/usr/bin/magick', '-size', '360x640', 'xc:blue', 'png:-']))->mustRun()->getOutput();
        $reply = fn ($part) => ['candidates' => [['content' => ['parts' => [$part]]]]];
        config(['ai.gemini.api_key' => 'fake']);
        $sequence = Http::sequence()->push($reply(['text' => '{"x":42,"y":31,"scenes":["one","two","three"]}']));
        foreach (range(1, 3) as $i) {
            $sequence->push($reply(['inlineData' => ['data' => base64_encode($image)]]));
            $sequence->push(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => '{"result":"good"}']]]]]]);
        }
        $plan = $reply(['text' => '{"motion":"rain","x":45,"y":30}']);
        if (!$bundle) {
            $sequence->push($plan)->push(['error' => ['status' => 'INVALID_ARGUMENT']], 400);
        }
        $sequence->push($plan)->push(['steps' => [['type' => 'model_output', 'content' => [
                ['type' => 'video', 'data' => base64_encode($disk->get('loop.mp4'))],
            ]]]]);
        Http::fake(['*' => $sequence]);
        $this->actingAs($admin)->get(route('studio.show', $clip))->assertSee('data-cost="20"', false);
        $this->post(route('admin.settings.update'), ['key' => 'music_video_price', 'value' => 19])->assertSessionHasNoErrors();
        $this->get(route('studio.show', $clip))->assertSee('data-cost="19"', false);
        $this->post(route('studio.reel', $clip), ['template' => 'music_video', 'scene_quote' => 20])->assertSessionHasErrors('reel');
        $billing = app(\App\Services\GenerationBillingService::class);
        $orders = $bundle ? [['music_video', 19, 6], ['music_video', 0, 6]]
            : [['story_reel', 10, 4], ['music_video', 15, 6], ['music_video', 15, 8], ['music_video', 0, 8]];
        foreach ($orders as $i => [$style, $price, $calls]) {
            if ($i) {
                $this->get(route('studio.show', $clip))->assertSee(__('scenes.'.($price ? 'only_clip' : 'reuse_both')));
            }
            $job = $this->submit($admin, $clip, ['template' => $style, 'scene_quote' => $price]);
            self::assertSame($price, (int) $job->credits_reserved);
            Bus::dispatched(GenerateReelJob::class)->last()->handle($billing);
            $job->refresh();
            $failed = !$bundle && $i === 1;
            self::assertSame($failed ? 'failed' : 'done', $job->status, $job->request_metadata['scene_failure'] ?? '');
            if ($failed) {
                self::assertSame(400, $job->request_metadata['scene_error']['http_status']);
            } else {
                $billing->completeAfterDurableOutput($job->id, 'reel_video');
            }
            self::assertSame($bundle ? 81 : ($i < 2 ? 90 : 75), app(\App\Services\CreditService::class)->spendableBalance($admin->fresh()));
            Http::assertSentCount($calls + 3);
        }
        $quote = \App\Services\Reels\ReelScenes::quote($clip, 'living_cover', $cover->id, $audio->id);
        self::assertSame(0, $quote['scene_quote']);
        $quote = \App\Services\Reels\ReelScenes::quote($clip, 'music_video', $cover->id, (string) Str::uuid());
        self::assertSame(19, $quote['scene_quote']);
    }

    public function test_music_video_chorus_positions_use_labels_or_repeated_lines(): void
    {
        $cues = [];
        foreach (['1','2','3','1','2'] as $n => $word) {
            $cues[] = ['start' => $n*10., 'words' => [['text' => $word]]];
        }
        self::assertSame([0.,30.], \App\Services\Reels\ReelScenes::choruses($cues));
        self::assertSame([20.], \App\Services\Reels\ReelScenes::choruses($cues, "1\n2\n[Chorus]\n3\n4\n5"));
        self::assertSame([], \App\Services\Reels\ReelScenes::choruses(array_slice($cues, 0, 3)));
    }

    public function test_admin_music_card_languages_and_controls(): void
    {
        $admin = $this->owner();
        $admin->forceFill(['role' => 'admin'])->save();
        $clip = $this->ready($admin);
        $clip->update(['lyrics_input' => "1\n2\n3\n4"]);
        foreach (['en', 'ps'] as $locale) {
            app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, true);
            $admin->forceFill(['preferred_language' => $locale])->save();
            $page = $this->actingAs($admin)->get(route('studio.show', $clip))->assertOk();
            if ($directory = getenv('SHRANG_BADGE_BROWSER_DIR')) {
                file_put_contents($directory.'/studio-'.$locale.'.html', $page->getContent());
            }
            $page->assertSee(__('scenes.music_video', [], $locale))->assertSee('data-cost="20"', false);
        }
        $this->get(route('admin.settings.index'))->assertOk()
            ->assertSee('music_video_everyone')->assertSee('music_video_price');
    }

    public function test_reels_are_kept_separately_and_delete_only_targets_the_selected_file(): void
    {
        $owner = $this->owner();
        $clip = $this->ready($owner);
        $disk = Storage::disk('media_private');
        $storage = app(\App\Services\MediaStorageService::class);
        foreach (['full_picture', 'story_reel', 'full_picture'] as $i => $style) {
            \Illuminate\Support\Facades\DB::transaction(fn () => $storage->keepPreviousReels($clip));
            $key = "synthetic/kept-$i.mp4";
            $disk->put($key, 'synthetic');
            $files[] = $clip->mediaAssets()->create(['user_id'=>$owner->id, 'type'=>'reel_video',
                'storage_disk'=>'media_private', 'storage_key'=>$key, 'is_primary'=>true,
                'lifecycle_status'=>'ready', 'metadata'=>['template'=>$style]]);
        }
        $this->actingAs($this->owner())->get($files[0]->delivery_url)->assertNotFound();
        $this->actingAs($owner)->get($files[0]->delivery_url)->assertOk();
        $this->get(route('studio.show', $clip))->assertOk()->assertSee($files[0]->delivery_url)->assertSee($files[1]->delivery_url);
        $owner->forceFill(['role'=>'admin'])->save();
        foreach (['/dashboard?tab=reels', route('studio.show', $clip)] as $url) {
            $page = $this->get($url)->assertOk();
            foreach ($files as $file) {
                $page->assertSee('data-src="'.$file->delivery_url.'"', false);
            }
        }
        $this->delete(route('studio.reel.delete', $clip), ['reel_id'=>$files[1]->id])->assertRedirect();
        $disk->assertMissing($files[1]->storage_key);
        $disk->assertExists($files[0]->storage_key);
        $disk->assertExists($files[2]->storage_key);
        $this->assertSame(2, $clip->mediaAssets()->finishedReels()->count());
    }

    public function test_new_studio_is_opt_in_and_reel_files_belong_to_the_owner(): void
    {
        $admin = $this->owner();
        $admin->forceFill(['role'=>'admin'])->save();
        $member = $this->owner();
        $clip = $this->ready($admin);
        $other = $this->ready($member);
        $clip->update(['lyrics_input'=>"1\n2\n3\n4"]);
        $file = $clip->mediaAssets()->create(['user_id'=>$admin->id, 'type'=>'reel_video','storage_disk'=>'media_private',
            'storage_key'=>'synthetic/reel.mp4','lifecycle_status'=>'ready','is_primary'=>true]);
        Storage::disk('media_private')->put('synthetic/reel.mp4','synthetic');
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('data-row-play',false);
        $this->get('/dashboard?tab=reels')->assertOk()->assertSee('data-watch',false)->assertSee('data-src="'.$file->delivery_url.'"',false);
        $this->get(route('studio.show',$clip))->assertOk()->assertSee('data-compact',false)->assertSee(__('preview.change'))->assertSee('data-tier="premium"',false);
        $this->get(route('studio.sample',[$clip,'music_video']))->assertOk();
        $this->get(route('studio.show',$other))->assertForbidden();
        $this->actingAs($member)->get('/dashboard?tab=reels')->assertOk()->assertDontSee('data-row-play',false)->assertDontSee('data-watch',false);
        $this->get(route('studio.show',$other))->assertOk()->assertDontSee('data-compact',false);
        $this->get(route('studio.show',$clip))->assertForbidden();
        $this->get(route('studio.sample',[$clip,'music_video']))->assertForbidden();
        $this->delete(route('studio.reel.delete',$clip))->assertForbidden();
        $this->get($file->delivery_url)->assertNotFound();
        $this->post(route('admin.settings.update'),['key'=>'new_studio_everyone','value'=>'1'])->assertForbidden();
        $this->actingAs($admin)->post(route('admin.settings.update'),['key'=>'new_studio_everyone','value'=>'1'])->assertRedirect();
        $this->actingAs($member)->get('/dashboard')->assertOk()->assertSee('data-row-play',false);
        $this->get('/dashboard?tab=reels')->assertOk()->assertSee(__('workspace.empty'))->assertDontSee($file->delivery_url);
        $this->get(route('studio.show',$other))->assertOk()->assertSee('data-compact',false)->assertDontSee('data-tier=',false);
        $this->get(route('studio.sample',[$other,'living_cover']))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_late_cover_keeps_reel_pending_until_selection_failure_or_timeout(): void
    {
        foreach (['user', 'admin'] as $role) {
            $owner = $this->owner();
            $owner->forceFill(['role' => $role])->save();
            $clip = $this->ready($owner);
            $clip->update(['lyrics_input' => "1\n2\n3\n4"]);
            $art = $clip->mediaAssets()->where('type', 'cover_image')->sole();
            $art->update(['is_primary' => false]);
            $audio = $clip->generationJobs()->create(['user_id' => $owner->id, 'status' => 'done',
                'job_class' => \App\Jobs\GenerateSongJob::class, 'completed_at' => now(), 'ai_provider' => 'gemini',
                'request_metadata' => ['auto_cover_included' => true]]);
            $clip->mediaAssets()->where('type', 'song_audio')->update(['generation_job_id' => $audio->id]);
            $cover = $clip->generationJobs()->create(['user_id' => $owner->id, 'status' => 'running',
                'job_class' => \App\Jobs\GenerateCoverImageJob::class, 'ai_provider' => 'gemini',
                'parent_generation_job_id' => $audio->id, 'request_metadata' => ['cover_mode' => 'automatic']]);
            $page = $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()
                ->assertSee('Your cover is being painted')->assertDontSee('No daily reel limit');
            if ($role === 'admin') {
                $page->assertSee('data-await-cover hidden', false);
                foreach (['story_reel', 'living_cover', 'music_video'] as $style) {
                    $page->assertSee('data-reel-template="'.$style.'"', false);
                }
            } else {
                $page->assertDontSee('data-tier="premium"', false);
            }

            $record = $this->submit($owner, $clip, ['template' => 'photo_card']);
            $job = Bus::dispatched(GenerateReelJob::class)->last()->withFakeQueueInteractions();
            $job->handle(app(\App\Services\GenerationBillingService::class));
            $job->assertReleased(5);
            $this->assertSame('pending', $record->fresh()->status);
            $resolve = fn () => (new \ReflectionMethod($job, 'resolveCover'))->invoke($job);
            $this->travel(61)->seconds();
            $this->assertTrue($resolve());
            $this->travelBack();
            $cover->update(['status' => 'failed']);
            $this->assertTrue($resolve());
            $path = new \ReflectionProperty($job, 'arrivedCover');
            $this->assertNull($path->getValue($job));
            $cover->update(['status' => 'done', 'completed_at' => now()]);
            $this->assertFalse($resolve());
            $art->update(['is_primary' => true]);
            $this->assertTrue($resolve());
            $this->assertSame(Storage::disk($art->storage_disk)->path($art->storage_key), $path->getValue($job));
        }
        Http::assertNothingSent();
    }

    private function owner(): User
    {
        return User::factory()->create(['is_active' => true, 'credit_balance' => 100]);
    }

    private function purchase(User $owner, string $status = 'paid'): PaymentOrder
    {
        $order = PaymentOrder::create([
            'user_id' => $owner->id, 'status' => $status, 'amount_cents' => 499,
            'paid_at' => $status === 'paid' ? now() : null, 'purchased_credits' => 100,
        ]);
        if ($status === 'paid') {
            CreditTransaction::create(['user_id' => $owner->id, 'payment_order_id' => $order->id,
                'type' => 'credit', 'amount' => 100, 'reason' => 'stripe_payment']);
        }

        return $order;
    }

    private function ready(User $owner): Clip
    {
        $clip = Clip::create(['user_id' => $owner->id, 'title' => 'Synthetic reel', 'lyrics_input' => 'Test words',
            'language' => 'en', 'script_direction' => 'ltr', 'status' => 'ready', 'visibility' => 'private', 'slug' => (string) Str::uuid()]);
        foreach (['song_audio'=>'wav', 'cover_image'=>'png'] as $type => $extension) {
            $key = 'synthetic/'.$clip->id.'.'.$extension;
            Storage::disk('media_private')->put($key, 'synthetic fixture');
            $clip->mediaAssets()->create(['user_id' => $owner->id, 'type' => $type, 'storage_disk' => 'media_private',
                'storage_key' => $key, 'lifecycle_status' => 'ready', 'is_primary' => true]);
        }

        return $clip;
    }

    private function submit(User $owner, Clip $clip, array $input = []): GenerationJob
    {
        $this->enableTemplate('vinyl_spin');
        $response = $this->actingAs($owner)->post(route('studio.reel', $clip), [
            'submission_token' => (string) Str::uuid(), ...$input,
        ])->assertSessionHasNoErrors()->assertRedirect();

        return GenerationJob::findOrFail(basename($response->headers->get('Location')));
    }
}
