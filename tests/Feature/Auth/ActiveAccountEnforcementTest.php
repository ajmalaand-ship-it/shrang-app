<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class ActiveAccountEnforcementTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private const PASSWORD = 'synthetic-test-password';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rebuildIsolatedMediaSchema();
    }

    public function test_inactive_user_cannot_log_in_with_password(): void
    {
        $user = $this->createUser(false);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ]);

        $response->assertRedirect();
        $this->assertGuest();
    }

    public function test_active_user_can_log_in_with_password(): void
    {
        $user = $this->createUser(true);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ]);

        $response->assertRedirect(route('create'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_inactive_authenticated_session_is_blocked_from_protected_page(): void
    {
        $user = $this->createUser(false);

        $response = $this->actingAs($user)->get(route('account'));

        $response->assertRedirect(route('login'));
    }

    public function test_inactive_user_is_logged_out_when_accessing_protected_page(): void
    {
        $user = $this->createUser(false);

        $this->actingAs($user)->get(route('account'));

        $this->assertGuest();
    }

    public function test_google_callback_rejects_existing_inactive_user_without_external_oauth(): void
    {
        $user = $this->createUser(false);
        $googleUser = (new \Laravel\Socialite\Two\User)->setRaw(['email_verified' => true])
            ->map(['id' => 'synthetic-inactive-id', 'email' => $user->email, 'name' => 'Synthetic Test User']);
        $user->socialIdentities()->create(['provider' => 'google', 'provider_subject' => 'synthetic-inactive-id', 'linked_at' => now()]);
        $provider = Mockery::mock();
        $provider->shouldReceive('user')->once()->andReturn($googleUser);
        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($provider);

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('google');
        $this->assertGuest();
    }

    private function createUser(bool $isActive): User
    {
        return User::factory()->create([
            'password' => Hash::make(self::PASSWORD),
            'is_active' => $isActive,
        ]);
    }
}
