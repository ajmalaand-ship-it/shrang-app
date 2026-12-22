<?php

namespace App\Http\Controllers\Creation;

use App\Http\Controllers\Controller;
use App\Services\AdminSettingsService;
use App\Services\CreditService;
use App\Services\LyricsLanguageDetector;
use App\Services\LanguageService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CreateController extends Controller
{
    public function index(Request $request, AdminSettingsService $settings, CreditService $credits, LyricsLanguageDetector $detector): View
    {
        $user = $request->user();
        $balance = $credits->spendableBalance($user);
        $createV2 = $request->query('mode') === 'bed' || $user->isAdmin() || $settings->createV2Enabled() || $request->session()->getOldInput('_studio_reuse') === true;
        $lastSongLanguage = $createV2 ? $user->lastSongLanguage() : null;
        $profile = LanguageService::interfaceProfile();
        $defaultSongLanguage = $user->song_language ?? $profile['song_default'] ?? 'en';
        $requestedLanguage = $request->query('lang');
        $prefilledSongLanguage = is_string($requestedLanguage) && in_array($requestedLanguage, LanguageService::GENERATION, true)
            ? $requestedLanguage
            : null;
        $defaultSongLanguage = $prefilledSongLanguage ?? $defaultSongLanguage;

        $requestedStyle = $request->query('style');
        $prefilledStyle = $prefilledSongLanguage && is_string($requestedStyle)
            && (isset(\App\Services\StyleGuide::options($prefilledSongLanguage)[$requestedStyle])
                || ($requestedStyle === 'recitation' && \App\Services\PromptService::canRecite($user, $prefilledSongLanguage)))
            ? $requestedStyle : null;

        if ($balance < $credits->minimumSongCost()
            || ($request->query('mode') === 'bed' && $balance < $settings->creditCost('bed'))) {
            return view('pages.create.shortage', [
                'defaultSongLanguage' => $defaultSongLanguage,
                'prefilledStyle' => $prefilledStyle,
                'songSpendable' => $balance,
            ]);
        }

        return view('pages.create.index', [
            'prefilledStyle' => $prefilledStyle,
            'legacySongCosts' => app(\App\Services\PricingService::class)->legacySongPrices(),
            'songCost' => $settings->songCreditCost(\App\Services\AI\LyriaModeResolver::song($settings->get('lyria_song_mode'),$defaultSongLanguage,null)['duration_seconds']),
            'songLengthCosts' => array_combine(array_keys(AdminSettingsService::SONG_LENGTH_COSTS), array_map(fn ($seconds) => $settings->songCreditCost($seconds), array_keys(AdminSettingsService::SONG_LENGTH_COSTS))),
            'bedCost' => $settings->creditCost('bed'),
            'songSpendable' => $balance,
            'autoCoverEnabled' => $settings->autoCoverEnabled(),
            'lyricsMax' => $settings->lyricsMaxChars(),
            'createV2' => $createV2,
            'lastSongLanguage' => $lastSongLanguage,
            'defaultSongLanguage' => $prefilledSongLanguage ?? $user->song_language ?? self::initialLanguage($lastSongLanguage, $defaultSongLanguage),
            'prefilledSongLanguage' => $prefilledSongLanguage,
            'languageDetectorConfig' => $detector->clientConfig(),
        ]);
    }

    public static function initialLanguage(?string $lastSongLanguage, string $interfaceDefault): string
    {
        $last = $lastSongLanguage === 'fa' ? 'fa_af' : $lastSongLanguage;

        return in_array($last, LanguageService::GENERATION, true) ? $last : $interfaceDefault;
    }
}
