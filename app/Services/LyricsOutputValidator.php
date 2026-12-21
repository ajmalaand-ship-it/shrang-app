<?php

namespace App\Services;

final class LyricsOutputValidator
{
    public function __construct(private readonly LyricsLanguageDetector $scripts, private readonly AdminSettingsService $settings) {}

    public function clean(string $text, string $language, int $seconds): ?string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '') return null;
        // Strip common presentation wrappers; invalid or incomplete lyric content still retries.
        $text = preg_replace('/^\s*```[^\n]*$|^\s*```\s*$/mu', '', $text);
        $text = str_replace(['**', '__'], '', $text);
        // Reject unsafe/unknown markup rather than allowing it into the editor.
        if (preg_match('/```|[*_`<>|]|~{2,}|^[-=]{3,}\s*$|!?\[[^\]\n]+\]\(|^\s*(?:[-+•]|\d+[.)])\s/mu', $text)) return null;
        $sections = 'verse|chorus|bridge|refrain|strophe|refrain|pont|couplet|estrofa|estribillo|puente|strophe|refrão|ponte|verso|strophe|refrain|brücke|بند|کورس|پل|مطلع|مقطع|لازمة|مذهب|جسر|अंतरा|मुखड़ा|सेतु|サビ|ヴァース|コーラス|ブリッジ|후렴|벌스|브리지';
        $lines = [];
        $labels = [];
        $bodies = [];
        $body = [];
        foreach (explode("\n", $text) as $line) {
            $line = trim($line);
            if (preg_match('/^#{1,6}\s/u', $line)) continue;
            $line = preg_replace('/^[\s"“”„«»]+|[\s"“”„«»]+$/u', '', $line);
            // Remove simple title/lyrics labels, including native labels; never discard their following content.
            $line = preg_replace('/^(?:lyrics|song lyrics|title|متن|شعر|عنوان|गीत|शीर्षक|歌詞|제목|가사|letra|letras|paroles|liedtext|titel)\s*[:：]\s*/iu', '', $line);
            $line = trim($line);
            $isSection = preg_match('/^\[?('.$sections.')(?:\s*[\d۰-۹٠-٩]+)?\]?\s*[:：]?$/iu', $line);
            if ($isSection) {
                if ($seconds !== 180) continue;
                if (! preg_match('/^\[(Verse [12]|Chorus|Bridge)\]$/u', $line, $label)) return null;
                if ($labels) $bodies[] = $body;
                elseif (array_filter($lines)) return null;
                $labels[] = $label[1];
                $body = [];
                $lines[] = $line;
                continue;
            }
            if (preg_match('/[\[\]]/u', $line) && ! $isSection) return null;
            if (preg_match('/^(?:sure\b|here (?:are|is)\b|these (?:are|lyrics)\b|i (?:cannot|can\x27t) (?:help|write|provide|create|generate|assist)\b|i (?:will|have) (?:write|written|created|generate|generated|compose|composed)\b|lyrics (?:in|for|about)\b|note\s*:|explanation\s*:|as an ai\b|sorry,? (?:but )?i (?:cannot|can\x27t)\b|certainly\b|حتماً|البته|دلته .*شعر|إليك|بالطبع|यह (?:रहे|गीत)|こちら|以下は|여기.*가사|물론|hier (?:ist|sind)|voici|aquí|aqui est)/iu', $line)) continue;
            $lines[] = $line;
            if ($line !== '') $body[] = $line;
        }
        if (preg_match('/happy\s+birthday\s+to\s+you/iu', $text)) return null;
        if ($seconds !== 180 && count($body) !== match ($seconds) { 30 => 4, 60 => 8, default => -1 }) return null;
        if ($seconds === 180) {
            $bodies[] = $body;
            if ($labels !== LyricsPromptService::SONG_SECTIONS) return null;
            foreach ($bodies as $index => $section) {
                $count = count($section);
                if ($index === 4 ? ($count < 4 || $count > 6) : $count !== (in_array($index, [0, 2], true) ? 8 : 6)) return null;
            }
            if ($bodies[1] !== $bodies[3] || $bodies[1] !== $bodies[5] || $bodies[0] === $bodies[2]) return null;
        }
        $text = trim(implode("\n", $lines));
        if (LyricsCharacterCount::count($text) > $this->settings->lyricsMaxChars()) return null;
        $lengthRule = SongContentRetry::lengthRules()[$language] ?? null;
        if (SongContentRetry::words($text, $language) > $this->settings->lyricWordLimits()[$seconds]) return null;
        // Structural labels are metadata, not another language's lyric content.
        $scriptText = preg_replace('/^\[(?:Verse [12]|Chorus|Bridge)\]$/mu', '', $text);
        preg_match_all('/\p{L}/u', LyricsCharacterCount::withoutMarks($scriptText), $letters);
        if (count($letters[0]) < 10 || count(array_filter(explode("\n", $text), fn ($line) => trim($line) !== '')) < 2) return null;
        $script = $this->scripts->clientConfig()['languageScripts'][$language] ?? null;
        $pattern = match ($script) {
            'latin' => '/^\p{Latin}$/u', 'arabic' => '/^[\p{Arabic}ـ]$/u', 'devanagari' => '/^\p{Devanagari}$/u',
            'japanese' => '/^[\p{Hiragana}\p{Katakana}\p{Han}ー々〆ヵヶ]$/u', 'hangul' => '/^\p{Hangul}$/u', default => null,
        };
        if (! $pattern) return null;
        $nativeLetters = 0;
        foreach ($letters[0] as $letter) {
            if (preg_match($pattern, $letter)) {
                $nativeLetters++;
            } elseif (! $lengthRule || ! preg_match('/^\p{Latin}$/u', $letter)) {
                return null;
            }
        }

        return $nativeLetters >= 10 ? $text : null;
    }
}
