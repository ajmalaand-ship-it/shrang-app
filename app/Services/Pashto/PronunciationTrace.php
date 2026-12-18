<?php

namespace App\Services\Pashto;

/** Request-local, opt-in. Never store preview text in settings or job metadata. */
final class PronunciationTrace
{
    public array $changes = [];

    public function record(string $rule, string $before, string $after): void
    {
        if ($before === $after) {
            return;
        }
        $a = WordDictionary::words($before);
        $b = WordDictionary::words($after);
        if ($a === $b || count($a) !== count($b)) {
            $this->changes[] = [$rule, $before, $after];

            return;
        }
        foreach ($a as $i => $word) {
            if ($word !== $b[$i]) {
                $this->changes[] = [$rule, $word, $b[$i]];
            }
        }
    }
}
