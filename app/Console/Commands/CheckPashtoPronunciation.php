<?php

namespace App\Console\Commands;

use App\Services\PronunciationService;
use Illuminate\Console\Command;

final class CheckPashtoPronunciation extends Command
{
    protected $signature = 'pashto:pronunciation-check {--text=} {--fixture=} {--mode=automatic} {--show-text}';

    protected $description = 'Safely inspect Pashto normalization and Singing Version rule behavior without persistence or provider calls';

    public function handle(PronunciationService $pronunciation): int
    {
        $text = $this->option('text');
        if ($fixture = $this->option('fixture')) {
            $base = realpath(base_path('tests/Fixtures/PashtoPronunciation'));
            $path = realpath(base_path('tests/Fixtures/PashtoPronunciation/'.$fixture));
            if (! $base || ! $path || ! str_starts_with($path, $base.DIRECTORY_SEPARATOR)) {
                $this->error('Fixture must be inside tests/Fixtures/PashtoPronunciation.');

                return self::FAILURE;
            }
            $text = file_get_contents($path);
        }
        if (! is_string($text) || $text === '' || mb_strlen($text) > 5000) {
            $this->error('Provide --text or an allowed --fixture containing 1–5000 characters.');

            return self::FAILURE;
        }
        $prepared = $pronunciation->prepare($text, 'ps', (string) $this->option('mode'));
        $audit = $pronunciation->auditRules('ps');
        $this->table(['Metric', 'Value'], [
            ['processing_version', $prepared['processing_version']],
            ['mode', $prepared['mode']],
            ['normalized_changed', $prepared['normalized_lyrics'] !== $text ? 'yes' : 'no'],
            ['derived_changed', $prepared['provider_lyrics'] !== $prepared['normalized_lyrics'] ? 'yes' : 'no'],
            ['matched_rule_ids', implode(',', $prepared['matched_rule_ids']) ?: 'none'],
            ['warnings', implode(',', $prepared['warnings']) ?: 'none'],
            ['input_sha256', hash('sha256', $text)],
            ['output_sha256', hash('sha256', $prepared['provider_lyrics'])],
            ['rules/duplicates/conflicts/invalid', implode('/', [$audit['total'], $audit['duplicates'], $audit['conflicts'], $audit['invalid']])],
        ]);
        if ($this->option('show-text')) {
            $this->line("Normalized:\n".$prepared['normalized_lyrics']);
            $this->line("Derived Singing Version:\n".$prepared['provider_lyrics']);
        }

        return self::SUCCESS;
    }
}
