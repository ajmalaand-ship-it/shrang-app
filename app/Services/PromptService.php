<?php

namespace App\Services;

use App\Services\AI\LyriaModeResolver;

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
     * Resolves the language-aware song policy to a target duration in seconds.
     */
    private function songDurationSeconds(string $language, ?string $pashtoMode = null): int
    {
        return LyriaModeResolver::song(
            $this->settings->get('lyria_song_mode'),
            $language,
            $pashtoMode
        )['duration_seconds'];
    }

    private array $languageLabels = [
        'ps' => 'Pashto',
        'fa_af' => 'Dari Persian as spoken in Afghanistan, with Afghan/Dari pronunciation and musical feeling',
        'fa_ir' => 'Iranian Farsi Persian, with Iranian pronunciation and musical feeling',
        'fa' => 'Dari Persian as spoken in Afghanistan, with Afghan/Dari pronunciation and musical feeling',
        'ur' => 'Urdu',
        'ar' => 'Arabic',
        'hi' => 'Hindi',
        'en' => 'English',
        'de' => 'German',
        'es' => 'Spanish',
        'fr' => 'French',
        'pt' => 'Portuguese',
        'ja' => 'Japanese',
        'ko' => 'Korean',
    ];

    private array $stylesByLanguage = [
        'ps' => [
            'pashto_folk' => 'Pashto folk',
            'attan_wedding' => 'Attan / wedding',
            'rubab_tabla' => 'Rubab and tabla',
            'slow_ghazal' => 'Slow Pashto ghazal',
            'sad_migration' => 'Sad migration song',
            'romantic' => 'Romantic',
            'patriotic' => 'Patriotic',
            'modern_emotional' => 'Modern emotional',
        ],
        'fa_af' => [
            'dari_ghazal' => 'Dari ghazal',
            'afghan_folk' => 'Afghan folk',
            'afghan_classical' => 'Afghan classical',
            'rubab_tabla' => 'Rubab and tabla',
            'romantic' => 'Romantic',
            'sad' => 'Sad and reflective',
            'modern_pop' => 'Modern Afghan pop',
        ],
        'fa_ir' => [
            'persian_classical' => 'Persian classical',
            'persian_ghazal' => 'Persian ghazal',
            'iranian_pop' => 'Iranian pop',
            'romantic' => 'Romantic',
            'sad' => 'Sad and reflective',
            'cinematic' => 'Cinematic',
        ],
        'fa' => [
            'dari_ghazal' => 'Dari ghazal',
            'afghan_folk' => 'Afghan folk',
            'afghan_classical' => 'Afghan classical',
            'rubab_tabla' => 'Rubab and tabla',
            'romantic' => 'Romantic',
            'sad' => 'Sad and reflective',
            'modern_pop' => 'Modern Afghan pop',
        ],
        'ur' => [
            'ghazal' => 'Ghazal',
            'qawwali' => 'Qawwali',
            'classical' => 'Classical',
            'romantic' => 'Romantic',
            'sad' => 'Sad',
            'pop' => 'Modern pop',
        ],
        'ar' => [
            'arabic_classical' => 'Arabic classical',
            'khaleeji' => 'Khaleeji',
            'romantic' => 'Romantic',
            'sad' => 'Sad',
            'pop' => 'Modern pop',
        ],
        'hi' => [
            'bollywood' => 'Bollywood',
            'classical' => 'Hindustani classical',
            'folk' => 'Indian folk',
            'romantic' => 'Romantic',
            'sad' => 'Sad and emotional',
            'devotional' => 'Devotional',
        ],
        'en' => [
            'pop' => 'Pop',
            'folk' => 'Folk',
            'rnb' => 'R&B / Soul',
            'cinematic' => 'Cinematic',
            'acoustic' => 'Acoustic',
            'sad' => 'Sad and emotional',
        ],
    ];

    public function getStylesForLanguage(string $language): array
    {
        if (in_array($language, ['de', 'es', 'fr', 'pt', 'ja', 'ko'], true)) {
            return ['pop' => 'Pop', 'ballad' => 'Ballad', 'acoustic' => 'Acoustic', 'rnb' => 'R&B', 'rock' => 'Rock'];
        }

        return $this->stylesByLanguage[$language] ?? $this->stylesByLanguage['en'];
    }

    public function buildSongPrompt(array $params): string
    {
        $lyrics = $params['lyrics'] ?? '';
        $language = $params['language'] ?? 'en';
        $title = $params['title'] ?? '';
        $style = $params['style'] ?? '';
        $voice = SongVoices::normalize($params['voice'] ?? null);
        $direction = $this->normalizeCreativeDirection((string) ($params['creative_direction'] ?? ''));
        $langLabel = $this->languageLabels[$language] ?? $language;
        $styleLabel = $this->getStylesForLanguage($language)[$style] ?? $style;
        $hints = $params['pronunciation_notes'] ?? $this->pronunciation->injectHints((string) ($params['original_lyrics'] ?? $lyrics), $language);
        $seconds = $this->songDurationSeconds($language, $params['generation_mode'] ?? null);
        $lengthPhrase = $seconds >= 180 ? 'about 3 minutes (around 180 seconds), a full-length song with intro, verses, chorus, and a bridge' : ($seconds >= 60 ? "about {$seconds} seconds" : 'about 30 seconds');
        $prompt = "Create an original song of {$lengthPhrase}.\n";
        $prompt .= "Language: {$langLabel}\n";
        if ($style) {
            $prompt .= "Music style: {$styleLabel}\n";
        }
        if (isset(SongVoices::PROMPTS[$voice])) {
            $prompt .= SongVoices::PROMPTS[$voice]."\n";
        } elseif (in_array($voice, ['male', 'female'], true)) {
            $voiceLabel = $voice === 'male' ? 'male vocal, male singer, male voice' : 'female vocal, female singer, female voice';
            $prompt .= "Voice: {$voiceLabel}\n";
            $prompt .= "Important: use a {$voice} singer only.\n";
        }
        if ($title) {
            $prompt .= "Title: {$title}\n";
        }
        if ($direction) {
            $prompt .= "Creative direction: {$direction}\n";
        }
        if ($language === 'ps') {
            $instructionsPath = resource_path('prompts/pashto-music-pronunciation.txt');
            if (! is_readable($instructionsPath) || ($instructions = file_get_contents($instructionsPath)) === false || trim($instructions) === '') {
                throw new \RuntimeException('Pashto vocal pronunciation instructions are unavailable.');
            }
            $prompt .= rtrim($instructions, "\r\n")."\n\n";
            $consistencyPath = resource_path('prompts/pashto-music-consistency.txt');
            if (! is_readable($consistencyPath) || ($consistency = file_get_contents($consistencyPath)) === false || trim($consistency) === '') {
                throw new \RuntimeException('Pashto pronunciation consistency instructions are unavailable.');
            }
            $prompt .= rtrim($consistency, "\r\n")."\n\n";
            $prompt .= "Retain the supplied words' native dialect, including retroflex consonant distinctions and natural consonant clusters.\n";
            $prompt .= "Begin singing the first supplied line immediately, within approximately two seconds; no long instrumental lead-in. Keep vocals prominent, clear and intelligible throughout the selected musical style, voice and duration.\n";
            $prompt .= "Diacritics and phonetic spellings guide pronunciation; do not normalize them away. Do not add spoken explanations. Interpret pronunciation notes only where consistent with these exact lyrics and context; never undo the user's manual spelling.\n";
        }
        $prompt .= "Lyrics:\n{$lyrics}\n";
        if ($hints) {
            $prompt .= "Pronunciation notes: {$hints}\n";
        }
        $prompt .= $language === 'ps'
            ? "Do not imitate any existing artist or song.\n"
            : "Sing the lyrics exactly as written. Do not translate or rewrite them. Do not imitate any existing artist or song.\n";
        $prompt .= "Target duration: {$lengthPhrase}.\n";

        return trim($prompt);
    }

    private function normalizeCreativeDirection(string $direction): string
    {
        $direction = preg_replace('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]+/u', ' ', $direction) ?? '';
        $direction = preg_replace('/\s+/u', ' ', $direction) ?? '';

        return trim($direction);
    }

    public function buildBedPrompt(array $params): string
    {
        $description = $params['lyrics'] ?? '';
        $language = $params['language'] ?? 'en';
        $mood = $params['mood'] ?? '';
        $purpose = $params['purpose'] ?? '';
        $langLabel = $this->languageLabels[$language] ?? $language;
        $prompt = "Create original instrumental background music. No vocals. No lyrics.\n";
        $prompt .= "Duration: up to 3 minutes (180 seconds).\n";
        if ($mood) {
            $prompt .= "Mood: {$mood}\n";
        }
        if ($purpose) {
            $prompt .= "Purpose: {$purpose}\n";
        }
        $prompt .= "Cultural/language inspiration: {$langLabel}\n";
        if ($description) {
            $prompt .= "Creative direction: {$description}\n";
        }
        $prompt .= "Keep the music smooth, clean, and suitable for use under narration or video. Do not imitate any existing work.\n";

        return trim($prompt);
    }

    public function buildCoverPrompt(array $params): string
    {
        $style=$params['style']??'painting';
        $mapped=match($style){'painting','watercolor','illustration'=>'artistic','photo_like'=>'photo','folk_art'=>'cultural',default=>$style};
        return $this->baseCoverPrompt([...$params,'style'=>$mapped,'text_on_cover'=>'none'])
            ."\nVisual style: ".$style.". Song context: ".json_encode(array_intersect_key($params,array_flip(['title','language','song_style','sound_description','mood'])),JSON_UNESCAPED_UNICODE)
            ."\nCreate artistic square 1:1 cover art suitable for music playback, sharing and reels. Absolutely NO text, letters, numbers, captions, typography, signatures, watermarks or logos anywhere in the image. No inappropriate, explicit or hateful imagery.";
    }

    private function baseCoverPrompt(array $params): string
    {
        $language = $params['language'] ?? 'en';
        $style = $params['style'] ?? 'artistic';
        $mood = $params['mood'] ?? '';
        $visualDir = trim($params['visual_direction'] ?? '');
        $visualTheme = trim($params['visual_theme'] ?? '');

        $langNames = [
            'ps' => 'Pashto',
            'fa_af' => 'Dari',
            'fa_ir' => 'Farsi',
            'fa' => 'Dari',
            'ur' => 'Urdu',
            'ar' => 'Arabic',
            'hi' => 'Hindi',
            'en' => 'English',
            'de' => 'German',
            'es' => 'Spanish',
            'fr' => 'French',
            'pt' => 'Portuguese',
            'ja' => 'Japanese',
            'ko' => 'Korean',
        ];

        $langLabel = $langNames[$language] ?? 'English';

        $styleMap = [
            'artistic' => 'artistic music album cover, painterly, expressive, premium streaming artwork',
            'photo' => 'photo-realistic cinematic scene, natural light, premium music artwork',
            'poetic' => 'poetic and symbolic, metaphorical imagery, emotional visual story',
            'cultural' => 'traditional cultural style, respectful, authentic, modern Afghan/regional music artwork',
            'cinematic' => 'modern cinematic, dramatic lighting, film-poster quality, premium composition',
            'minimal' => 'minimal and clean, elegant composition, strong focal subject, premium negative space',
            'dramatic' => 'dramatic emotional, intense, powerful imagery, high contrast, premium album artwork',
        ];

        $styleDesc = $styleMap[$style] ?? $styleMap['artistic'];

        $culture = '';
        if (in_array($language, ['ps', 'fa', 'fa_af', 'fa_ir', 'ur', 'ar'], true)) {
            $culture = "Reflect the cultural warmth and poetic spirit of {$langLabel} art through atmosphere, colour and setting, in a respectful modern way and without flags or cliches. ";
        }

        $prompt = 'A professional square music album artwork. ';
        $prompt .= "{$styleDesc}. ";
        if ($visualTheme) {
            $prompt .= "The artwork should depict this scene: {$visualTheme} ";
        }
        $prompt .= 'A single strong central subject with rich depth and cinematic lighting, composed so it still looks complete when cropped behind a vertical reel. ';
        if ($mood) {
            $prompt .= "Emotional mood: {$mood}. ";
        }
        $prompt .= $culture;
        if ($visualDir) {
            $prompt .= "Extra direction from the artist: {$visualDir}. ";
        }
        $prompt .= 'Pure painterly illustration with atmosphere, texture, light and shadow. ';
        $prompt .= 'The scene fills the entire square frame completely, edge to edge, with no border, no frame, and no blank margin.';

        return trim($prompt);
    }
}
