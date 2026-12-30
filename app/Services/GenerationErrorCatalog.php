<?php

namespace App\Services;

final class GenerationErrorCatalog
{
    /** @return array<string, array{string, string, string}> */
    public const MESSAGES = [
        'known_work' => ['known_work.message', 'Known work refused', 'The music service recognizes a published work and returns no song'],
        'provider_rejected' => ['ui.errors.error_provider_rejected', 'Provider content filter rejected the request.', 'A content rule blocks the request'],
        'provider_blocked_other' => ['ui.errors.error_provider_blocked_other', 'Provider declined the request without a specific content reason.', 'The service declines the request'],
        'provider_rate_limited' => ['ui.errors.error_provider_rate_limited', 'Provider rate limit or capacity limit reached.', 'Too many requests arrive at once'],
        'timeout' => ['ui.errors.error_timeout', 'Generation or provider request timed out.', 'The job or service takes too long'],
        'provider_network' => ['ui.errors.error_provider_network', 'Provider connection failed.', 'The connection to the service fails'],
        'provider_500' => ['ui.errors.error_provider_500', 'Provider returned a server error.', 'The service reports a server error'],
        'provider_unavailable' => ['ui.errors.error_provider_unavailable', 'The AI service was unavailable.', 'The service cannot complete the request'],
        'provider_credentials_unavailable' => ['ui.errors.error_provider_credentials_unavailable', 'Provider authentication or credentials failed.', 'The service rejects our sign-in'],
        'no_audio' => ['ui.errors.error_no_audio', 'Provider response contained no valid audio.', 'Song or Bed Music returns no playable sound'],
        'no_image' => ['ui.errors.error_no_image', 'Provider response contained no valid image.', 'Cover generation returns no usable image'],
        'invalid_lyrics' => ['ui.errors.error_invalid_lyrics', 'Lyrics were empty or did not pass output validation.', 'Written lyrics are missing or cannot be used'],
        'lyrics_disabled' => ['ui.errors.error_lyrics_disabled', 'Lyrics writing is disabled or the model is unavailable for this request.', 'Lyrics writing is turned off or unavailable'],
        'lyrics_busy' => ['ui.errors.error_lyrics_busy', 'An existing lyrics-writing request holds the account lock.', 'Lyrics writing is already running for this account'],
        'storage_error' => ['ui.errors.error_storage_error', 'Temporary or durable storage could not be read or written.', 'A file cannot be read or saved'],
        'missing_media' => ['ui.errors.error_missing_media', 'Required source audio or artwork was missing.', 'A reel needs a missing sound file or image'],
        'invalid_input' => ['ui.errors.error_invalid_input', 'Required generation input is absent or invalid.', 'The request is missing something it needs'],
        'render_failed' => ['ui.errors.error_render_failed', 'The reel renderer failed or produced invalid media.', 'The reel cannot be made or played'],
        'incompatible_interaction' => ['studio_change.incompatible', 'The source interaction is unavailable or incompatible.', 'Direct editing is unavailable for this version'],
        'alignment_failed' => ['ui.errors.error_alignment_failed', 'The lyric timing service returned no usable alignment.', 'Words cannot be matched to the music'],
        'queue_failed' => ['ui.errors.error_queue_failed', 'The queue could not dispatch, retain or finish this job.', 'A job fails to start or stops before finishing'],
        'billing_insufficient_credits' => ['ui.errors.error_billing_insufficient_credits', 'Generation had insufficient credit balance.', 'The account has too few credits'],
        'billing_reservation_error' => ['ui.errors.error_billing_reservation_error', 'Credit reservation could not be verified.', 'The credit hold cannot be verified'],
        'unexpected_error' => ['ui.errors.error_unexpected_error', 'An unexpected generation error occurred. Check application diagnostics.', 'Something unexpected stops the request'],
    ];

    public const OUTPUT_MESSAGES = [
        'cover' => [
            'provider_rejected' => 'ui.errors.error_cover_provider_rejected',
            'provider_unavailable' => 'ui.errors.error_cover_provider_unavailable',
            'provider_credentials_unavailable' => 'ui.errors.error_cover_provider_credentials_unavailable',
            'no_audio' => 'ui.errors.error_cover_no_audio',
        ],
        'reel' => [
            'provider_rejected' => 'ui.errors.error_reel_provider_rejected',
            'provider_unavailable' => 'ui.errors.error_reel_provider_unavailable',
            'provider_credentials_unavailable' => 'ui.errors.error_reel_provider_credentials_unavailable',
            'no_audio' => 'ui.errors.error_reel_no_audio',
        ],
        'lyrics' => [
            'provider_rejected' => 'ui.errors.error_lyrics_provider_rejected',
            'provider_unavailable' => 'ui.errors.error_lyrics_provider_unavailable',
            'provider_credentials_unavailable' => 'ui.errors.error_lyrics_provider_credentials_unavailable',
        ],
    ];

    // Older song jobs stored a diagnostic code or the filter message itself.
    public static function jobEvidence(\App\Models\GenerationJob $job): ?string
    {
        $error = $job->error_message;
        if ($job->job_class === \App\Jobs\GenerateSongJob::class
            && ($error === 'recitation_copyright' || str_contains(strtolower((string) $error), 'existing copyrighted'))) {
            return 'known_work';
        }

        return $error;
    }

    public static function code(?string $code): string
    {
        return match ($code) {
            'prohibited_content', 'recitation_copyright' => 'provider_rejected',
            'rate_limited' => 'provider_rate_limited',
            'storage_failure' => 'storage_error',
            'generation_lifecycle_failure', 'worker_killed', 'redis_unavailable',
            'queue_dispatch_failed', 'stale_generation_abandoned', 'overdue_generation_abandoned',
            'lost_pending_generation' => 'queue_failed',
            'validation_failure' => 'invalid_input',
            'media_processing_failure' => 'render_failed',
            'alignment_input_unavailable', 'alignment_incomplete', 'alignment_no_matches',
            'alignment_invalid_intervals', 'alignment_invalid_json' => 'alignment_failed',
            default => isset(self::MESSAGES[$code]) ? $code : 'unexpected_error',
        };
    }

    public static function retryable(string $code): bool
    {
        return in_array(self::code($code), ['provider_rate_limited', 'provider_network', 'provider_500', 'timeout', 'storage_error'], true);
    }

    public static function user(?string $code, ?string $output = null): string
    {
        $code = self::code($code);

        return __(self::OUTPUT_MESSAGES[$output][$code] ?? self::MESSAGES[$code][0]);
    }

    public static function helpUrl(?string $code, ?string $output = null): string
    {
        return InterfaceLinks::route('help.error', ['key' => self::code($code)] + ($output === 'cover' ? ['output' => $output] : []));
    }

    public static function admin(?string $code): string
    {
        return self::MESSAGES[self::code($code)][1];
    }
}
