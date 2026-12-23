<?php

namespace App\Http\Controllers\Creation;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\CreditService;
use App\Services\LyricsLanguageDetector;
use App\Services\LanguageService;
use App\Services\SignupBonusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
                'bonusNotice' => $this->withheldBonusNotice($user),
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

    private function withheldBonusNotice(User $user): ?string
    {
        $status = $user->signup_bonus_status;
        if (!$user->hasVerifiedEmail() || !in_array($status, ['blocked_email', 'blocked_ip'], true)) {
            return null;
        }

        // Use the same account-level notice receipt as FullSongNotice, across sessions and tabs.
        return DB::transaction(function () use ($user, $status) {
            $current = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($current->signup_bonus_status !== $status || AuditLog::where('action', 'signup_bonus.withheld_notice')
                ->where('target_type', 'user')->where('target_id', $user->id)->exists()) {
                return null;
            }

            AuditLog::create([
                'actor_type' => 'system', 'action' => 'signup_bonus.withheld_notice',
                'target_type' => 'user', 'target_id' => $user->id, 'created_at' => now(),
            ]);

            return app(SignupBonusService::class)->message($status, $current);
        });
    }

    public static function initialLanguage(?string $lastSongLanguage, string $interfaceDefault): string
    {
        $last = $lastSongLanguage === 'fa' ? 'fa_af' : $lastSongLanguage;

        return in_array($last, LanguageService::GENERATION, true) ? $last : $interfaceDefault;
    }
}
