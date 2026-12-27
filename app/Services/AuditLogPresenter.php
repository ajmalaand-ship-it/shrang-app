<?php

namespace App\Services;

use App\Models\AuditLog;

final class AuditLogPresenter
{
    private const ACTIONS = [
        'credit.manual_adjustment',
        'credit_package.created', 'credit_package.updated', 'credit_package.activated', 'credit_package.deactivated', 'credit_package.deleted',
        'moderation.review_started', 'moderation.report_dismissed', 'moderation.clip_hidden', 'moderation.clip_restored',
        'payment.full_refund_requested', 'payment.full_refund_request_failed',
    ];

    public function present(AuditLog $log): array
    {
        if (in_array($log->action, ['ai.settings.updated', 'lyrics.settings.updated', 'cover.settings.updated'], true)) {
            $changes = [];
            $keys = array_flip([
                StudioAccess::KEY, SongControls::KEY, AdminSettingsService::CREATE_STEPS, AdminSettingsService::CREATE_V2_KEY, 'lyrics_max_chars', OwnerSongs::CREATE, OwnerSongs::FIX, AI\LyriaModeResolver::PASHTO_FOUR,
                AdminSettingsService::LYRIC_WORD_LIMITS, AdminSettingsService::SONG_LANGUAGE_SUPPORT,
                AdminSettingsService::THREE_MINUTE_LANGUAGES, AdminSettingsService::RECITATION_PUBLIC,
                AdminSettingsService::NEW_VOICE_CHOICES, AdminSettingsService::SHORT_SONG_INTRO,
                'music_provider_preferences', 'lyria_song_mode', 'lyria_bed_mode', 'auto_cover_enabled',
                'cover_model', 'lyrics_topic_max_chars', 'lyrics_diacritics_languages', 'lyrics_enabled',
                'lyrics_provider', 'lyrics_model', 'lyrics_rate_limit_per_hour', 'lyrics_provider_overrides',
                ...array_map(fn ($s) => 'lyrics_timeout_'.$s, array_keys(AdminSettingsService::LYRICS_TIMEOUTS)),
            ]);
            $before = \Illuminate\Support\Arr::dot(array_intersect_key($log->before ?? [], $keys));
            $after = \Illuminate\Support\Arr::dot(array_intersect_key($log->after ?? [], $keys));
            $display = static fn ($value) => is_array($value) || $value === null ? null
                : (is_bool($value) ? (string) (int) $value : (string) $value);
            foreach (array_keys($before + $after) as $field) {
                $old = $display($before[$field] ?? null);
                $new = $display($after[$field] ?? null);
                if ($old !== $new) {
                    $changes[] = $this->change(str_replace('_', ' ', $field), $this->bounded($old ?? '—'), $this->bounded($new ?? '—'));
                }
            }
            return ['target' => str_replace('_', ' ', (string) $log->target_type), 'changes' => $changes];
        }

        if ($log->target_type === 'pashto_pronunciation' && str_starts_with($log->action, 'pashto_pronunciation.')) {
            return $this->pashto($log);
        }

        if (! in_array($log->action, self::ACTIONS, true)) {
            return ['target' => null, 'changes' => []];
        }

        return match (true) {
            $log->action === 'credit.manual_adjustment' => $this->manualCredit($log),
            str_starts_with($log->action, 'credit_package.') => $this->package($log),
            str_starts_with($log->action, 'moderation.') => $this->moderation($log),
            str_starts_with($log->action, 'payment.full_refund_') => $this->refund($log),
        };
    }

    private function pashto(AuditLog $log): array
    {
        $section = explode('.', $log->action)[1];
        $before = $this->pashtoValues($section, $log->before['value'] ?? []);
        $after = $this->pashtoValues($section, $log->after['value'] ?? []);
        $changes = [];
        foreach (array_keys($before + $after) as $label) {
            $old = $before[$label] ?? null;
            $new = $after[$label] ?? null;
            if ($old !== $new) {
                $changes[] = ['label' => $label, 'before' => $old ?? '—', 'after' => $new ?? '—'];
            }
        }

        return [
            'actor' => $log->after['admin_name'] ?? $log->actor?->name,
            'action' => ucfirst($log->after['summary'] ?? 'Saved pronunciation settings'),
            'target' => 'Pashto pronunciation',
            'changes' => $changes ?: ['Values unchanged'],
        ];
    }

