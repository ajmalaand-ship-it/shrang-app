<?php

namespace App\Services\Pashto;

/** Keep one token in place through local rules, including Dari's missing-word pass. */
final class FinalReadings
{
    private array $values = [];

    public function protect(string $text, string $original, WordDictionary $dictionary, array $entries, bool $pashto = false): string
    {
        $words = WordDictionary::words($original);
        $index = 0;
        $prefix = 'ShrangReading';
        while (str_contains($text, $prefix) || str_contains($original, $prefix)) {
            $prefix .= 'X';
        }

        return preg_replace_callback(WordDictionary::WORD, function ($match) use ($words, &$index, $dictionary, $entries, $prefix, $pashto) {
            $source = $words[$index++] ?? '';
            $entry = $entries[$dictionary->wordKey($source)] ?? null;
            // Pashto dictionary spellings prepare the voice. Only a deliberate
            // Admin override is final, even when a learned record contains sing_as.
            if ($pashto && (($entry['source'] ?? null) !== 'admin' || trim($entry['sing_as'] ?? '') === '')) {
                return $match[0];
            }
            // Seed suggestions are hints, still subject to the existing Dari rules.
            if (($entry['source'] ?? null) === WordDictionary::SUGGESTED) {
                return $entry['sing_as'] ?? $match[0];
            }
            if (! $entry || ($entry['source'] !== 'admin' && ! isset($entry['sing_as']))) {
                return $match[0];
            }
            $token = $prefix.strtr((string) count($this->values), '0123456789', 'ABCDEFGHIJ').'Z';
            $this->values[$token] = $entry['sing_as'] ?? $entry['marked'];

            return $token;
        }, $text);
    }

    public function restore(string $text): string
    {
        return strtr($text, $this->values);
    }
}
