<?php

namespace App\Services\AI;

use App\Models\MusicLabSong;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class MusicLabFailure
{
    // Providers may echo credentials or lyrics. Keep only content-free codes
    // and complete diagnostic phrases, never a response body or exception text.
    public static function provider(?Response $response): array
    {
        $status = $response?->status();
        $detail = $response?->json('detail') ?? $response?->json('error') ?? [];
        if (is_array($detail) && isset($detail[0])) {
            $detail = $detail[0];
        }
        $location = $detail['loc'] ?? null;
        $field = null;
        if (is_array($location) && count($location) <= 8 && collect($location)->every(
            fn ($part) => is_int($part) || in_array($part, [
                'body', 'composition_plan', 'chunks', 'text', 'duration_ms', 'positive_styles',
                'negative_styles', 'context_adherence', 'model_id',
            ], true)
        )) {
            $field = implode('.', $location);
        }
        $raw = $detail['status'] ?? $detail['code'] ?? $detail['type'] ?? $response?->json('code');
        $code = is_string($raw) && in_array(strtolower($raw), [
            'invalid_api_key', 'missing_permissions', 'unauthorized', 'forbidden', 'quota_exceeded',
            'insufficient_credits', 'rate_limit_exceeded', 'rate_limited', 'too_many_concurrent_requests',
            'system_busy', 'internal_error', 'server_error', 'service_unavailable', 'timeout',
            'bad_request', 'invalid_request', 'invalid_input', 'invalid_prompt', 'invalid_lyrics',
            'invalid_composition_plan', 'invalid_duration', 'invalid_chunk_duration', 'validation_error',
            'unprocessable_entity', 'value_error', 'missing', 'string_too_long', 'less_than_equal',
            'greater_than_equal', 'copyright', 'copyright_infringement', 'copyright_violation',
            'content_filter', 'content_policy_violation', 'content_moderation', 'moderation_failed',
            'blocked', 'blocked_prompt', 'prohibited_content', 'restricted_content', 'safety_violation',
            'bad_prompt', 'bad_lyrics', 'bad_composition_plan', 'generation_failed',
        ], true) ? $raw : null;
        $message = is_string($detail) ? $detail : ($detail['message'] ?? $detail['msg'] ?? $response?->json('message'));
        $safe = is_string($message) && strlen($message) <= 240 && preg_match(
            '/\A(?:(?:the |your |this )?(?:request |prompt |lyrics |content |input )?(?:was |has been |is )?' .
            '(?:blocked|rejected|flagged)(?: due to (?:a )?(?:copyright|content policy|safety|moderation)(?: violation| reasons)?)?' .
            '|(?:invalid|unsupported|missing) (?:api key|composition plan|chunk duration|duration|model|input|request|text|prompt)' .
            '|(?:chunk \d+ )?(?:duration(?:_ms)?|text length) must be between \d+ and \d+(?: ms| seconds| characters)?' .
            '|(?:too many (?:concurrent )?requests|rate limit exceeded|quota exceeded|insufficient credits|internal server error|service unavailable|field required|request timed out)' .
            ')(?:[.!] Please try again later)?[.!]?\z/i',
            $message
        );
        $reason = match (true) {
            !$response => 'transport',
            $status === 429 || preg_match('/rate_limit|concurrent/i', $code ?? '') => 'rate',
            preg_match('/quota|insufficient_credits/i', $code ?? '') === 1 => 'quota',
            preg_match('/copyright|moderation|prohibited|blocked|restricted|policy|safety|content_filter/i', $code ?? '') === 1 => 'policy',
            in_array($code, ['bad_prompt', 'bad_lyrics', 'bad_composition_plan'], true) => 'policy',
            in_array($status, [401, 403], true) => 'access',
            in_array($status, [400, 422], true) => 'invalid',
            $status >= 500 => 'service',
            $response->successful() => 'audio',
            default => 'provider',
        };

        return [
            'withheld' => ($raw !== null && !$code) || ($message !== null && !$safe),
            'reason' => $reason,
            'fields' => array_filter([
                'HTTP' => $status, 'code' => $code, 'field' => $field, 'message' => $safe ? $message : null,
            ]),
        ];
    }

    public static function record(MusicLabSong $song, array $failure): void
    {
        try {
            Storage::disk(config('media.private_disk'))->put(
                'admin/music-lab/'.$song->id.'.failure', Crypt::encrypt($failure), 'private'
            );
        } catch (Throwable) {
            // A diagnostic write must never interrupt the final failure state.
        }
    }

    public static function forSong(MusicLabSong $song): array
    {
        try {
            $saved = Storage::disk(config('media.private_disk'))->get('admin/music-lab/'.$song->id.'.failure');
            if ($saved) {
                return Crypt::decrypt($saved);
            }
        } catch (Throwable) {
            // Historical tests and unavailable diagnostics have no readable file.
        }
        $unknown = DB::table('ai_usage_logs')->where('provider_exposure_key', $song->exposure_key)
            ->where('error_code', 'unknown_failure')->exists();

        return ['reason' => $song->status === 'refused' ? 'policy' : 'unavailable',
            'fields' => $unknown ? ['Shrang' => 'unknown_failure'] : []];
    }
}
