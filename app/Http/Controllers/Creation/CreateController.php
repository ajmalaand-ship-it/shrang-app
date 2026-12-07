<?php

namespace App\Http\Controllers\Creation;

use App\Http\Controllers\Controller;
use App\Services\AdminSettingsService;
use App\Services\CreditService;
use App\Services\LyricsLanguageDetector;
use App\Services\LanguageService;
use App\Services\ProductAnalytics;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CreateController extends Controller
{
    public function index(Request $request, AdminSettingsService $settings, CreditService $credits, LyricsLanguageDetector $detector, ProductAnalytics $analytics): View
    {
        $user = $request->user();
        $createV2 = $user->isAdmin() || $settings->createV2Enabled();
        $defaultSongLanguage = match (app()->getLocale()) {
            'ps', 'ur', 'ar', 'hi' => app()->getLocale(),
            'fa' => 'fa_af',
            default => 'en',
        };
        $requestedLanguage = $request->query('lang');
        $prefilledSongLanguage = is_string($requestedLanguage) && in_array($requestedLanguage, LanguageService::GENERATION, true)
            ? $requestedLanguage
            : null;
        $defaultSongLanguage = $prefilledSongLanguage ?? $defaultSongLanguage;
        if ($createV2) {
            $analytics->capture('create_page_opened', (string) $user->id, 'create-page:'.(string) $request->session()->getId().':'.now()->format('Y-m-d-H'), now()->toIso8601String());
        }

        return view('pages.create.index', [
            'legacySongCosts' => app(\App\Services\PricingService::class)->legacySongPrices(),
            'songCost' => $settings->songCreditCost(\App\Services\AI\LyriaModeResolver::song($settings->get('lyria_song_mode'),$defaultSongLanguage,null)['duration_seconds']),
            'songLengthCosts' => array_combine(array_keys(AdminSettingsService::SONG_LENGTH_COSTS), array_map(fn ($seconds) => $settings->songCreditCost($seconds), array_keys(AdminSettingsService::SONG_LENGTH_COSTS))),
            'bedCost' => $settings->creditCost('bed'),
            'songSpendable' => $credits->spendableBalance($request->user()),
            'autoCoverEnabled' => $settings->autoCoverEnabled(),
            'lyricsMax' => $settings->lyricsMaxChars(),
            'createV2' => $createV2,
            'defaultSongLanguage' => $defaultSongLanguage,
            'prefilledSongLanguage' => $prefilledSongLanguage,
            'languageDetectorConfig' => $detector->clientConfig(),
        ]);
    }
}
