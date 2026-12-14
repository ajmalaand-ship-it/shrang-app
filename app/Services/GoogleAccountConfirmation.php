<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\ConfirmGoogleLogin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

class GoogleAccountConfirmation
{
    public const SESSION_KEY = 'google_confirmation';

    public function start(Request $request, User $user, string $subject, bool $confirmLinkedSignIn = false): void
    {
        $linked = $user->socialIdentities()->where('provider', 'google')->first();
        if (! $user->is_active || ($linked && (! $confirmLinkedSignIn || ! hash_equals($linked->provider_subject, $subject)))) {
            throw new RuntimeException('Confirmation unavailable.');
        }
        $this->discard($request);
        $request->session()->regenerate();
        $id = bin2hex(random_bytes(32));
        $state = [
            'user_id' => $user->id, 'provider' => 'google', 'subject' => $subject,
            'email' => hash('sha256', $user->email),
            'session' => hash('sha256', $request->session()->getId()),
            'issued_at' => now()->timestamp, 'expires_at' => now()->addMinutes(10)->timestamp,
            'attempts' => 0, 'resends' => 0, 'sent_at' => 0,
        ];
        $request->session()->put(self::SESSION_KEY, $id);
        try {
            $this->send($id, $state, $user);
        } catch (\Throwable $e) {
            $this->discard($request);
            throw new RuntimeException('Confirmation unavailable.');
        }
    }

    public function pending(Request $request): bool
    {
        try {
            $this->state($request);

            return true;
        } catch (\Throwable $e) {
            $request->session()->forget(self::SESSION_KEY);

            return false;
        }
    }

    public function confirm(Request $request, mixed $code): ?User
    {
        return $this->locked($request, function ($id, $state) use ($request, $code) {
            if (! is_string($code) || ! preg_match('/\A[0-9]{6}\z/', $code) || ! Hash::check($code, $state['hash'])) {
                $state['attempts']++;
                if ($state['attempts'] >= 5) {
                    $this->discard($request);
                    throw new RuntimeException('Confirmation exhausted.');
                }
                $this->save($id, $state);

                return null;
            }
            // Consume shared state before the transaction: even a restored session cannot replay it.
            $this->discard($request);

            return DB::transaction(function () use ($state) {
                $user = User::whereKey($state['user_id'])->lockForUpdate()->first();
                $this->checkUser($user, $state);
                app(GoogleIdentityService::class)->connect($user, $state['subject']);
                if (! $user->email_verified_at) {
                    $user->forceFill(['email_verified_at' => now()])->save();
                }

                return $user;
            });
        });
    }

    public function resend(Request $request): void
    {
        $this->locked($request, function ($id, $state) use ($request) {
            if ($state['resends'] >= 3 || now()->timestamp - $state['sent_at'] < 60) {
                throw new RuntimeException('Resend unavailable.');
            }
            $user = User::find($state['user_id']);
            try {
                $this->checkUser($user, $state);
            } catch (\Throwable $e) {
                $this->discard($request);
                throw $e;
            }
            $state['resends']++;
            $this->send($id, $state, $user);
        });
    }

    private function send(string $id, array $state, User $user): void
    {
        $lock = Cache::lock('google-confirm-send:'.$user->id, 30);
        if (! $lock->get()) {
            throw new RuntimeException('Confirmation busy.');
        }
        try {
            $user = $user->fresh();
            $this->checkUser($user, $state);
            $key = 'google-confirm-mail:'.$user->id;
            if (RateLimiter::tooManyAttempts($key, 1)) {
                throw new RuntimeException('Confirmation cooldown.');
            }
            RateLimiter::hit($key, 60);
            do {
                $code = (string) random_int(100000, 999999);
            } while (isset($state['hash']) && Hash::check($code, $state['hash']));
            $state['hash'] = Hash::make($code);
            $state['sent_at'] = now()->timestamp;
            $this->save($id, $state);
            // Synchronous notification: raw code exists only transiently for mail, never queued or persisted.
            try {
                $user->notify(new ConfirmGoogleLogin($code));
            } catch (\Throwable $error) {
                \App\Services\VitalMail::alert('Google sign-in');
                throw $error;
            }
        } catch (\Throwable $e) {
            Cache::forget('google-confirm:'.$id);
            throw new RuntimeException('Confirmation delivery unavailable.');
        } finally {
            $lock->release();
        }
    }

    private function checkUser(?User $user, array $state): void
    {
        if (! $user || ! $user->is_active || ! hash_equals($state['email'], hash('sha256', $user->email))) {
            throw new RuntimeException('Account changed.');
        }
    }

    private function state(Request $request): array
    {
        $id = $request->session()->get(self::SESSION_KEY);
        if (! is_string($id) || ! preg_match('/\A[a-f0-9]{64}\z/', $id)) {
            throw new RuntimeException('Confirmation unavailable.');
        }
        $state = Cache::get('google-confirm:'.$id);
        if (! is_array($state) || $state['expires_at'] <= now()->timestamp || $state['attempts'] >= 5
            || ! hash_equals($state['session'], hash('sha256', $request->session()->getId()))) {
            throw new RuntimeException('Confirmation expired.');
        }

        return [$id, $state];
    }

    private function locked(Request $request, callable $action): mixed
    {
        [$id] = $this->state($request);
        $lock = Cache::lock('google-confirm-lock:'.$id, 30);
        if (! $lock->get()) {
            throw new RuntimeException('Confirmation busy.');
        }
        try {
            [$id, $state] = $this->state($request);

            return $action($id, $state);
        } finally {
            $lock->release();
        }
    }

    private function save(string $id, array $state): void
    {
        if (! Cache::put('google-confirm:'.$id, $state, max(1, $state['expires_at'] - now()->timestamp))) {
            throw new RuntimeException('Confirmation storage unavailable.');
        }
    }

    private function discard(Request $request): void
    {
        $id = $request->session()->pull(self::SESSION_KEY);
        if (is_string($id) && preg_match('/\A[a-f0-9]{64}\z/', $id)) {
            Cache::forget('google-confirm:'.$id);
        }
    }
}
