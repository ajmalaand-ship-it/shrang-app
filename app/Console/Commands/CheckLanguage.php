<?php

namespace App\Console\Commands;

use App\Services\InterfaceCatalogue;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;

final class CheckLanguage extends Command
{
    protected $signature = 'lang:check {locale : Interface language code}';

    protected $description = 'List missing and extra interface texts and mismatched placeholders';

    public function handle(): int
    {
        $locale = $this->argument('locale');

        if (! preg_match('/\A[a-z]{2,3}(?:[-_][a-zA-Z0-9]{2,8})*\z/', $locale)) {
            $this->error('Enter a valid locale, for example en or pt_BR.');

            return self::INVALID;
        }

        $issues = 0;
        foreach (['ui', 'pages', 'seo'] as $group) {
            $source = Arr::dot(require lang_path("en/{$group}.php"));
            $path = lang_path("{$locale}/{$group}.php");
            $target = is_file($path) ? Arr::dot(require $path) : [];
            foreach (array_keys(array_diff_key($source, $target)) as $key) {
                $this->line("Missing: {$group}.{$key}");
                $issues++;
            }
            foreach (array_keys(array_diff_key($target, $source)) as $key) {
                $this->line("Extra: {$group}.{$key}");
                $issues++;
            }
            foreach (array_intersect_key($source, $target) as $key => $english) {
                if ($locale !== 'en' && $target[$key] === $english && ! InterfaceCatalogue::allowsIdentical($group, $key, $locale)) {
                    $this->line("Same as English: {$group}.{$key}");
                    $issues++;
                }
                if (! is_string($target[$key]) || $this->placeholders($english) !== $this->placeholders($target[$key])) {
                    $missing = is_string($target[$key]) ? array_diff($this->placeholders($english), $this->placeholders($target[$key])) : $this->placeholders($english);
                    $detail = $missing ? ' (missing :'.implode(', :', $missing).')' : '';
                    $this->line("Broken placeholders: {$group}.{$key}{$detail}");
                    $issues++;
                }
            }
        }

        if ($issues === 0) {
            $this->info("{$locale} matches the English catalogue.");
        }

        return $issues === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function placeholders(string $text): array
    {
        preg_match_all('/(?<![\w:]):([a-zA-Z][a-zA-Z0-9_]*)/', $text, $matches);
        $names = array_unique($matches[1]);
        sort($names);

        return $names;
    }
}
