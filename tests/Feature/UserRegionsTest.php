<?php

namespace Tests\Feature;

use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\CreditPackage;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\GeoLiteCountry;
use App\Services\LanguageService;
use App\Services\SignupBonusService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class UserRegionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        foreach (glob(database_path('migrations/*.php')) as $file) {
            if (! str_ends_with($file, 'add_uploaded_video_to_media_assets_type.php')) {
                (require $file)->up();
            }
        }
    }

    public function test_signup_language_survives_interface_changes(): void
    {
        app(LanguageService::class)->setInterfaceEnabled('ps', true);
        $user = User::factory()->create(['preferred_language' => 'ps'])->refresh();
        $regions = app(\App\Services\UserRegions::class);
        $user->forceFill($regions->signup(request(), $user))->save();
        $regions->visit(request(), $user, 'en');
        $this->assertSame('ps', $user->refresh()->signup_interface_language);
        $this->assertSame('en', $user->interface_language);
        $this->assertArrayNotHasKey('signup_interface_language', $user->toArray());
    }

    public function test_country_is_daily_and_language_tracks_the_interface_without_changing_preferences(): void
    {
        $user = User::factory()->unverified()->create(['is_active' => true, 'preferred_language' => 'en'])->refresh();
        $user->forceFill(['signup_country' => 'AF', 'browser_language' => 'ps-AF'])->save();
        $geo = $this->mock(GeoLiteCountry::class);
        $geo->shouldReceive('forRequest')->andReturnUsing(fn () => now()->isSameDay($user->created_at) ? 'DE' : 'GB');
        app(LanguageService::class)->setInterfaceEnabled('ps', true);
        $this->actingAs($user)->get('/ps')->assertOk();
        $this->assertSame('ps', $user->refresh()->interface_language);
        $this->assertSame('DE', $user->last_country);
        $this->assertSame('en', $user->preferred_language);
        $user->forceFill(['last_country' => 'CA'])->save();
        $this->get('/')->assertOk();
        $this->assertSame('CA', $user->refresh()->last_country);
        $this->travel(1)->day();
        $this->get('/')->assertOk();
        $this->assertSame('GB', $user->refresh()->last_country);
        $this->assertSame('AF', $user->signup_country);
        $this->assertSame('ps-AF', $user->browser_language);
        $this->assertArrayNotHasKey('browser_language', $user->toArray());
    }

    public function test_songs_are_counted_once_and_admin_summary_includes_unverified_users(): void
    {
        $user = User::factory()->unverified()->create(['is_active' => true]);
        $user->forceFill(['last_country' => 'AF', 'interface_language' => 'fa'])->save();
        foreach (['fa', 'fa_af', 'ps'] as $language) {
            $clip = Clip::create(['user_id' => $user->id, 'slug' => $language, 'language' => $language, 'title' => 'Sample',
                'status' => 'ready', 'visibility' => 'private']);
            $job = ['job_class' => GenerateSongJob::class, 'user_id' => $user->id, 'status' => 'pending'];
            $clip->generationJobs()->create($job)->update(['status' => 'done']);
        }
        $clip->generationJobs()->create($job)->update(['status' => 'done']);
        $this->assertSame('fa_af', $user->refresh()->main_song_language);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->get(route('admin.users.index', ['country' => 'AF', 'language' => 'fa_af', 'verification' => 'unverified']))
            ->assertOk()->assertSeeText('🇦🇫 Afghanistan')->assertSeeText($user->email)->assertDontSeeText($admin->email)
            ->assertViewHas('summary', fn ($rows) => $rows->count() === 1 && $rows->first()->total === 1);
        $this->actingAs($user)->get(route('admin.users.index'))->assertForbidden();
    }

    public function test_backfill_uses_matching_signup_evidence_and_latest_country_without_guessing_browser(): void
    {
        $user = User::factory()->create(['preferred_language' => 'en']);
        $ip = '192.0.2.4';
        $user->forceFill(['signup_bonus_ip_hash' => app(SignupBonusService::class)->ipHash($ip)])->save();
        $geo = $this->mock(GeoLiteCountry::class);
        $geo->shouldReceive('lookup')->with($ip)->andReturn('AF');
        $clip = Clip::create(['user_id' => $user->id, 'slug' => 'old', 'language' => 'ps', 'title' => 'Old', 'status' => 'ready', 'visibility' => 'public']);
        DB::table('clip_likes')->insert(['id' => Str::uuid(), 'clip_id' => $clip->id, 'user_id' => $user->id, 'ip_address' => $ip, 'created_at' => now()->subDay()]);
        $pack = CreditPackage::create(['name' => 'Example', 'credits' => 10, 'currency' => 'USD', 'price_cents' => 100]);
        PaymentOrder::create(['user_id' => $user->id, 'credit_package_id' => $pack->id, 'amount_cents' => 100,
            'stripe_response' => ['checkout_context' => ['country' => 'US']]]);
        $this->artisan('users:backfill-regions')->assertSuccessful();
        $this->assertNull($user->refresh()->last_country);
        $this->artisan('users:backfill-regions --apply')->assertSuccessful();
        $this->assertSame('AF', $user->refresh()->signup_country);
        $this->assertSame('US', $user->last_country);
        $this->assertSame('en', $user->interface_language);
        $this->assertNull($user->browser_language);
        $this->assertNull($user->main_song_language);
    }

    public function test_privacy_line_in_every_interface(): void
    {
        foreach (array_keys(config('interface.locales')) as $code) {
            if ($code !== 'en') {
                app(LanguageService::class)->setInterfaceEnabled($code, true);
            }
            $line = trans('legal.country_language', [], $code, false);
            $this->assertNotSame('legal.country_language', $line);
            $this->get(($code === 'en' ? '' : '/'.$code).'/privacy')->assertOk()->assertSeeText($line);
        }
    }
}
