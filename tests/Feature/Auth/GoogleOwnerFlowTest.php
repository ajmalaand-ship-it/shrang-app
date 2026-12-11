<?php

namespace Tests\Feature\Auth;

use App\Models\AdminSetting;
use App\Models\User;
use App\Notifications\ConfirmGoogleLogin;
use App\Notifications\ResetPassword;
use App\Services\Auth\GoogleIdTokenProvider;
use App\Services\SignupBonusService;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

final class GoogleOwnerFlowTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private array $claims;

    private bool $omitIdToken = false;

    private bool $tamperSignature = false;

    private static $key;

    private static array $jwks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $viewPath = sys_get_temp_dir().'/shrang-google-owner-views';
        config(['app.key' => str_repeat('G', 32), 'view.compiled' => $viewPath, 'services.google.client_id' => 'synthetic-client']);
        if (! is_dir($viewPath)) {
            mkdir($viewPath, 0700);
        }
        $this->rebuildIsolatedMediaSchema();
        (require database_path('migrations/2026_05_24_133637_create_credit_transactions_table.php'))->up();
        (require database_path('migrations/2026_05_24_133600_create_credit_reservations_table.php'))->up();
        Schema::create('password_reset_tokens', function ($table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
        Cache::flush();
        Notification::fake();
        Mail::fake();
        Http::preventStrayRequests();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $this->claims = ['iss' => 'https://accounts.google.com', 'aud' => 'synthetic-client', 'sub' => 'synthetic-subject', 'email' => 'google-owner@example.test', 'email_verified' => true, 'iat' => time() - 10, 'exp' => time() + 3600];
        if (! self::$key) {
            self::$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            $rsa = openssl_pkey_get_details(self::$key)['rsa'];
            $encode = fn ($value) => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
            self::$jwks = ['keys' => [['kty' => 'RSA', 'kid' => 'synthetic', 'alg' => 'RS256', 'use' => 'sig', 'n' => $encode($rsa['n']), 'e' => $encode($rsa['e'])]]];
        }
        $this->assertInstanceOf(GoogleIdTokenProvider::class, Socialite::driver('google'));
        Socialite::shouldReceive('driver')->with('google')->andReturnUsing(function () {
            $provider = Mockery::mock(GoogleIdTokenProvider::class, [request(), 'synthetic-client', 'synthetic-secret', route('auth.google.callback')])->makePartial()->shouldAllowMockingProtectedMethods();
            $provider->shouldReceive('getAccessTokenResponse')->andReturnUsing(function () {
                $token = JWT::encode($this->claims, self::$key, 'RS256', 'synthetic');
                if ($this->tamperSignature) {
                    $parts = explode('.', $token);
                    $parts[2][0] = $parts[2][0] === 'A' ? 'B' : 'A';
                    $token = implode('.', $parts);
                }

                return $this->omitIdToken ? ['access_token' => 'synthetic-access'] : ['access_token' => 'synthetic-access', 'id_token' => $token];
            });
            $provider->shouldReceive('getUserByToken')->andReturn(['sub' => 'synthetic-subject', 'email' => 'google-owner@example.test', 'email_verified' => true, 'name' => 'Synthetic Google User']);
            $provider->shouldReceive('getGoogleJwks')->andReturn(self::$jwks);
            $provider->shouldReceive('getHttpClient')->never();

            return $provider;
        });
    }

    private function googleLogin()
    {
        $this->withSession(['state' => 'synthetic-state']);

        return $this->get(route('auth.google.callback', ['state' => 'synthetic-state', 'code' => 'synthetic-code']));
    }

    public function test_verified_id_token_enters_create_with_twenty_and_no_local_code_or_password_step(): void
    {
        $this->googleLogin()->assertRedirect(route('create'));
        $user = User::sole();
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(20, $user->credit_balance);
        $this->assertAuthenticatedAs($user);
        Notification::assertNothingSent();
        $this->get(route('account'))->assertOk()->assertSee('Set a password');
        Http::assertNothingSent();
    }

    public function test_google_registration_from_localized_sign_in_keeps_the_interface_language(): void
    {
        app(\App\Services\LanguageService::class)->setInterfaceEnabled('ps', true);
        $this->get('/ps/login')->assertOk()->assertSee('lang="ps" dir="rtl"', false);
        $this->googleLogin()->assertRedirect(route('create'));
        $this->assertSame('ps', User::sole()->preferred_language);
        $this->get('/create')->assertOk()->assertSee('lang="ps" dir="rtl"', false);
        Http::assertNothingSent();
    }

    public function test_google_signin_retains_a_pricing_pack(): void
    {
        $package = \App\Models\CreditPackage::create([
            'name' => 'Starter', 'credits' => 30, 'price_cents' => 500, 'currency' => 'USD', 'is_active' => true,
        ]);
        $this->post(route('pricing.start', $package))->assertRedirect(route('register'));
        $this->googleLogin()->assertRedirect(route('pricing.resume'));
        $this->assertAuthenticated();
        $this->get(route('pricing.resume'))->assertOk()->assertSee(route('credits.buy'))->assertSee($package->id);
        $this->get(route('pricing.resume'))->assertRedirect(route('pricing'));
        Http::assertNothingSent();
    }

    public function test_existing_email_requires_original_code_before_link_or_authentication(): void
    {
        $existing = User::factory()->create(['email' => $this->claims['email'], 'credit_balance' => 28, 'is_active' => true]);
        $this->googleLogin()->assertRedirect(route('auth.google.confirm'));
        $this->assertGuest();
        $this->assertDatabaseCount('social_identities', 0);
        Notification::assertSentTo($existing, ConfirmGoogleLogin::class);
        $this->assertSame(28, $existing->fresh()->credit_balance);
    }

    public static function unverifiedClaims(): array
    {
        return ['false' => [false], 'missing' => [null]];
    }

    #[DataProvider('unverifiedClaims')]
    public function test_false_or_missing_token_claim_uses_original_code_service_before_login_link_and_bonus(?bool $flag): void
    {
        if ($flag === null) {
            unset($this->claims['email_verified']);
        } else {
            $this->claims['email_verified'] = $flag;
        }
        // Userinfo says true in this fixture; only the verified ID-token claim decides the branch.
        $this->googleLogin()->assertRedirect(route('auth.google.confirm'));
        $user = User::sole();
        $this->assertNull($user->email_verified_at);
        $this->assertSame(0, $user->credit_balance);
        $this->assertGuest();
        $this->assertDatabaseCount('social_identities', 0);
        $this->assertDatabaseCount('signup_bonus_decisions', 0);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->get(route('auth.google.confirm'))->assertOk()->assertSee('6-digit code')->assertDontSee('Current password');
        $code = Notification::sent($user, ConfirmGoogleLogin::class)->last()->toMail($user)->templateData['confirmationCode'];
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->post(route('auth.google.confirm.verify'), ['code' => $code])->assertRedirect(route('create'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertSame(20, $user->fresh()->credit_balance);
        $this->assertDatabaseCount('social_identities', 1);
        $this->assertDatabaseCount('signup_bonus_decisions', 1);
    }

    public function test_false_claim_for_already_linked_subject_still_requires_code_without_relink_or_reaward(): void
    {
        $this->googleLogin()->assertRedirect(route('create'));
        $user = User::sole();
        Auth::logout();
        $this->claims['email_verified'] = false;
        $this->googleLogin()->assertRedirect(route('auth.google.confirm'));
        $this->assertGuest();
        $code = Notification::sent($user, ConfirmGoogleLogin::class)->last()->toMail($user)->templateData['confirmationCode'];
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->post(route('auth.google.confirm.verify'), ['code' => $code])->assertRedirect(route('create'));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('social_identities', 1);
        $this->assertDatabaseCount('signup_bonus_decisions', 1);
        $this->assertSame(20, $user->fresh()->credit_balance);
    }

    public function test_grant_failure_after_successful_code_is_recoverable_without_replacing_existing_verification(): void
    {
        $this->claims['email_verified'] = false;
        $this->googleLogin()->assertRedirect(route('auth.google.confirm'));
        $user = User::sole();
        $code = Notification::sent($user, \App\Notifications\ConfirmGoogleLogin::class)->last()->toMail($user)->templateData['confirmationCode'];
        Schema::rename('credit_transactions', 'synthetic_unavailable_ledger');
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->post(route('auth.google.confirm.verify'), ['code' => $code])->assertRedirect(route('login'));
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertSame(0, $user->fresh()->credit_balance);
        Schema::rename('synthetic_unavailable_ledger', 'credit_transactions');
        $this->claims['email_verified'] = true;
        $this->googleLogin()->assertRedirect(route('create'));
        $this->assertSame(20, $user->fresh()->credit_balance);
        $this->assertDatabaseCount('signup_bonus_decisions', 1);
    }

    public function test_verified_new_google_user_still_obeys_inbox_and_ip_bonus_protection(): void
    {
        DB::table('signup_bonus_inboxes')->insert(['email_hash' => app(SignupBonusService::class)->emailHash($this->claims['email'])]);
        $this->googleLogin()->assertRedirect(route('create'));
        $this->assertSame(0, User::sole()->credit_balance);
        $this->assertSame('blocked_email', User::sole()->signup_bonus_status);
        $this->assertAuthenticated();
    }

    public function test_verified_new_google_user_can_sign_in_when_shared_ip_bonus_limit_is_reached(): void
    {
        AdminSetting::create(['key' => 'signup_bonus_ip_limit', 'value' => '0', 'cast' => 'int', 'label' => 'IP bonus limit']);
        $this->googleLogin()->assertRedirect(route('create'));
        $this->assertSame(0, User::sole()->credit_balance);
        $this->assertSame('blocked_ip', User::sole()->signup_bonus_status);
        $this->assertAuthenticated();
    }

    public function test_missing_id_token_bad_issuer_and_tampered_signature_fail_closed(): void
    {
        $this->omitIdToken = true;
        $this->googleLogin()->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->omitIdToken = false;
        $this->claims['iss'] = 'https://wrong-issuer.example';
        $this->googleLogin()->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->claims['iss'] = 'https://accounts.google.com';
        $this->tamperSignature = true;
        $this->googleLogin()->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_wrong_audience_or_expired_id_tokens_fail_before_account_creation(): void
    {
        $this->claims['aud'] = 'wrong-client';
        $this->googleLogin()->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->claims['aud'] = 'synthetic-client';
        $this->claims['exp'] = time() - 10;
        $this->googleLogin()->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_google_user_can_set_password_through_account_using_original_reset_broker(): void
    {
        $this->googleLogin()->assertRedirect(route('create'));
        $user = User::sole();
        $this->post(route('account.password.setup'), ['email' => 'ignored-attacker@example.test'])->assertRedirect(route('account'));
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });
        $this->assertNotNull($token);
        $this->post(route('logout'));
        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))->assertOk();
        $this->post(route('password.update'), ['token' => $token, 'email' => $user->email, 'password' => 'Synthetic-new-password', 'password_confirmation' => 'Synthetic-new-password'])->assertRedirect(route('login'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'Synthetic-new-password'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(20, $user->fresh()->credit_balance);
    }

    public function test_forgot_password_works_for_google_created_account_and_requires_valid_email_token(): void
    {
        $this->googleLogin()->assertRedirect(route('create'));
        $user = User::sole();
        Auth::logout();
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('success');
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });
        $this->post(route('password.update'), ['token' => 'invalid', 'email' => $user->email, 'password' => 'Synthetic-recovered-password', 'password_confirmation' => 'Synthetic-recovered-password'])->assertSessionHasErrors('email');
        $this->post(route('password.update'), ['token' => $token, 'email' => $user->email, 'password' => 'Synthetic-recovered-password', 'password_confirmation' => 'Synthetic-recovered-password'])->assertRedirect(route('login'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'Synthetic-recovered-password'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }
}
