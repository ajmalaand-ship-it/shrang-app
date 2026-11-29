<?php

namespace App\Http\Controllers\Creation;

use App\Http\Controllers\Controller;
use App\Models\Clip;
use App\Jobs\GenerateSongJob;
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
        $defaultSongLanguage = match (app()->getLocale()) {
            'ps' => 'ps',
            'fa' => 'fa_af',
            default => 'en',
        };
        $suggestedLanguages = [];
        if ($createV2) {
            $recentLanguages = Clip::query()->where('user_id', $user->id)->where('status', 'ready')
                ->whereHas('generationJobs', fn ($query) => $query->where('job_class', GenerateSongJob::class)->where('status', 'done'))
                ->orderByDesc('created_at')->orderByDesc('id')->limit(40)->pluck('language')
                ->map(fn ($code) => $code === 'fa' ? 'fa_af' : $code)->countBy()->sortDesc()->keys()->all();
            $visible = ['ps', 'en', 'fa_af', 'fa_ir', 'ur', 'ar', 'hi', 'de', 'es', 'fr', 'pt', 'ja', 'ko'];
            $suggestedLanguages = array_slice(array_values(array_unique(array_filter(
                [$defaultSongLanguage, ...$recentLanguages, 'ps', 'fa_af', 'ur', 'en'],
                fn ($code) => in_array($code, $visible, true),
            ))), 0, 4);
            $analytics->capture('create_page_opened', (string) $user->id, 'create-page:'.(string) $request->session()->getId().':'.now()->format('Y-m-d-H'), now()->toIso8601String());
        }

        return view('pages.create.index', [
            'suggestedLanguages' => $suggestedLanguages,
            'songCost' => $settings->creditCost('song'),
            'songLengthCosts' => array_combine(array_keys(AdminSettingsService::SONG_LENGTH_COSTS), array_map(fn ($seconds) => $settings->songCreditCost($seconds), array_keys(AdminSettingsService::SONG_LENGTH_COSTS))),
            'bedCost' => $settings->creditCost('bed'),
            'songSpendable' => $credits->spendableBalance($request->user()),
            'lyricsMax' => $settings->lyricsMaxChars(),
            'createV2' => $createV2,
            'defaultSongLanguage' => $defaultSongLanguage,
            'languageDetectorConfig' => $detector->clientConfig(),
        ]);
    }
}
