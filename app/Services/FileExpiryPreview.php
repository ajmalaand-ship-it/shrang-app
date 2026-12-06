<?php

namespace App\Services;

use App\Models\Clip;

final class FileExpiryPreview
{
    public function __construct(private readonly FileRetention $retention, private readonly ClipExpiryFiles $files) {}

    public function report(bool $today = false): array
    {
        $options = $this->retention->options();
        $featured = $this->retention->featuredIds();
        $result = ['options' => $options, 'exempt' => Clip::whereKey($featured->all())->get(), 'bands' => [], 'today' => []];
        $limits = $today ? [0] : ($options['activated_at'] ? [7] : [7, 30, 90]);
        $now = now();
        $bytes = [];
        foreach ($limits as $days) {
            $result['bands'][$days] = ['clips' => 0, 'bytes' => 0];
            $bytes[$days] = [];
        }

        $disks = $this->files->disks();
        $index = $this->files->index($disks);
        $clips = Clip::whereNull('files_expired_at')->when($today,
            fn ($query) => $query->whereDoesntHave('generationJobs', fn ($jobs) => $jobs->whereIn('status', ['pending', 'running'])));
        foreach ($clips->cursor() as $clip) {
            $deadline = $this->retention->availableUntil($clip, $options, $featured);
            $matches = array_filter($limits, fn ($days) => $clip->file_expiry_started_at || $deadline?->lte($now->copy()->addDays($days)->endOfDay()));
            if ($matches === []) {
                continue;
            }
            $manifest = $clip->file_expiry_manifest ?? $this->files->manifest($clip, $disks, $index);
            $pending = array_filter($manifest, fn ($file) => $file['state'] === 'pending');
            foreach ($matches as $days) {
                $result['bands'][$days]['clips']++;
                foreach ($pending as $file) {
                    $bytes[$days][$file['disk'].':'.$file['key']] = $file['bytes'];
                }
            }
            if ($today) {
                $result['today'][] = ['clip' => $clip, 'files' => count($pending), 'bytes' => array_sum(array_column($pending, 'bytes'))];
            }
        }
        foreach ($bytes as $days => $files) {
            $result['bands'][$days]['bytes'] = array_sum($files);
        }

        return $result;
    }
}
