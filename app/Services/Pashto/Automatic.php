<?php

namespace App\Services\Pashto;

use App\Models\GenerationJob;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\AI\PoemReading;
use App\Services\MusicLibrary;
use App\Services\PromptService;
use App\Services\SongVoices;
use App\Services\StudioAccess;
use Illuminate\Validation\ValidationException;

final class Automatic
{
    public const KEY = 'ps_automatic_styles';

    public const SIMPLE = ['free_music', 'voice_only'];

    public const STYLES = [OpenMusic::STYLE, 'modern_ghazal', OpenMusic::QAWWALI, OpenMusic::MANGAY,
        'rubab_tabla', 'modern_chaharpareh', 'modern_tappa', 'attan_wedding', 'wedding_song', 'patriotic'];

    public const FIELDS = [
        'poemForm' => ['ghazal', 'tappa', 'couplets', 'stanzas', 'free'],
        'subject' => [...PoemReading::THEMES, 'wedding'],
        'feeling' => ['longing', 'joy', 'sadness', 'anger', 'hope', 'love', 'pride', 'peace', 'devotion', 'playful'],
        'intensity' => ['calm', 'medium', 'strong'],
        'character' => ['folk', 'modern', 'devotional'],
    ];

    public static function enabled(?User $user): bool
    {
        return $user && ($user->isAdmin() || StudioAccess::open()) && OpenMusic::mangayLengths($user);
    }

    public static function allowed(): array
    {
        $keys = app(AdminSettingsService::class)->get(self::KEY, OpenMusic::REFERENCE_STYLES);

        return array_values(array_intersect(self::STYLES, (array) $keys));
    }

    public static function options(): array
    {
        $keys = self::STYLES;
        $admin = auth()->user()?->isAdmin();
        if ($admin) array_splice($keys, array_search('attan_wedding', $keys, true) + 1, 0, ['logari']);
        if ($admin) array_splice($keys, array_search('modern_tappa', $keys, true), 0, ['tappa']);
        array_unshift($keys, 'free_music');
        $keys[] = 'voice_only';
        $options = ['' => __('ui.music_style_labels.ps_automatic')];
        foreach ($keys as $key) {
            $options[$key] = $admin && SongShape::isTappa($key) ? __('automatic.'.$key.'_style') : self::label($key);
        }

        return $options;
    }

    public static function label(string $key): string
    {
        return __(app(PromptService::class)->styleTranslation('ps', $key));
    }

    public static function decide(array $data, string $poem, array $allowed, array $recent): array
    {
        $fallback = ['chosen' => OpenMusic::STYLE, 'reason' => 'fallback'];
        foreach (self::FIELDS as $key => $values) {
            if (! in_array($data[$key] ?? null, $values, true)) {
                return $fallback;
            }
        }
        $best = $data['best'] ?? null;
        $second = $data['second'] ?? null;
        if (! in_array($best, $allowed, true) || ! in_array($second, $allowed, true)
            || ($best === $second && count($allowed) > 1)) {
            return $fallback;
        }
        $form = $data['poemForm'];
        $lines = preg_split('/\R+/u', trim($poem));
        if (SongShape::ghazalStyle('ps', '', 180, $poem)) {
            $form = 'ghazal';
        } elseif (count($lines) === count(SongShape::tappaPairs($poem)) * 2) {
            $form = 'tappa';
        }
        $rotate = ($data['equalFit'] ?? false) === true && in_array($best, $recent, true) && ! in_array($second, $recent, true);
        $moods = [$data['feeling']];
        if (in_array($data['also'] ?? null, self::FIELDS['feeling'], true) && $data['also'] !== $moods[0]) {
            $moods[] = $data['also'];
        }

        return compact('form', 'best', 'second', 'moods') + array_intersect_key($data, array_flip(['subject', 'intensity', 'character']))
            + ['chosen' => $rotate ? $second : $best, 'reason' => $rotate ? 'tie' : 'fit'];
    }

    public static function resolve(GenerationJob $job, string $poem, string $sound): string
    {
        $meta = $job->request_metadata ?? [];
        if (isset($meta['automatic'])) {
            return $meta['automatic']['chosen'];
        }
        $allowed = self::allowed();
        if (in_array(OpenMusic::MANGAY, $allowed, true)) {
            try {
                app(MusicLibrary::class)->requireMangay();
            } catch (ValidationException) {
                $allowed = array_values(array_diff($allowed, [OpenMusic::MANGAY]));
            }
        }
        if (! SongShape::tappaPairs($poem)) {
            $allowed = array_values(array_diff($allowed, ['modern_tappa']));
        }
        $reading = $allowed ? app(PoemReading::class)->automatic($job, $poem, $sound, $allowed) : [];
        $recent = GenerationJob::whereUserId($job->user_id)->whereStatus('done')->whereNotNull('request_metadata->automatic->chosen')
            ->latest()->latest('id')->limit(2)->get(['request_metadata'])->map(fn ($row) => $row->request_metadata['automatic']['chosen'])->all();
        $choice = self::decide($reading, $poem, $allowed, $recent);
        $job->update(['request_metadata' => [...$meta, 'automatic' => $choice, 'style' => $choice['chosen'],
            'automatic_reading' => array_diff_key($reading, self::FIELDS, array_flip(['best', 'second', 'also', 'equalFit']))]]);

        return $choice['chosen'];
    }

    public static function minimal(string $style, int $seconds, ?string $voice, string $sound, string $words): string
    {
        $lines = [$style === 'voice_only'
            ? 'A cappella song in Pashto. Beautiful, expressive, melodic singing with only human voices. No instruments, no drums, no clapping.'
            : 'A song in Pashto.', "Length: $seconds seconds."];
        $voice = SongVoices::normalize($voice);
        if ($voice !== SongVoices::DEFAULT) {
            $lines[] = "Voice: $voice.";
        }
        if (trim($sound) !== '') {
            $lines[] = $sound;
        }

        return implode("\n",$lines)."\n\n".$words;
    }
}