    private function pashtoValues(string $section, array $value): array
    {
        return match ($section) {
            'rule' => [
                'State' => $this->onOff($value['enabled'] ?? null),
                'Rule text' => $value['text'] ?? null,
                'Example' => $value['example'] ?? null,
            ],
            'word' => [
                'Word' => $value['typed_word'] ?? $value['word'] ?? null,
                'With harakat' => $value['marked'] ?? null,
                'Sing it as' => $value['sing_as'] ?? null,
                'Source' => isset($value['source']) ? ucfirst($value['source']) : null,
            ],
            'settings' => [
                '30 seconds' => $this->onOff($value['lengths'][30] ?? null),
                '60 seconds' => $this->onOff($value['lengths'][60] ?? null),
                '3 minutes' => $this->onOff($value['lengths'][180] ?? null),
                'Way of singing' => isset($value['letters']) ? ucfirst($value['letters']) : null,
            ],
            'letters' => array_map(fn (array $row) => implode(' · ', [
                'Eastern '.($row['eastern'] ?? 'keep'),
                'Kandahari '.($row['kandahari'] ?? 'keep'),
                $this->onOff($row['enabled']),
                $row['note'] ?? 'No sound note',
            ]), array_column($value, null, 'letter')),
            default => [],
        };
    }

    private function onOff(?bool $enabled): ?string
    {
        return $enabled === null ? null : ($enabled ? 'On' : 'Off');
    }

    private function manualCredit(AuditLog $log): array
    {
        $before = $log->before ?? [];
        $after = $log->after ?? [];

        return ['target' => $this->target('Credit transaction', $log), 'changes' => array_values(array_filter([
            $this->change('Balance', $before['balance'] ?? null, $after['balance'] ?? null),
            isset($after['action'], $after['amount']) ? ucfirst((string) $after['action']).' '.abs((int) $after['amount']).' credits' : null,
            isset($after['reason']) ? 'Reason: '.$this->bounded($after['reason']) : null,
            isset($after['user_id']) ? 'User: '.$this->reference($after['user_id']) : null,
        ]))];
    }

    private function package(AuditLog $log): array
    {
        $before = $log->before ?? [];
        $after = $log->after ?? [];
        $changes = [];
        foreach (['name' => 'Name', 'credits' => 'Credits', 'price_cents' => 'Price', 'currency' => 'Currency', 'is_active' => 'Status', 'sort_order' => 'Sort order'] as $key => $label) {
            $old = $this->packageValue($key, $before[$key] ?? null);
            $new = $this->packageValue($key, $after[$key] ?? null);
            if ($old !== null || $new !== null) {
                $changes[] = $this->change($label, $old, $new);
            }
        }

        return ['target' => $this->target('Credit package', $log), 'changes' => array_values(array_filter($changes))];
    }

    private function moderation(AuditLog $log): array
    {
        $before = $log->before ?? [];
        $after = $log->after ?? [];

        return ['target' => $this->target('Clip report', $log), 'changes' => array_values(array_filter([
            $this->change('Report', $before['report_status'] ?? null, $after['report_status'] ?? null),
            $this->change('Moderation', $before['clip_moderation_status'] ?? null, $after['clip_moderation_status'] ?? null),
            isset($after['decision']) ? 'Decision: '.$this->bounded($after['decision']) : null,
            isset($after['moderation_reason']) ? 'Reason: '.$this->bounded($after['moderation_reason']) : null,
        ]))];
    }

    private function refund(AuditLog $log): array
    {
        $before = $log->before ?? [];
        $after = $log->after ?? [];

        return ['target' => $this->target('Payment order', $log), 'changes' => array_values(array_filter([
            isset($before['payment_status']) ? 'Payment: '.$this->bounded($before['payment_status']) : null,
            isset($after['result']) ? 'Result: '.$this->bounded($after['result']) : null,
            isset($after['provider_status']) ? 'Provider status: '.$this->bounded($after['provider_status']) : null,
            isset($after['reason']) ? 'Reason: '.$this->bounded($after['reason']) : null,
            isset($after['request_id']) ? 'Request: '.$this->reference($after['request_id']) : null,
        ]))];
    }

    private function target(string $label, AuditLog $log): string
    {
        return $label.': '.$this->reference($log->target_id);
    }

    private function reference(mixed $value): string
    {
        $value = (string) $value;

        return mb_strlen($value) > 16 ? mb_substr($value, 0, 12).'…' : $value;
    }

    private function bounded(mixed $value): string
    {
        return mb_substr(trim((string) $value), 0, 200);
    }

    private function change(string $label, mixed $old, mixed $new): ?string
    {
        return $old === null && $new === null ? null : $label.': '.($old ?? '—').' → '.($new ?? '—');
    }

    private function packageValue(string $key, mixed $value): string|int|null
    {
        if ($value === null) {
            return null;
        }
        if ($key === 'price_cents') {
            return '$'.number_format(((int) $value) / 100, 2);
        }
        if ($key === 'is_active') {
            return $value ? 'active' : 'inactive';
        }

        return is_int($value) ? $value : $this->bounded($value);
    }
}
