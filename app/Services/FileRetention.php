<?php

namespace App\Services;

use App\Models\AdminSetting;
use App\Models\Clip;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class FileRetention
{
    public const SETTINGS = 'file_expiry';

    public const STATE = 'file_expiry_run_state';

    private const DEFAULTS = ['enabled' => false, 'activated_at' => null];

    public function options(bool $lock = false): array
    {
        $query = AdminSetting::where('key', self::SETTINGS);
        $row = $lock ? $query->lockForUpdate()->first() : $query->first();

        return array_replace(self::DEFAULTS, json_decode($row?->value ?? '{}', true, flags: JSON_THROW_ON_ERROR));
    }

    public function save(array $options, string $actor): void
    {
        DB::transaction(function () use ($options, $actor): void {
            $row = AdminSetting::firstOrCreate(['key' => self::SETTINGS], [
                'value' => json_encode(self::DEFAULTS), 'cast' => 'json', 'group' => 'media',
                'label' => 'File expiry active', 'is_public' => false,
            ]);
            $row = AdminSetting::whereKey($row->id)->lockForUpdate()->firstOrFail();
            $existing = json_decode($row->value, true, flags: JSON_THROW_ON_ERROR);
            $options['enabled'] = (bool) $options['enabled'];
            $options['activated_at'] = $existing['activated_at'] ?? ($options['enabled'] ? now()->toDateTimeString() : null);
            $row->update(['value' => json_encode($options, JSON_THROW_ON_ERROR), 'updated_by' => $actor]);
        });
    }

    public function protectedOwner(User $owner): bool
    {
        return ReportAccounts::internal($owner) || $owner->isPaidCustomer();
    }

    public function candidates(bool $today): Collection
    {
        $eligible = [];

        return Clip::with('user:id,role,email,is_test')->where('visibility', 'private')->whereNull('files_expired_at')
            ->when($today, fn ($query) => $query->whereDoesntHave('generationJobs',
                fn ($jobs) => $jobs->whereIn('status', ['pending', 'running'])))
            ->orderByDesc('file_expiry_started_at')->orderBy('created_at')->get()
            ->filter(function (Clip $clip) use (&$eligible) {
                return $eligible[$clip->user_id] ??= $clip->user && ! $this->protectedOwner($clip->user);
            });
    }

    public function availableUntil(Clip $clip): ?Carbon
    {
        if ($clip->visibility !== 'private' || $clip->files_expired_at || ! $clip->created_at) {
            return null;
        }

        $start = $clip->created_at->copy();
        if ($clip->file_retention_reset_at) {
            $start = $start->max($clip->file_retention_reset_at);
        }

        return $start->copy()->addDays(90);
    }

    public function state(): array
    {
        return json_decode(AdminSetting::where('key', self::STATE)->value('value') ?? '{}', true, flags: JSON_THROW_ON_ERROR);
    }

    public function saveState(array $state): void
    {
        AdminSetting::updateOrCreate(['key' => self::STATE], [
            'value' => json_encode($state, JSON_THROW_ON_ERROR), 'cast' => 'json', 'group' => 'media',
            'label' => 'File expiry last run', 'is_public' => false,
        ]);
    }
}
