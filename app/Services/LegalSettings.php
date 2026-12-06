<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\User;

final class LegalSettings
{
    public const LIVE = 'new_legal_pages_live';

    public const VERSION = 'terms_version';

    public function __construct(private readonly AdminSettingsService $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get(self::LIVE, false);
    }

    public function version(): string
    {
        return (string) $this->settings->get(self::VERSION, '2026-12');
    }

    public function needsAcceptance(User $user): bool
    {
        return $this->enabled() && ($user->terms_version_accepted !== $this->version()
            || $user->terms_accepted_at === null);
    }

    public function canFeature(Clip $clip): bool
    {
        return ! $this->enabled() || (bool) $clip->allow_shrang_feature;
    }
}
