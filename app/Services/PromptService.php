<?php
namespace App\Services;
class PromptService
{
    private PronunciationService $pronunciation;
    private AdminSettingsService $settings;
    public function __construct(PronunciationService $pronunciation, AdminSettingsService $settings)
    {
        $this->pronunciation = $pronunciation;
        $this->settings = $settings;
    }

    /**
     * Resolves the admin-selected song mode to a target duration in seconds.
     */
    private function songDurationSeconds(): int
    {
        return match ($this->settings->get("lyria_song_mode", "dev_pro_60")) {
            "dev_clip_30", "vertex_002_30" => 30,
            "dev_pro_180", "vertex_lyria3_pro" => 180,
            default => 60,
        };
    }
    private array $languageLabels = [
        'ps' => 'Pashto',
        'fa' => 'Dari/Farsi',
        'ur' => 'Urdu',
        'ar' => 'Arabic',
        'hi' => 'Hindi',
        'en' => 'English',
    ];
    private array $stylesByLanguage = [
        'ps' => [
            'pashto_folk'     => 'Pashto folk',
            'attan_wedding'   => 'Attan / wedding',
            'rubab_tabla'     => 'Rubab and tabla',
            'slow_ghazal'     => 'Slow Pashto ghazal',
            'sad_migration'   => 'Sad migration song',
            'romantic'        => 'Romantic',
            'patriotic'       => 'Patriotic',
            'modern_emotional'=> 'Modern emotional',
        ],
        'fa' => [
            'classical_persian' => 'Classical Persian',
            'afghan_folk'       => 'Afghan folk',
            'ghazal'            => 'Ghazal',
            'pop'               => 'Modern pop',
            'romantic'          => 'Romantic',
            'sad'               => 'Sad and reflective',
        ],
        'ur' => [
            'ghazal'     => 'Ghazal',
            'qawwali'    => 'Qawwali',
            'classical'  => 'Classical',
            'romantic'   => 'Romantic',
            'sad'        => 'Sad',
            'pop'        => 'Modern pop',
        ],
        'ar' => [
            'arabic_classical' => 'Arabic classical',
            'khaleeji'         => 'Khaleeji',
            'romantic'         => 'Romantic',
            'sad'              => 'Sad',
            'pop'              => 'Modern pop',
        ],
        'hi' => [
            'bollywood'  => 'Bollywood',
            'classical'  => 'Hindustani classical',
            'folk'       => 'Indian folk',
            'romantic'   => 'Romantic',
            'sad'        => 'Sad and emotional',
            'devotional' => 'Devotional',
        ],
        'en' => [
            'pop'       => 'Pop',
            'folk'      => 'Folk',
            'rnb'       => 'R&B / Soul',
            'cinematic' => 'Cinematic',
            'acoustic'  => 'Acoustic',
            'sad'       => 'Sad and emotional',
        ],
    ];
    public function getStylesForLanguage(string $language): array
    {
        return $this->stylesByLanguage[$language] ?? $this->stylesByLanguage['en'];
    }
    public function buildSongPrompt(array $params): string
    {
        $lyrics    = $params['lyrics'] ?? '';
        // Strip invisible Unicode control/format characters from prompt only
        // Original lyrics in DB and display are never modified
        $lyrics    = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x{00AD}]/u', '', $lyrics);
        $language  = $params['language'] ?? 'en';
        $title     = $params['title'] ?? '';
        $style     = $params['style'] ?? '';
        $voice     = $params['voice'] ?? '';
        $direction = $params['creative_direction'] ?? '';
        $langLabel = $this->languageLabels[$language] ?? $language;
        $hints = $this->pronunciation->injectHints($lyrics, $language);
        $seconds = $this->songDurationSeconds();
        $lengthPhrase = $seconds >= 180 ? "about 3 minutes (around 180 seconds), a full-length song with intro, verses, chorus, and a bridge" : ($seconds >= 60 ? "about {$seconds} seconds" : "about 30 seconds");
        $prompt  = "Create an original song of {$lengthPhrase}.\n";
        $prompt .= "Language: {$langLabel}\n";
        if ($style) $prompt .= "Music style: {$style}\n";
        if ($voice && $voice !== 'no_preference') {
            $voiceLabel = $voice === 'male' ? 'male vocal, male singer, male voice' : 'female vocal, female singer, female voice';
            $prompt .= "Voice: {$voiceLabel}\n";
            $prompt .= "Important: use a {$voice} singer only.\n";
        }
        if ($title) $prompt .= "Title: {$title}\n";
        if ($direction) $prompt .= "Creative direction: {$direction}\n";
        $prompt .= "Lyrics:\n{$lyrics}\n";
        if ($hints) $prompt .= "Pronunciation notes: {$hints}\n";
        $prompt .= "Sing the lyrics exactly as written. Do not translate or rewrite them. Do not imitate any existing artist or song.\n";
        $prompt .= "Target duration: {$lengthPhrase}.\n";
        return trim($prompt);
    }
    public function buildBedPrompt(array $params): string
    {
        $description = $params['lyrics'] ?? '';
        $language    = $params['language'] ?? 'en';
        $mood        = $params['mood'] ?? '';
        $purpose     = $params['purpose'] ?? '';
        $langLabel   = $this->languageLabels[$language] ?? $language;
        $prompt  = "Create original instrumental background music. No vocals. No lyrics.\n";
        $prompt .= "Duration: up to 3 minutes (180 seconds).\n";
        if ($mood)    $prompt .= "Mood: {$mood}\n";
        if ($purpose) $prompt .= "Purpose: {$purpose}\n";
        $prompt .= "Cultural/language inspiration: {$langLabel}\n";
        if ($description) $prompt .= "Creative direction: {$description}\n";
        $prompt .= "Keep the music smooth, clean, and suitable for use under narration or video. Do not imitate any existing work.\n";
        return trim($prompt);
    }
    public function buildCoverPrompt(array $params): string
    {
        $title     = trim($params['title'] ?? '');
        $lyrics    = trim($params['lyrics'] ?? '');
        $language  = $params['language'] ?? 'en';
        $style     = $params['style'] ?? 'artistic';
        $mood      = $params['mood'] ?? '';
        $visualDir = trim($params['visual_direction'] ?? '');

        $langNames = [
            'ps' => 'Pashto',
            'fa' => 'Dari/Farsi',
            'ur' => 'Urdu',
            'ar' => 'Arabic',
            'hi' => 'Hindi',
            'en' => 'English',
        ];

        $langLabel = $langNames[$language] ?? 'English';

        $styleMap = [
            'artistic'  => 'artistic music album cover, painterly, expressive, premium streaming artwork',
            'photo'     => 'photo-realistic cinematic scene, natural light, premium music artwork',
            'poetic'    => 'poetic and symbolic, metaphorical imagery, emotional visual story',
            'cultural'  => 'traditional cultural style, respectful, authentic, modern Afghan/regional music artwork',
            'cinematic' => 'modern cinematic, dramatic lighting, film-poster quality, premium composition',
            'minimal'   => 'minimal and clean, elegant composition, strong focal subject, premium negative space',
            'dramatic'  => 'dramatic emotional, intense, powerful imagery, high contrast, premium album artwork',
        ];

        $styleDesc = $styleMap[$style] ?? $styleMap['artistic'];

        $lyricsExcerpt = '';
        if ($lyrics) {
            $lines = array_filter(array_map('trim', explode("\n", $lyrics)));
            $lyricsExcerpt = implode(' / ', array_slice($lines, 0, 3));
        }

        $prompt  = "Create a professional square music album cover image for Shrang.\n";
        $prompt .= "Style: {$styleDesc}.\n";
        $prompt .= "Composition: strong central visual subject, clean readable silhouette, rich depth, suitable for a vertical social-media reel background.\n";
        $prompt .= "The artwork should look complete when cropped or blurred behind a vertical 9:16 reel.\n";

        if ($mood) {
            $prompt .= "Mood: {$mood}.\n";
        }

        if ($title) {
            $prompt .= "The song title is only for context, not for rendering text: {$title}.\n";
        }

        if ($lyricsExcerpt) {
            $prompt .= "Lyric themes for visual inspiration only: {$lyricsExcerpt}.\n";
        }

        if ($visualDir) {
            $prompt .= "User visual direction: {$visualDir}.\n";
        }

        if (in_array($language, ['ps', 'fa', 'ur', 'ar'], true)) {
            $prompt .= "Cultural context: This is for a {$langLabel} music piece. ";
            $prompt .= "Use respectful, modern, culturally appropriate poetic imagery. ";
            $prompt .= "Avoid stereotypes, flags-as-background clichés, and generic exotic fantasy.\n";
        }

        $prompt .= "Strict negative instructions: no text, no words, no letters, no calligraphy, no typography, no captions, no logo, no watermark, no signature.\n";
        $prompt .= "Strict border instructions: no white border, no frame, no blank margin, no poster border, no paper edge, no empty white padding. Fill the entire square image edge to edge.\n";
        $prompt .= "Avoid distorted faces, extra fingers, malformed instruments, low-quality artifacts, and cluttered composition.\n";
        $prompt .= "Square format, high quality, professional music album artwork, polished and ready for cover and reel use.\n";

        return trim($prompt);
    }
}
