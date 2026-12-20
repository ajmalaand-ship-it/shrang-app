<?php

namespace App\Services\Pashto;

final class HarakatProviders
{
    public static function defaults(): array
    {
        return config('ai.pashto.providers', ['main' => 'openai', 'backup' => 'gemini']);
    }

    public static function options(): array
    {
        return array_filter([
            'gemini' => 'Gemini 3.1 Pro Preview',
            'claude' => 'Claude Fable 5.2',
            'openai' => 'OpenAI GPT-6.2 Astra',
        ], fn ($provider) => self::key($provider) !== null, ARRAY_FILTER_USE_KEY);
    }

    public static function key(string $provider): ?string
    {
        $key = match ($provider) {
            'gemini' => config('ai.gemini.api_key'),
            'claude' => config('ai.pashto.claude_key'),
            'openai' => config('ai.pashto.openai_key'),
            default => null,
        };

        return is_string($key) && trim($key) !== '' ? $key : null;
    }

    public static function configured(array $choices): array
    {
        $selected = array_intersect_key(array_replace(self::defaults(), $choices), ['main' => true, 'backup' => true]);

        $main = $selected['main'] ?? 'openai';
        $backup = $selected['backup'] ?? 'gemini';
        if (! in_array($main, ['openai', 'gemini', 'claude'], true)) {
            $main = 'openai';
        }
        if ($backup === $main || ! in_array($backup, ['openai', 'gemini', 'claude'], true)) {
            $backup = $main === 'gemini' ? 'openai' : 'gemini';
        }

        return compact('main', 'backup');
    }

    public static function order(array $choices): array
    {
        return array_filter(self::configured($choices), fn ($provider) => self::key($provider) !== null);
    }
}
