<?php

namespace App\Services\AI;

interface LyricsProviderInterface
{
    /** Text is ephemeral; callers must never log it or the prompt. */
    public function write(string $prompt, string $model, float $timeout): array;
}
