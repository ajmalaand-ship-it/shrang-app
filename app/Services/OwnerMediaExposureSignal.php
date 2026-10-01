<?php

namespace App\Services;

final class OwnerMediaExposureSignal
{
    private const SHOWN = 5;

    private const EXPLANATIONS = [
        'orphan' => 'no database record',
        'retired' => 'an old version',
        'delete_failed' => 'a failed delete',
        'temp' => 'a temporary file',
        'not_ready_asset' => 'an unfinished asset',
        'no_clip' => 'no clip',
        'hidden' => 'hidden by moderation',
        'private_clip' => 'a private clip',
        'clip_not_ready' => 'a clip that is not ready',
    ];

    public function __construct(private PublicMediaExposureScanner $scanner) {}

    /**
     * Alert lines keyed by cooldown area. Only storage keys, reasons and sizes are reported;
     * no file is opened and no clip title, lyrics or user detail is read.
     *
     * @return array{media_exposure: list<string>}
     */
    public function collect(): array
    {
        $items = $this->scanner->scan();
        if ($items === []) {
            return ['media_exposure' => []];
        }
        $reasons = [];
        foreach ($items as $item) {
            $reasons[$item['reason']] = ($reasons[$item['reason']] ?? 0) + 1;
        }
        $breakdown = [];
        foreach ($reasons as $reason => $count) {
            $breakdown[] = $count.' '.(self::EXPLANATIONS[$reason] ?? $reason);
        }
        $lines = [
            sprintf('%d file%s on the public media disk should not be public (%s).', count($items), count($items) === 1 ? '' : 's', implode(', ', $breakdown)),
            'Anyone with the link could download '.(count($items) === 1 ? 'it' : 'them').' once Apache serves public media directly. Move or archive '.(count($items) === 1 ? 'it' : 'them').'.',
        ];
        foreach (array_slice($items, 0, self::SHOWN) as $item) {
            $lines[] = sprintf('%s — %s — %s', $item['key'], self::EXPLANATIONS[$item['reason']] ?? $item['reason'], number_format($item['bytes'] / 1048576, 1).' MB');
        }
        if (count($items) > self::SHOWN) {
            $lines[] = '…and '.(count($items) - self::SHOWN).' more. Run php artisan media:audit --list for the full list.';
        }

        return ['media_exposure' => $lines];
    }
}
