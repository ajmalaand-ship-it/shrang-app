<?php

namespace App\Services\Pashto;

use App\Jobs\GenerateSongJob;
use App\Models\GenerationJob;
use App\Services\GenerationOutcome;

final class PoemLearningLanguage
{
    public const MARKERS = ['ps' => 'ټډړږښګڼېۍځڅ', 'ur' => 'ٹڈڑےںھ'];

    public static function looksPashto(?string $poem): bool
    {
        if ($poem === null || trim($poem) === '') {
            return false;
        }

        $pashto = preg_match_all('/['.self::MARKERS['ps'].']/u', $poem);
        $urdu = preg_match_all('/['.self::MARKERS['ur'].']/u', $poem);

        // Require at least one Pashto marker and reject an Urdu majority among the language markers.
        return $pashto !== false && $urdu !== false && $pashto >= 1 && $pashto >= $urdu;
    }

    /** @return array<string, string> Rejected job IDs mapped to fingerprints of known originals. */
    public static function skippedJobs(): array
    {
        $skipped = [];
        $jobs = GenerationOutcome::live(GenerationJob::query())
            ->where('job_class', GenerateSongJob::class)
            ->whereNotNull('request_metadata->pashto_singing->original')
            ->select(['id', 'request_metadata->pashto_singing->original as learning_original']);

        foreach ($jobs->lazyById(200) as $job) {
            $poem = $job->learning_original;
            // Without a saved original there is no reliable language or provenance decision.
            if (! is_string($poem) || self::looksPashto($poem)) {
                continue;
            }
            $fingerprint = WordDictionary::poemFingerprint($poem);
            if ($fingerprint !== null) {
                $skipped[$job->id] = $fingerprint;
            }
        }

        return $skipped;
    }
}
