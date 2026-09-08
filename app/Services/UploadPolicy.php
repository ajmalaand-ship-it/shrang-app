<?php

namespace App\Services;

class UploadPolicy
{
    public const COVER_MAX_KB = 5120;

    public function __construct(private readonly AdminSettingsService $settings) {}

    public function videoMaxMb(): int
    {
        $value = (int) $this->settings->get('upload_video_max_mb', 100);

        return $value > 0 ? $value : 100;
    }

    public function videoHint(): string
    {
        $value = (string) $this->videoMaxMb();
        // Preserve existing owner-approved wording and localized digits; replace only the stale limit.
        return strtr(__('ui.studio.video_format_hint'), [
            '100' => $value,
            '۱۰۰' => strtr($value, array_combine(str_split('0123456789'), preg_split('//u', '۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY))),
        ]);
    }
}
