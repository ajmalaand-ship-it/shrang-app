<?php

namespace App\Services;

final class GenerationErrorCatalog
{
    /** @return array<string, array{string, string, string}> */
    public const MESSAGES = [
        'provider_rejected' => ['The music AI refused these lyrics. This happens when they look like a known song or contain restricted words. Change some words and try again.', 'Provider content filter rejected the request.', 'A content rule blocks the request'],
        'provider_blocked_other' => ['This request was declined. Change your choices and try again.', 'Provider declined the request without a specific content reason.', 'The service declines the request'],
        'provider_rate_limited' => ['We\'re busy right now. Wait a moment and try again.', 'Provider rate limit or capacity limit reached.', 'Too many requests arrive at once'],
        'timeout' => ['This took too long. Please try again.', 'Generation or provider request timed out.', 'The job or service takes too long'],
        'provider_network' => ['We lost the connection. Please try again.', 'Provider connection failed.', 'The connection to the service fails'],
        'provider_500' => ['Something went wrong on our side. Please try again.', 'Provider returned a server error.', 'The service reports a server error'],
        'provider_unavailable' => ['Song making is paused for a moment. Please try again in a few minutes.', 'The AI service was unavailable.', 'The service cannot complete the request'],
        'provider_credentials_unavailable' => ['Song making is paused for a moment. Please try again in a few minutes.', 'Provider authentication or credentials failed.', 'The service rejects our sign-in'],
        'no_audio' => ['The music didn\'t come out right. Please try again.', 'Provider response contained no valid audio.', 'Song or Bed Music returns no playable sound'],
        'no_image' => ['We didn\'t get a cover image. Please try again.', 'Provider response contained no valid image.', 'Cover generation returns no usable image'],
        'invalid_lyrics' => ['We couldn\'t write usable lyrics. Change your idea and try again.', 'Lyrics were empty or did not pass output validation.', 'Written lyrics are missing or cannot be used'],
        'lyrics_disabled' => ['We can\'t write lyrics for this request. Enter your own words.', 'Lyrics writing is disabled or the model is unavailable for this request.', 'Lyrics writing is turned off or unavailable'],
        'lyrics_busy' => ['We\'re already writing lyrics for you. Wait for them to finish.', 'An existing lyrics-writing request holds the account lock.', 'Lyrics writing is already running for this account'],
        'storage_error' => ['We couldn\'t save your result. Please try again.', 'Temporary or durable storage could not be read or written.', 'A file cannot be read or saved'],
        'missing_media' => ['This reel is missing sound or artwork. Check your clip and try again.', 'Required source audio or artwork was missing.', 'A reel needs a missing sound file or image'],
        'invalid_input' => ['Something is missing from your request. Check your choices and try again.', 'Required generation input is absent or invalid.', 'The request is missing something it needs'],
        'render_failed' => ['We couldn\'t finish your reel. Please try again.', 'The reel renderer failed or produced invalid media.', 'The reel cannot be made or played'],
        'alignment_failed' => ['We couldn\'t match the words to the music. Try again or pick a reel without timed words.', 'The lyric timing service returned no usable alignment.', 'Words cannot be matched to the music'],
        'queue_failed' => ['We couldn\'t finish making this. Please try again.', 'The queue could not dispatch, retain or finish this job.', 'A job fails to start or stops before finishing'],
        'billing_insufficient_credits' => ['You don\'t have enough credits. Check your balance and try again.', 'Generation had insufficient credit balance.', 'The account has too few credits'],
        'billing_reservation_error' => ['We couldn\'t check your credits. Check your balance before trying again.', 'Credit reservation could not be verified.', 'The credit hold cannot be verified'],
        'unexpected_error' => ['Something went wrong on our side. Please try again.', 'An unexpected generation error occurred. Check application diagnostics.', 'Something unexpected stops the request'],
    ];

    public const OUTPUT_MESSAGES = [
        'cover' => [
            'provider_rejected' => 'The cover was refused. Change your description and try again.',
            'provider_unavailable' => 'Cover making is paused for a moment. Please try again in a few minutes.',
            'provider_credentials_unavailable' => 'Cover making is paused for a moment. Please try again in a few minutes.',
            'no_audio' => 'The cover could not use the sound from this clip. Check the clip and try again.',
        ],
        'reel' => [
            'provider_rejected' => 'The reel was refused. Change your content and try again.',
            'provider_unavailable' => 'Reel making is paused for a moment. Please try again in a few minutes.',
            'provider_credentials_unavailable' => 'Reel making is paused for a moment. Please try again in a few minutes.',
            'no_audio' => 'The reel could not use the sound from this clip. Check the clip and try again.',
        ],
        'lyrics' => [
            'provider_rejected' => 'We could not write lyrics from this idea. Change some words and try again.',
            'provider_unavailable' => 'Lyrics writing is paused for a moment. Please try again in a few minutes.',
            'provider_credentials_unavailable' => 'Lyrics writing is paused for a moment. Please try again in a few minutes.',
        ],
    ];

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

        return self::OUTPUT_MESSAGES[$output][$code] ?? self::MESSAGES[$code][0];
    }

    public static function helpUrl(?string $code, ?string $output = null): string
    {
        return route('help.error', ['key' => self::code($code)] + ($output === 'cover' ? ['output' => $output] : []));
    }

    public static function admin(?string $code): string
    {
        return self::MESSAGES[self::code($code)][1];
    }
}
