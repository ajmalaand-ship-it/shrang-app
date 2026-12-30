<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

final class MusicLibrary
{
    public function root(): string
    {
        return storage_path('app/music-library');
    }

    public function styles(string $language = 'ps'): array
    {
        if ($language !== 'ps') {
            return app(PromptService::class)->createChoices($language);
        }

        $choices = app(PromptService::class)->pashtoOptions(mangay: true);
        unset($choices['']);
        $choices[Pashto\OpenMusic::QAWWALI] = __('ui.music_style_labels.qawwali');

        return ['modern_ghazal' => $choices['modern_ghazal']] + $choices;
    }

    public function usableStyles(string $language): array
    {
        return array_filter($this->styles($language), fn ($key) => !MusicGuide::locked($key), ARRAY_FILTER_USE_KEY);
    }

    // The original catalog predates language tags. Do not rewrite it on reads.
    public static function language(array $piece): string
    {
        return $piece['language'] ?? 'ps';
    }

    // Single-host private catalog. Atomic rename keeps readers away from partial writes.
    public function catalog(): array
    {
        $file = $this->root().'/catalog.json';

        return is_file($file) ? json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR)
            : ['audience' => 'admins', 'pieces' => [], 'last' => []];
    }

    public function change(callable $edit): mixed
    {
        $path = $this->root();
        File::ensureDirectoryExists($path, 0700);
        $lock = fopen("$path/catalog.lock", 'c');
        try {
            if (! flock($lock, LOCK_EX)) {
                throw new \RuntimeException;
            }
            $data = $this->catalog();
            $before = $data;
            $result = $edit($data);
            if ($before !== $data) {
                $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                if (file_put_contents("$path/catalog.tmp", $json) !== strlen($json) || ! rename("$path/catalog.tmp", "$path/catalog.json")) {
                    throw new \RuntimeException;
                }
            }

            return $result;
        } finally {
            fclose($lock);
        }
    }

    public function add(UploadedFile $file, array $data): void
    {
        $format = strtolower($file->getClientOriginalExtension());
        if (! in_array($format, ['mp3', 'wav'], true)) {
            throw ValidationException::withMessages(['recording' => __('library.invalid')]);
        }
        $path = $file->getRealPath();
        $probe = new Process(['ffprobe', '-v', 'error', '-protocol_whitelist', 'file,pipe', '-f', $format, '-select_streams', 'a:0', '-show_entries', 'stream=codec_name:format=format_name,duration', '-of', 'json', $path]);
        $probe->setTimeout(15)->run();
        $info = json_decode($probe->getOutput(), true);
        $seconds = (float) ($info['format']['duration'] ?? 0);
        $codec = $info['streams'][0]['codec_name'] ?? '';
        if (! $probe->isSuccessful() || ($info['format']['format_name'] ?? null) !== $format
            || ! ($format === 'wav' ? str_starts_with($codec, 'pcm_') : $codec === 'mp3')
            || $seconds < 3 || $seconds > 600.06) {
            throw ValidationException::withMessages(['recording' => __('library.invalid')]);
        }
        $id = (string) Str::uuid();
        $dir = $this->root().'/'.$id;
        File::ensureDirectoryExists($dir, 0700);
        try {
            $file->move($dir, 'original.'.$format);
            $this->change(function (&$catalog) use ($data, $id, $format, $seconds) {
                $catalog['pieces'][$id] = $data + ['format' => $format, 'seconds' => min(600, (int) floor($seconds)),
                    'state' => 'pending', 'on' => false, 'start' => 0, 'mode' => $data['style'] === Pashto\OpenMusic::MANGAY ? 'direct' : 'style', 'created' => time()];
            });
        } catch (\Throwable $e) {
            File::deleteDirectory($dir);
            throw $e;
        }
    }

    public function process(): void
    {
        if (! is_dir($this->root())) {
            return;
        }
        $lock = fopen($this->root().'/processing.lock', 'c');
        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                return;
            }
            foreach ($this->catalog()['pieces'] as $id => $piece) {
                if ($piece['state'] !== 'pending') {
                    continue;
                }
                $dir = $this->root().'/'.$id;
                $process = new Process(['nice', '-n', '19', 'ionice', '-c', '3',
                    dirname(base_path()).'/.local/shrang-demucs-4.0.1/bin/python', base_path('scripts/music-library.py'),
                    "$dir/original.".$piece['format'], "$dir/output.tmp", $piece['instrumental'] ? 'check' : 'separate', in_array($piece['style'] ?? '', Pashto\OpenMusic::REFERENCE_STYLES, true) ? 'ghazal' : 'standard'],
                    base_path(), ['OMP_NUM_THREADS' => '1', 'OPENBLAS_NUM_THREADS' => '1', 'MKL_NUM_THREADS' => '1']);
                try {
                    $process->setTimeout(3600)->mustRun();
                    $report = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
                    if (! rename("$dir/output.tmp", "$dir/music.mp3")) {
                        throw new \RuntimeException;
                    }
                } catch (\Throwable) {
                    $report = null;
                    File::delete("$dir/output.tmp");
                }
                $this->change(function (&$catalog) use ($id, $report) {
                    if (! isset($catalog['pieces'][$id])) {
                        return;
                    }
                    $piece = &$catalog['pieces'][$id];
                    $piece['state'] = $report ? 'review' : 'failed';
                    $piece['start'] = $report['start'] ?? 0;
                    $piece['review'] = $report['review'] ?? true;
                    if (is_array($report) && array_key_exists('ghazal_start', $report)) {
                        $piece['ghazal_start'] = $report['ghazal_start'];
                    }
                });

                return;
            }
        } finally {
            fclose($lock);
        }
    }

    private function mangayPieces(array $catalog): array
    {
        if (!in_array($catalog['audience'], ['admins','everyone'], true)) return [];

        return array_filter($catalog['pieces'], fn ($piece, $id) =>
            self::language($piece) === 'ps' && ($piece['style'] ?? '') === Pashto\OpenMusic::MANGAY && $piece['state'] === 'approved' && $piece['on']
            && is_file($this->root()."/$id/music.mp3"), ARRAY_FILTER_USE_BOTH);
    }

    public function requireMangay(): void
    {
        if (!$this->mangayPieces($this->catalog())) {
            throw ValidationException::withMessages(['style' => __('library.mangay_required')]);
        }
    }

    public function choose(string $style, bool $admin, ?array $prior = null, bool $open = false, int $seconds = 0, array $exclude = [], string $language = 'ps'): array
    {
        if (! file_exists($this->root().'/catalog.json')) {
            return ['reason' => $admin ? 'empty' : 'off'];
        }

        return $this->change(function (&$catalog) use ($style, $admin, $prior, $open, $seconds, $exclude, $language) {
            if ($catalog['audience'] !== 'everyone' && ! ($admin && $catalog['audience'] === 'admins')) {
                return ['reason' => 'off'];
            }
            if ($style === '') {
                return ['reason' => 'automatic'];
            }
            if (!in_array($language, config('music-library.languages'), true)) return ['reason'=>'off'];
            $rotation = $language === 'ps' ? $style : $language.':'.$style;
            $available = array_filter($catalog['pieces'], fn ($p) => self::language($p) === $language
                && $p['state'] === 'approved' && $p['on'] && ($p['style'] ?? '') === $style);
            if ($style === Pashto\OpenMusic::QAWWALI) {
                if ($language !== 'ps' || !$admin || !$open) return ['reason'=>'off'];
                $available = array_diff_key($available, array_flip($exclude));
            }
            if ($style === Pashto\OpenMusic::MANGAY) {
                if ($language !== 'ps' || !$admin || !$open) return ['reason'=>'off'];
                $available = array_diff_key($this->mangayPieces($catalog), array_flip($exclude));
                if (!$available) return ['reason'=>'empty'];
                $fits = [];
                foreach ($available as $id => &$piece) {
                    $piece['start'] = $piece['ghazal_start'] ?? $piece['start'];
                    if ($piece['mode'] === 'direct' && $piece['seconds'] - $piece['start'] >= $seconds) {
                        $fits[$id] = true;
                    }
                }
                unset($piece);
                $ids = array_keys($available);
                $last = array_search($catalog['last'][$rotation] ?? null, $ids, true);
                $index = $last === false ? 0 : $last + 1;
                do {
                    $id = $ids[$index++ % count($ids)];
                } while ($fits && $available[$id]['mode'] === 'direct' && !isset($fits[$id]));
                if (isset($prior['id'], $available[$prior['id']])) $id = $prior['id'];
                $catalog['last'][$rotation] = $id;
                $piece = $available[$id];
                $direct = isset($fits[$id]);

                return ['id'=>$id, 'mangay'=>true, 'mode'=>$direct ? 'direct' : 'style',
                    'start'=>$direct ? $piece['start'] : 0, 'name'=>$piece['name'], 'seconds'=>$piece['seconds']];
            }
            if ($admin && $style === 'modern_ghazal') {
                foreach ($available as $key => $piece) {
                    if ($piece['mode'] !== 'style' || ! array_key_exists('ghazal_start', $piece)) {
                        continue;
                    }
                    if ($piece['ghazal_start'] === null) {
                        unset($available[$key]);
                    } else {
                        $available[$key]['start'] = $piece['ghazal_start'];
                    }
                }
            }
            if ($open) {
                foreach ($available as $key => $piece) {
                    $start = !empty($piece['manual_start']) ? $piece['start'] : ($piece['ghazal_start'] ?? null);
                    if ($style === Pashto\OpenMusic::QAWWALI) $start = 0;
                    if ($start === null || $start < 0 || $start + 30 > $piece['seconds']) {
                        unset($available[$key]);
                        continue;
                    }
                    $available[$key]['mode'] = 'style';
                    $available[$key]['start'] = $start;
                }
            }
            $ids = array_keys($available);
            if (! $ids) {
                return ['reason' => 'empty'];
            }
            if (isset($prior['id'])) {
                return isset($available[$prior['id']]) ? $prior : ['reason' => 'empty'];
            }
            $last = array_search($catalog['last'][$rotation] ?? null, $ids, true);
            if ($open && $style !== Pashto\OpenMusic::QAWWALI && count($ids) === 1 && $last !== false) {
                unset($catalog['last'][$rotation]);
                return ['reason' => 'empty'];
            }
            $id = $ids[$last === false ? 0 : ($last + 1) % count($ids)];
            $catalog['last'][$rotation] = $id;

            return ['id' => $id] + array_intersect_key($available[$id], array_flip(['mode', 'start', 'name', 'seconds']));
        });
    }

    public function excerpt(array $choice, int $seconds): string
    {
        $style = $choice['mode'] === 'style';
        $duration = min($choice['seconds'], $style ? 30 : min(300, $seconds));
        $start = $style ? $choice['start'] : 0;
        if (!empty($choice['whole_guide'])) {
            $start = 0;
            $duration = min(300, $choice['seconds']);
        } elseif (!empty($choice['mangay'])) {
            $start = $choice['start'];
            $duration = $style ? min(300, $choice['seconds']) : $seconds;
        }
        $file = $this->root().'/'.$choice['id'].'/music.mp3';
        $p = new Process(['nice', '-n', '15', 'ffmpeg', '-nostdin', '-v', 'error', '-threads', '1', '-ss', (string) $start,
            '-i', $file, '-t', (string) $duration, '-map', '0:a:0', '-map_metadata', '-1', '-map_chapters', '-1',
            '-c:a', 'libmp3lame', '-b:a', '192k', '-threads', '1', '-id3v2_version', '0', '-write_id3v1', '0', '-f', 'mp3', 'pipe:1']);
        $bytes = $p->setTimeout(45)->mustRun()->getOutput();
        if (strlen($bytes) < 60000 || strlen($bytes) > 8000000) {
            throw new \RuntimeException;
        }

        return base64_encode($bytes);
    }
}
