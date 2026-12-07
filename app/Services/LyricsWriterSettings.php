<?php

namespace App\Services;

final class LyricsWriterSettings
{
    public const MODEL = 'gemini-3.1-pro-preview';
    public const BACKUP = 'gemini-flash-latest';
    public const MODEL_KEY = 'lyrics_writer_model';
    public const PASHTO_NOTES = 'Use rhyme and radif, natural Pashto words without translated phrasing, and landay or charbeta forms where they fit.';

    public function __construct(private readonly AdminSettingsService $settings) {}

    public function model(): string
    {
        // The legacy setting is also used for reel alignment. Writer saves use their own key.
        return (string) ($this->settings->get(self::MODEL_KEY) ?? $this->settings->get('lyrics_model', self::MODEL));
    }

    public function verifyModel(string $model): void
    {
        if ($this->settings->get(self::MODEL_KEY) === $model) {
            return;
        }

        $started = microtime(true);
        try {
            $result = app(\App\Services\AI\LyricsProviderInterface::class)
                ->write('This is a model availability check. Reply with exactly OK.', $model, 15);
        } catch (\Throwable) {
            $result = ['status' => 'error', 'error_code' => 'provider_unavailable'];
        }
        \Illuminate\Support\Facades\Log::info('Lyrics writer model check', [
            'model' => $model, 'http_status' => $result['http_status'] ?? null,
            'finish_reason' => $result['finish_reason'] ?? null,
            'seconds' => round(microtime(true) - $started, 3), 'backup_used' => false,
            'error_code' => $result['error_code'] ?? null,
        ]);

        if (($result['status'] ?? null) !== 'success'
            || ! preg_match('/^OK[.!]?$/iD', trim((string) ($result['text'] ?? '')))) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'lyrics_model' => __('create_smart.model_check_failed'),
            ]);
        }
    }

    public function forLanguage(string $language): array
    {
        $language = $language === 'fa' ? 'fa_af' : $language;
        $stored = $this->settings->get('writer_language_guidance_'.$language, []);

        return $stored + ['notes' => $language === 'ps' ? self::PASHTO_NOTES : '', 'examples' => ''];
    }
}
