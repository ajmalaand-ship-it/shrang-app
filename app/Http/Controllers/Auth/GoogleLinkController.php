<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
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
        $request->session()->forget(['google_link_intent', 'state']);
        $request->validate(['current_password' => ['required', 'string', 'current_password:web']],
            ['current_password.current_password' => 'Unable to confirm your account.']);
        $request->session()->regenerate();
        try {
            $response = Socialite::driver('google')->redirectUrl(route('account.google.callback'))->redirect();
            $request->session()->put('google_link_intent', [
                'user_id' => $request->user()->id,
                'session' => hash('sha256', $request->session()->getId()),
                'state' => $request->session()->get('state'),
                'expires_at' => now()->addMinutes(5)->timestamp,
            ]);

            return $response;
        } catch (\Exception $e) {
            $request->session()->forget(['google_link_intent', 'state']);

            return $this->failed();
        }
    }

    public function callback(Request $request, GoogleIdentityService $identities): RedirectResponse
    {
        $intent = $request->session()->pull('google_link_intent');
        try {
            if (! is_array($intent) || ($intent['user_id'] ?? null) !== $request->user()->id
                || ($intent['expires_at'] ?? 0) <= now()->timestamp
                || ! hash_equals($intent['session'] ?? '', hash('sha256', $request->session()->getId()))
                || ! is_string($intent['state'] ?? null) || $intent['state'] === ''
                || ! is_string($request->input('state')) || ! hash_equals($intent['state'], $request->input('state'))
                || ! Cache::add('google-link-consumed:'.hash('sha256', $intent['state']), true, 600)) {
                throw new RuntimeException('Invalid linking intent.');
            }
            $googleUser = Socialite::driver('google')->redirectUrl(route('account.google.callback'))->user();
            [$subject] = $identities->evidence($googleUser);
            $identities->connect($request->user(), $subject);
        } catch (\Exception $e) {
            $request->session()->forget('state');

            return $this->failed();
        }

        return redirect()->route('account')->with('success', 'Google Login added.');
    }

    private function failed(): RedirectResponse
    {
        return redirect()->route('account')->withErrors(['google' => 'Unable to add Google Login. Sign in to Shrang and try again from Account.']);
    }
}
