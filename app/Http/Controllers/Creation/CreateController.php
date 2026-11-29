<?php

namespace App\Http\Controllers\Creation;

use App\Http\Controllers\Controller;
use App\Services\AdminSettingsService;
use App\Services\CreditService;
use App\Services\LyricsLanguageDetector;
use App\Services\ProductAnalytics;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CreateController extends Controller
{
    public function index(Request $request, AdminSettingsService $settings, CreditService $credits, LyricsLanguageDetector $detector, ProductAnalytics $analytics): View
    {
        $user = $request->user();
        $createV2 = $user->isAdmin() || $settings->createV2Enabled();
        $generationLanguages = ['ps', 'fa_af', 'fa_ir', 'ur', 'ar', 'hi', 'en'];
        $savedLanguage = $user->locale === 'fa' ? 'fa_af' : $user->locale;
        $interfaceLanguage = app()->getLocale() === 'fa' ? 'fa_af' : app()->getLocale();
        $defaultSongLanguage = in_array($savedLanguage, $generationLanguages, true)
            ? $savedLanguage
            : (in_array($interfaceLanguage, $generationLanguages, true) ? $interfaceLanguage : 'en');
        if ($createV2) {
            $analytics->capture('create_page_opened', (string) $user->id, 'create-page:'.(string) $request->session()->getId().':'.now()->format('Y-m-d-H'), now()->toIso8601String());
        }

        return view('pages.create.index', [
            'songCost' => $settings->creditCost('song'),
            'bedCost' => $settings->creditCost('bed'),
            'songSpendable' => $credits->spendableBalance($request->user()),
            'lyricsMax' => $settings->lyricsMaxChars(),
            'createV2' => $createV2,
            'defaultSongLanguage' => $defaultSongLanguage,
            'languageDetectorConfig' => $detector->clientConfig(),
        ]);
    }
}
