<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\GoogleDeletionReauthentication;
use App\Services\GoogleIdentityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Laravel\Socialite\Facades\Socialite;
use RuntimeException;

class GoogleLinkController extends Controller
{
    public function start(Request $request): RedirectResponse
    {
        $request->session()->forget(['google_link_intent', 'state', GoogleDeletionReauthentication::KEY]);
        $request->validate(['current_password' => ['required', 'string', 'current_password:web']],
            ['current_password.current_password' => 'Unable to confirm your account.']);

        return $this->begin($request, 'link');
    }

    public function startDeletion(Request $request): RedirectResponse
    {
        $request->session()->forget(['google_link_intent', 'state', GoogleDeletionReauthentication::KEY]);
        $user = $request->user()->fresh();
        $identity = $user?->socialIdentities()->where('provider', 'google')->first();
        if (! $user?->is_active || ! $identity) {
            return $this->failed(true);
        }

        return $this->begin($request, 'delete', $identity->id);
    }

    private function begin(Request $request, string $mode, ?string $identityId = null): RedirectResponse
    {
        $request->session()->regenerate();
        try {
            $provider = Socialite::driver('google')->redirectUrl(route('account.google.callback'));
            if ($mode === 'delete') {
                $provider->with(['prompt' => 'select_account']);
            }
            $response = $provider->redirect();
            $request->session()->put('google_link_intent', [
                'mode' => $mode,
                'identity_id' => $identityId,
                'user_id' => $request->user()->id,
                'session' => hash('sha256', $request->session()->getId()),
                'state' => $request->session()->get('state'),
                'expires_at' => now()->addMinutes(5)->timestamp,
            ]);

            return $response;
        } catch (\Exception $e) {
            $request->session()->forget(['google_link_intent', 'state']);

            return $this->failed($mode === 'delete');
        }
    }

    public function callback(Request $request, GoogleIdentityService $identities): RedirectResponse
    {
        $intent = $request->session()->pull('google_link_intent');
        $deletion = is_array($intent) && ($intent['mode'] ?? null) === 'delete';
        try {
            if (! is_array($intent) || ! in_array($intent['mode'] ?? null, ['link', 'delete'], true)
                || ! $request->user()->fresh()?->is_active || ($intent['user_id'] ?? null) !== $request->user()->id
                || ($intent['expires_at'] ?? 0) <= now()->timestamp
                || ! hash_equals($intent['session'] ?? '', hash('sha256', $request->session()->getId()))
                || ! is_string($intent['state'] ?? null) || $intent['state'] === ''
                || ! is_string($request->input('state')) || ! hash_equals($intent['state'], $request->input('state'))
                || ! Cache::add('google-link-consumed:'.hash('sha256', $intent['state']), true, 600)) {
                throw new RuntimeException('Invalid linking intent.');
            }
            $googleUser = Socialite::driver('google')->redirectUrl(route('account.google.callback'))->user();
            if ($deletion) {
                app(GoogleDeletionReauthentication::class)->verify($request, $googleUser->getId(), $intent['identity_id'] ?? '');
            } else {
                [$subject] = $identities->evidence($googleUser);
                $identities->connect($request->user(), $subject);
            }
        } catch (\Exception $e) {
            $request->session()->forget(['state', GoogleDeletionReauthentication::KEY]);

            return $this->failed($deletion);
        }

        $request->session()->forget('state');

        return redirect()->route('account')->with('success', $deletion
            ? 'Google Login verified. You can now delete your account.' : 'Google Login added.');
    }

    private function failed(bool $deletion = false): RedirectResponse
    {
        return redirect()->route('account')->withErrors(['google' => $deletion ? 'Unable to verify Google Login for deletion. Try again from Account with your linked Google account.' : 'Unable to add Google Login. Sign in to Shrang and try again from Account.']);
    }
}
