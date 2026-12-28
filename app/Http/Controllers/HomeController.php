<?php

namespace App\Http\Controllers;

use App\Models\CreditPackage;
use App\Models\CreditTransaction;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\CreditService;
use App\Services\HomepageContent;
use App\Services\LanguageService;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(HomepageContent $content, LanguageService $languages): View
    {
        $locale = app()->getLocale();
        $locales = $languages->interfaceLocales();

        return view('welcome', [
            ...$content->homepage(config('interface.locales.'.app()->getLocale().'.song_default', 'en')),
            'latestSongs' => app(\App\Services\PublicSongIndex::class)->links(config('interface.locales.'.app()->getLocale().'.song_default', 'en')),
            'isHomepage' => true,
            'showFreeSong' => $this->showFreeSong(auth()->user()),
            'homeLanguages' => [$locale => config('interface.locales.'.$locale)] + $locales,
            'packages' => CreditPackage::activePacks(),
        ]);
    }

    private function showFreeSong(?User $user): bool
    {
        if (! $user) {
            return true;
        }
        if (! $user->is_active || $user->deletion_started_at || $user->signup_bonus_status !== 'granted') {
            return false;
        }

        // Later purchases cannot replenish the original offer.
        $ledger = CreditTransaction::where('user_id', $user->id);
        if ((clone $ledger)->where('type', 'debit')->where('reason', 'song_generation')->exists()) {
            return false;
        }
        $grant = (clone $ledger)->where('type', 'credit')->where('reason', 'signup_bonus')->sum('amount');
        $remaining = $grant - $ledger->where('type', 'debit')->sum('amount');
        $available = app(CreditService::class)->spendableBalance($user);
        $held = max(0, $user->credit_balance - $available);

        return min($available, $remaining - $held) >= app(AdminSettingsService::class)->songCreditCost(180);
    }
}
