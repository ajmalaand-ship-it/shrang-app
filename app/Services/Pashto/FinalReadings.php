<?php

namespace App\Services\Pashto;

/** Keep one token in place through local rules, including Dari's missing-word pass. */
final class FinalReadings
{
    private array $values = [];

    public function protect(string $text, string $original, WordDictionary $dictionary, array $entries, bool $pashto = false, ?PronunciationTrace $trace = null, bool $writer = false): string
    {
        $words = WordDictionary::words($original);
        $prefixes = !$pashto
            ? WordDictionary::words(KabuliDari::verbPrefixes($original)) : [];
        $index = 0;
        $prefix = 'ShrangReading';
        while (str_contains($text, $prefix) || str_contains($original, $prefix)) {
            $prefix .= 'X';
        }

        return preg_replace_callback(WordDictionary::WORD, function ($match) use ($words, &$index, $dictionary, $entries, $prefix, $pashto, $trace, $prefixes, $writer) {
            $source = $words[$index++] ?? '';
            // The wine entry is a noun. It cannot stand in for the separate verb prefix.
            if ($writer && preg_match('/[َُِّْ]/u',$source)) return $match[0];
            $key = $dictionary->wordKey($source);
            $entry = $entries[$key] ?? null;
            $verb = $prefixes[$index - 1] ?? '';
            if (in_array($key, ['می', 'نمی'], true) && in_array($verb, ['مې', 'نَمې'], true)
                && (($entry['source'] ?? null) !== 'admin' || ($entry['sing_as'] ?? $entry['marked'] ?? '') === 'مَی')) {
                return $verb;
            }
            // Pashto dictionary spellings prepare the voice. Only a deliberate
            // Admin override is final, even when a learned record contains sing_as.
            if ($pashto && (($entry['source'] ?? null) !== 'admin' || trim($entry['sing_as'] ?? '') === '')) {
                return $match[0];
            }
            if (!$pashto && !empty($entry['verified'])) {
                $token = $prefix.strtr((string) count($this->values), '0123456789', 'ABCDEFGHIJ').'Z';
                $marked = !empty($entry['open_yeh']) ? str_replace(['ِی', 'ی'], 'ې', $entry['marked']) : $entry['marked'];
                $this->values[$token] = $marked.(str_ends_with($source, 'ِ') && !str_ends_with($entry['marked'], 'ِ') ? 'ِ' : '');
                $trace?->record('Dictionary', $match[0], $this->values[$token]);
                return $token;
            }
            // Seed suggestions are hints, still subject to the existing Dari rules.
            if (($entry['source'] ?? null) === WordDictionary::SUGGESTED) {
                $trace?->record('Suggestion', $match[0], $entry['sing_as'] ?? $match[0]);
                return $entry['sing_as'] ?? $match[0];
            }
            if (! $entry || ($entry['source'] !== 'admin' && ! isset($entry['sing_as']))) {
                return $match[0];
            }
            $token = $prefix.strtr((string) count($this->values), '0123456789', 'ABCDEFGHIJ').'Z';
            $this->values[$token] = $entry['sing_as'] ?? $entry['marked'];

            $trace?->record(isset($entry['sing_as']) ? 'Sing it as' : 'Admin dictionary', $match[0], $this->values[$token]);

            return $token;
        }, $text);
    }

    public function restore(string $text): string
    {
        return strtr($text, $this->values);
    }
}
