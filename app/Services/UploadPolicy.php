<?php

namespace App\Services;

class UploadPolicy
{
    public const COVER_MAX_KB = 5120;

    public function __construct(private readonly AdminSettingsService $settings) {}

    public function videoMaxMb(): int
    {
        $value = (int) $this->settings->get('upload_video_max_mb', 200);

        return $value > 0 ? $value : 200;
    }

    public function videoHint(): string
    {
        return __('ui.studio.video_format_hint', ['size' => $this->videoMaxMb()]);
    }
}
