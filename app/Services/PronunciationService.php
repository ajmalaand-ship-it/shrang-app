<?php

namespace App\Services;

use App\Models\LanguageHint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

class PronunciationService
{
    public const PROCESSING_VERSION = 'pashto-pronunciation-v1';

    public function __construct(private readonly PashtoTextNormalizer $normalizer) {}

    public function prepare(string $original, string $language, string $mode = 'original', ?string $manual = null): array
    {
        $normalized = $this->normalizer->normalize($original);
        if ($language !== 'ps') {
            return $this->result($original, $normalized, $normalized, 'original', [], false);
        }
        if (! in_array($mode, ['original', 'automatic', 'manual'], true)) {
            throw new InvalidArgumentException('Unsupported pronunciation mode.');
        }
        if ($mode === 'manual') {
            $singing = $this->normalizer->normalize((string) $manual);
            if ($singing === '') {
                throw new InvalidArgumentException('Manual Singing Version is required.');
            }

            return $this->result($original, $normalized, $singing, 'manual', [], true);
        }
        if ($mode === 'automatic') {
            $transformed = $this->transform($normalized, 'ps');

            return $this->result($original, $normalized, $transformed['text'], 'automatic', $transformed['matched_rule_ids'], false, $transformed['warnings']);
        }

        return $this->result($original, $normalized, $normalized, 'original', [], false);
    }

    public function transform(string $text, string $languageCode): array
    {
        $normalized = $languageCode === 'ps' ? $this->normalizer->normalize($text) : $text;
        if ($languageCode !== 'ps') {
            return ['text' => $normalized, 'matched_rule_ids' => [], 'warnings' => []];
        }
        $audit = $this->auditRules('ps');
        $rules = $this->hintsForLanguage('ps')->filter(fn ($rule) => trim((string) $rule->replacement_text) !== '')
            ->reject(fn ($rule) => in_array($this->ruleKey($rule), $audit['conflict_keys'], true))
            ->unique(fn ($rule) => $this->ruleKey($rule))
            ->sortByDesc(fn ($rule) => mb_strlen($this->normalizer->normalize($rule->word)))->values();
        $matches = [];
        foreach ($rules as $rule) {
            preg_match_all($this->pattern($this->normalizer->normalize($rule->word), $rule->match_mode), $normalized, $found, PREG_OFFSET_CAPTURE);
            foreach ($found[0] ?? [] as [$value, $offset]) {
                $matches[] = ['start' => $offset, 'length' => strlen($value), 'rule' => $rule];
            }
        }
        usort($matches, fn ($a, $b) => $a['start'] <=> $b['start'] ?: $b['length'] <=> $a['length'] ?: $a['rule']->id <=> $b['rule']->id);
        $chosen = [];
        $end = 0;
        foreach ($matches as $match) {
            if ($match['start'] >= $end) {
                $chosen[] = $match;
                $end = $match['start'] + $match['length'];
            }
        }
        $output = '';
        $cursor = 0;
        $matched = [];
        foreach ($chosen as $match) {
            $output .= substr($normalized, $cursor, $match['start'] - $cursor).$this->normalizer->normalize((string) $match['rule']->replacement_text);
            $cursor = $match['start'] + $match['length'];
            $matched[] = $match['rule']->id;
        }
        $output .= substr($normalized, $cursor);

        return ['text' => $output, 'matched_rule_ids' => array_values(array_unique($matched)),
            'warnings' => $audit['conflicts'] ? ['conflicting_rules_skipped'] : []];
    }

    public function injectHints(string $text, string $languageCode): string
    {
        if ($languageCode !== 'ps') {
            return '';
        }
        $hints = $this->hintsForLanguage($languageCode);
        $normalized = $this->normalizer->normalize($text);

        return $hints
            ->filter(fn (LanguageHint $hint) => preg_match($this->pattern($this->normalizer->normalize($hint->word), $hint->match_mode), $normalized) === 1)
            ->map(fn (LanguageHint $hint) => $hint->prompt_injection)
            ->filter()->unique()->implode(' ');
    }

