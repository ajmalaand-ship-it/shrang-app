<?php

namespace App\Services\Pashto;

use Illuminate\Support\Facades\DB;

/** Read from the user's completed jobs. No shared word entries or separate store. */
final class LineReadings
{
    private array $keys = [];
    private array $known = [];
    public array $snapshot = [];

    public function __construct(string $input, string $language, array $context, array $controls, WordDictionary $dictionary, array $entries, array $choices)
    {
        if (empty($context['user_id']) || empty($context['generation_job_id'])) {
            return;
        }
        if ($language === 'fa_af') {
            // Discard old lines that may already have lost an initial long ā.
            $controls['dari_render_version'] = 2;
            // The small-word switch is applied after restoring the cached reading.
            unset($controls['kabuli_small_words']);
        }
        $version = hash('sha256', serialize([$language, $controls]));
        foreach (preg_split('/\R/u', $input) as $i => $line) {
            if (trim($line) === '' || preg_match('/^\h*\[.*\]\h*$/u', $line)) {
                continue;
            }
            $words = array_flip(array_map($dictionary->wordKey(...), WordDictionary::words($line)));
            // Keep cached readings for lines unaffected by the initial عا correction.
            $lineVersion = $language === 'ps' && preg_match('/(?<![\p{L}\p{M}])(?:ع\p{M}*[اآ]|اا)/u', $line)
                ? $version.'-initial-ayn-alif' : $version;
            if ($language === 'fa_af' && isset($words['امید'])) {
                $lineVersion .= '-ummeed';
            }
            $this->keys[$i] = hash('sha256', serialize([$lineVersion, $line,
                array_intersect_key($entries, $words), array_intersect_key($choices, $words)]));
        }
        $wanted = array_flip($this->keys);
        $field = $language === 'ps' ? 'pashto_singing' : 'dari_pronunciation';
        $path = "request_metadata->{$field}->line_readings";
        foreach (DB::table('generation_jobs')->where('user_id', $context['user_id'])
            ->where('status', 'done')->whereNotNull($path)->orderByDesc('created_at')
            ->select($path.' as readings')->cursor() as $row) {
            $this->known += array_intersect_key(json_decode($row->readings, true) ?: [], $wanted);
            if (count($this->known) === count($wanted)) {
                break;
            }
        }
    }

    public function missing(string $text): string
    {
        if (!$this->known) {
            return $text;
        }
        $lines = preg_split('/\R/u', $text);
        foreach ($this->keys as $i => $key) {
            if (isset($this->known[$key])) {
                $lines[$i] = '';
            }
        }

        return implode("\n", $lines);
    }

    public function finish(string $text): string
    {
        if (!$this->keys) {
            return $text;
        }
        $lines = preg_split('/\R/u', $text);
        foreach ($this->keys as $i => $key) {
            if (isset($lines[$i]) && trim($lines[$i]) !== '') {
                $lines[$i] = $this->snapshot[$key] ??= $this->known[$key] ?? $lines[$i];
            }
        }

        return implode("\n", $lines);
    }
}
