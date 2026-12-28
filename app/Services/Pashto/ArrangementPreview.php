<?php

namespace App\Services\Pashto;

use App\Services\AdminSettingsService;
use App\Services\LyricsFormatting;
use App\Services\PromptService;

/** Admin-only local replay using the job's saved marked words. Never request new readings. */
final class ArrangementPreview
{
    public function __construct(private AdminSettingsService $settings) {}

    public function forJob(array $metadata): ?array
    {
        if (isset($metadata['open_music'])) {
            $attempt = collect($metadata['song_outbound_attempts'] ?? [])->last();

            return isset($attempt['lyrics']) ? ['lyrics'=>$attempt['lyrics'], 'sections'=>[]] : null;
        }
        $saved = $metadata['pashto_singing'] ?? [];
        $seconds = (int) ($metadata['requested_duration'] ?? 0);
        if (empty($saved['after_dictionary']) || empty($saved['original']) || !in_array($seconds, [30,60,180], true)) {
            return null;
        }
        $source = SongShape::withoutHeading(LyricsFormatting::forSinging($saved['original']));
        $style = SongShape::pashtoStyle(PromptService::styleForReuse($metadata['style'] ?? '', null, 'ps'), $source, $seconds);
        $marked = $saved['after_dictionary'];
        if (SongShape::isTappa($style) || count(preg_split('/\R/u', $source)) !== count(preg_split('/\R/u', $marked))) {
            return null;
        }
        $controls = $this->settings->pashtoControls();
        $entries = array_column($saved['dictionary_words'] ?? [], null, 'word');
        $final = new FinalReadings;
        $protected = $final->protect($marked, $source, app(WordDictionary::class), $entries, pashto:true);
        $text = $final->restore(SingingLetters::spoken($protected, $entries, $controls['spoken_heh'], $controls));
        return SongShape::pashto($source, $text, $style, $seconds, $this->settings->lyricWordLimits()[$seconds], $this->settings->ghazalLimits());
    }
}