    public function auditRules(string $languageCode = 'ps'): array
    {
        $rules = LanguageHint::query()->where('language_code', $languageCode)->orderBy('id')->get();
        $invalid = $rules->filter(fn ($rule) => ! mb_check_encoding($rule->word, 'UTF-8') || $this->normalizer->normalize($rule->word) === ''
            || ! in_array($rule->match_mode, ['word', 'character'], true));
        $groups = $rules->reject(fn ($rule) => $invalid->contains('id', $rule->id))->groupBy(fn ($rule) => $this->ruleKey($rule));
        $duplicates = 0;
        $conflicts = 0;
        $conflictKeys = [];
        foreach ($groups as $key => $items) {
            if ($items->count() < 2) {
                continue;
            }
            $outputs = $items->map(fn ($rule) => $this->normalizer->normalize((string) $rule->replacement_text).'|'.trim((string) $rule->prompt_injection))->unique();
            if ($outputs->count() === 1) {
                $duplicates += $items->count() - 1;
            } else {
                $conflicts += $items->count();
                $conflictKeys[] = $key;
            }
        }

        return ['total' => $rules->count(), 'duplicates' => $duplicates, 'conflicts' => $conflicts, 'invalid' => $invalid->count(),
            'retained' => $rules->count() - $invalid->count(),
            'requiring_review' => $rules->filter(fn ($rule) => trim((string) $rule->replacement_text) === '' || trim((string) $rule->source_reference) === '')->count(),
            'conflict_keys' => $conflictKeys];
    }

    public function validateCandidate(array $data, ?LanguageHint $existing = null): ?string
    {
        $source = $this->normalizer->normalize((string) ($data['word'] ?? ''));
        if ($source === '' || ! mb_check_encoding($source, 'UTF-8')) {
            return 'The canonical input is invalid.';
        }
        $key = ($data['match_mode'] ?? 'word').'|'.$source;
        $matches = LanguageHint::query()->where('language_code', $data['language_code'])->get()
            ->reject(fn ($rule) => $existing && $rule->id === $existing->id)
            ->filter(fn ($rule) => $this->ruleKey($rule) === $key);
        if ($matches->isEmpty()) {
            return null;
        }
        $replacement = $this->normalizer->normalize((string) ($data['replacement_text'] ?? ''));
        $same = $matches->contains(fn ($rule) => $this->normalizer->normalize((string) $rule->replacement_text) === $replacement
            && trim((string) $rule->prompt_injection) === trim((string) ($data['prompt_injection'] ?? '')));

        return $same ? 'A duplicate pronunciation rule already exists.' : 'A conflicting pronunciation rule already exists for this canonical input and match mode.';
    }

    public function flushCache(string $languageCode): void
    {
        Cache::forget("pronunciation_hints:{$languageCode}");
    }

    public function flushAllCaches(): void
    {
        foreach (['ps', 'fa_af', 'fa_ir', 'fa', 'ur', 'ar', 'hi', 'en'] as $code) {
            $this->flushCache($code);
        }
    }

    private function hintsForLanguage(string $languageCode): Collection
    {
        return LanguageHint::query()
            ->where('language_code', $languageCode)
            ->where('is_active', true)
            ->get();
    }

    private function ruleKey(LanguageHint $rule): string
    {
        return $rule->match_mode.'|'.$this->normalizer->normalize($rule->word);
    }

    private function pattern(string $source, string $mode): string
    {
        $quoted = preg_quote($source, '/');

        return $mode === 'character' ? '/'.$quoted.'/u' : '/(?<![\p{L}\p{M}\p{N}_])'.$quoted.'(?![\p{L}\p{M}\p{N}_])/u';
    }

    private function result(string $original, string $normalized, string $provider, string $mode, array $matched, bool $manual, array $warnings = []): array
    {
        return ['original_lyrics' => $original, 'normalized_lyrics' => $normalized, 'singing_version' => $provider,
            'provider_lyrics' => $provider, 'mode' => $mode, 'manual_override' => $manual,
            'matched_rule_ids' => $matched, 'warnings' => $warnings, 'processing_version' => self::PROCESSING_VERSION];
    }
}
