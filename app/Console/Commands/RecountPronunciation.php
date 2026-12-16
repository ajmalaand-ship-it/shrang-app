<?php

namespace App\Console\Commands;

use App\Services\Pashto\WordDictionary;
use Illuminate\Console\Command;

final class RecountPronunciation extends Command
{
    protected $signature = 'shrang:recount-pronunciation';

    protected $description = 'Recount eligible poems for Pashto and Dari words waiting to learn';

    public function handle(): int
    {
        foreach (['ps' => 'Pashto', 'fa_af' => 'Dari'] as $language => $label) {
            $result = (new WordDictionary($language))->recountWaiting();
            $promoted = count($result['promoted']);
            $this->line("$label promoted $promoted, waiting {$result['waiting']}, hidden {$result['hidden']}");
            foreach ($result['promoted'] as $row) {
                $this->line("$row->word → $row->marked → $row->seen_count");
            }
        }

        return self::SUCCESS;
    }
}
