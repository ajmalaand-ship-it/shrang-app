<?php

namespace App\Services;

use App\Models\User;
use App\Services\Pashto\OpenMusic;
use App\Services\AI\LyriaModeResolver;
use App\Services\Pashto\SongShape;
use App\Services\Pashto\Clean;
use App\Services\Pashto\KabuliDari;

class PromptService
{
    public static function canRecite(?User $user, mixed $language): bool
    {
        return $user && in_array($language, ['ps', 'fa_af', 'fa_ir'], true)
            && ($user->isAdmin() || app(AdminSettingsService::class)->recitationPublic());
    }

    public static function restrictedStyle(mixed $style, ?User $user, mixed $language): bool
    {
        if (is_string($style) && strcasecmp(trim($style), 'logari') === 0) {
            return $style !== 'logari' || $language !== 'ps' || !$user?->isAdmin() || !OpenMusic::mangayLengths($user);
        }
        if (in_array($style,Pashto\Automatic::SIMPLE,true)) return $language!=='ps' || !Pashto\Automatic::enabled($user);
        if ($language === 'ps' && is_string($style) && strcasecmp(trim($style), OpenMusic::QAWWALI) === 0) {
            return $style !== OpenMusic::QAWWALI || !Pashto\Qawwali::lengths($user);
        }
        if (is_string($style) && strcasecmp(trim($style), OpenMusic::MANGAY) === 0) {
            return $style !== OpenMusic::MANGAY || $language !== 'ps' || !OpenMusic::mangayLengths($user);
        }
        return is_string($style) && strcasecmp(trim($style), 'recitation') === 0
            && ($style !== 'recitation' || ! self::canRecite($user, $language));
    }

    public static function styleForReuse(?string $style, ?User $user, ?string $language): string
    {
        if ($language==='ps' && Pashto\Automatic::enabled($user)) {
            if (in_array($style, ['tappa', 'logari'], true) && $user->isAdmin()) return $style;
            if (in_array($style,['slow_ghazal','fast_ghazal'],true)) return 'modern_ghazal';
            if (in_array($style,['romantic','sad_migration','love','sad'],true)) return '';
            if (in_array($style,Pashto\Automatic::SIMPLE,true)) return $style;
        }
        if ($language === 'ps' && !in_array($style, [OpenMusic::MANGAY,OpenMusic::QAWWALI], true) && !in_array($style, self::PASHTO_CHOICES, true)) {
            return '';
        }
        return self::restrictedStyle($style, $user, $language) ? '' : ($style ?? '');
    }

    public function __construct(private readonly AdminSettingsService $settings) {}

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

    private const IRANIAN_SOUNDS = [
        '' => 'Choose an Iranian sound that suits the words.',
        'iranian_pop' => 'Iranian pop with a clear vocal melody, bright synths and a warm bass line.',
        'persian_fusion' => 'Traditional Persian singing with tar or santur, piano, strings and soft modern beats.',
        'persian_classical' => 'Classical Persian avaz with expressive vocal ornaments and tar.',
        'persian_ghazal' => 'Persian ghazal with lyrical singing and delicate santur.',
        'six_eight' => 'Joyful Iranian 6/8 party and wedding music with keyboard and percussion.',
        'bandari' => 'Energetic southern Iranian dance music with distinctive Bandari rhythms and melodies.',
        'iranian_folk' => 'Warm, earthy Iranian folk with dotar and kamancheh.',
        'persian_rap' => 'Rhythmic Persian rap over a modern hip-hop beat with a catchy hook.',
        'romantic' => 'Tender Iranian love song with intimate vocals and soft piano.',
        'sad' => 'Quiet, wistful Iranian singing with gentle piano and strings.',
        'cinematic' => 'Cinematic Iranian vocals with sweeping orchestral strings.',
    ];

    private const FREE_ARRANGEMENT = [
        'hi' => [
            'bhangra' => 'Energetic Punjabi bhangra with dhol, tumbi and festive vocals.',
        ],
        'fa_ir' => self::IRANIAN_SOUNDS,
        'pt' => [
            '' => 'Choose a Portuguese-language sound that suits the words.',
            'pop' => 'Contemporary pop with bright synths and a catchy vocal melody.',
            'bossa_nova' => 'Soft Brazilian bossa nova with nylon-string guitar, gentle percussion and intimate vocals.',
            'ballad' => 'A tender ballad with expressive vocals, piano and warm strings.',
            'acoustic' => 'Warm acoustic guitar with natural, close vocals.',
            'rnb' => 'Smooth R&B with soulful vocals, mellow keys and a deep bass groove.',
            'rock' => 'Energetic rock with electric guitar riffs, live drums and powerful vocals.',
        ],
        'es' => [
            '' => 'Choose a Spanish-language sound that suits the words.',
            'pop' => 'Contemporary pop with bright synths and a catchy vocal melody.',
            'reggaeton' => 'Modern reggaeton with a dembow rhythm and a catchy hook.',
            'ballad' => 'An intimate ballad with expressive vocals, piano and warm strings.',
            'salsa' => 'Lively salsa with bright brass, piano montuno and congas.',
            'cumbia' => 'Joyful cumbia with accordion, güira and a steady cumbia rhythm.',
            'merengue' => 'Fast, festive merengue with accordion and tambora.',
            'flamenco' => 'Spanish flamenco with flamenco guitar, palmas and passionate vocals.',
            'acoustic' => 'Warm acoustic guitar with natural, close vocals.',
            'rnb' => 'Smooth R&B with soulful vocals, mellow keys and a deep bass groove.',
            'rock' => 'Energetic rock with electric guitar riffs, live drums and powerful vocals.',
        ],
        'ar' => [
            '' => 'Choose an Arabic sound that suits the words.',
            'pop' => 'Contemporary Arabic pop with bright synths and a catchy vocal melody.',
            'khaleeji' => 'Khaleeji singing with lilting Gulf rhythms, oud and hand drums.',
            'tarab' => 'Classic Egyptian and Levantine tarab with expressive vocal phrasing, oud, qanun and lush strings.',
            'egyptian_popular' => 'Lively Egyptian street pop with tabla, accordion and a catchy rhythm.',
            'arabic_classical' => 'Classical Arabic singing with ornate maqam melodies, oud and qanun.',
            'dabke' => 'Joyful Levantine wedding and party dabke with a mijwiz-style melody and strong drums.',
            'maghrebi' => 'Warm, danceable North African music with a touch of raï and Gnawa-style percussion.',
            'nasheed' => 'Spiritual Arabic nasheed with voices and light percussion only, no melodic instruments.',
            'arabic_rap' => 'Rhythmic Arabic rap over a modern hip-hop beat with a catchy hook.',
            'romantic' => 'Tender Arabic love song with intimate vocals and soft strings.',
            'sad' => 'Melancholy Arabic singing with plaintive oud and gentle strings.',
        ],
    ];

    public static function usesFreeArrangement(string $language, string $style = ''): bool
    {
        // An automatic entry enables the whole language. Otherwise only listed styles opt in.
        return isset(self::FREE_ARRANGEMENT[$language]['']) || isset(self::FREE_ARRANGEMENT[$language][$style]);
    }

    private array $stylesByLanguage = [
        'ps' => [
            'slow_ghazal' => 'Slow Pashto ghazal',
            'fast_ghazal' => 'Fast Ghazal',
            'modern_ghazal' => 'Modern Ghazal',
            'tappa' => 'Folk Tappa',
            'modern_tappa' => 'Modern Tappa',
            'charbeta' => 'Charbeta',
            'badala' => 'Badala',
            'attan_wedding' => 'Attan',
            'wedding_song' => 'Wedding song',
            'pashto_folk' => 'Pashto folk',
            'rubab_tabla' => 'Rubab and tabla',
            'modern_emotional' => 'Modern Pashto',
            'lullaby' => 'Lullaby',
            'sad_migration' => 'Sad migration song',
            'romantic' => 'Romantic',
            'patriotic' => 'Patriotic',
        ],
        'fa_af' => [
            'dari_ghazal' => 'Dari ghazal',
            'fast_ghazal' => 'Fast Ghazal',
            'afghan_folk' => 'Afghan folk',
            'afghan_classical' => 'Afghan classical',
            'rubab_tabla' => 'Rubab and tabla',
            'romantic' => 'Romantic',
            'sad' => 'Sad and reflective',
            'modern_pop' => 'Modern Afghan pop',
        ],
        'fa_ir' => [
            'iranian_pop' => 'Iranian pop',
            'persian_fusion' => 'Persian fusion',
            'persian_classical' => 'Persian classical',
            'persian_ghazal' => 'Persian ghazal',
            'six_eight' => 'Iranian 6/8',
            'bandari' => 'Bandari',
            'iranian_folk' => 'Iranian folk',
            'persian_rap' => 'Persian rap',
            'romantic' => 'Iranian love song',
            'sad' => 'Quiet Iranian ballad',
            'cinematic' => 'Iranian cinematic',
        ],
        'fa' => [
            'dari_ghazal' => 'Dari ghazal',
            'fast_ghazal' => 'Fast Ghazal',
            'afghan_folk' => 'Afghan folk',
            'afghan_classical' => 'Afghan classical',
            'rubab_tabla' => 'Rubab and tabla',
            'romantic' => 'Romantic',
            'sad' => 'Sad and reflective',
            'modern_pop' => 'Modern Afghan pop',
        ],
        'ur' => [
            'ghazal' => 'Ghazal',
            'fast_ghazal' => 'Fast Ghazal',
            'qawwali' => 'Qawwali',
            'classical' => 'Classical',
            'romantic' => 'Romantic',
            'sad' => 'Sad',
            'pop' => 'Modern pop',
        ],
        'pt' => [
            'pop' => 'Pop',
            'bossa_nova' => 'Bossa Nova',
            'ballad' => 'Ballad',
            'acoustic' => 'Acoustic',
            'rnb' => 'R&B',
            'rock' => 'Rock',
        ],
        'es' => [
            'pop' => 'Pop',
            'reggaeton' => 'Reggaeton',
            'ballad' => 'Ballad',
            'salsa' => 'Salsa',
            'cumbia' => 'Cumbia',
            'merengue' => 'Merengue',
            'flamenco' => 'Flamenco',
            'acoustic' => 'Acoustic',
            'rnb' => 'R&B',
            'rock' => 'Rock',
        ],
        'ar' => [
            'pop' => 'Modern pop',
            'khaleeji' => 'Khaleeji',
            'tarab' => 'Tarab',
            'egyptian_popular' => 'Egyptian popular',
            'arabic_classical' => 'Arabic classical',
            'dabke' => 'Dabke',
            'maghrebi' => 'Maghrebi',
            'nasheed' => 'Nasheed',
            'arabic_rap' => 'Arabic rap',
            'romantic' => 'Arabic romantic',
            'sad' => 'Arabic sad',
        ],
        'hi' => [
            'bollywood' => 'Bollywood',
            'bhangra' => 'Bhangra',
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

    public function createChoices(string $language): array
    {
        $labels = config('song-style-labels');

        return $language === 'ps' ? $this->pashtoOptions(forCreate: true)
            : array_map(fn ($label) => __($labels[$label]), $this->getStylesForLanguage($language));
    }

    public function getStylesForLanguage(string $language): array
    {
        if (in_array($language, ['de', 'fr', 'ja', 'ko'], true)) {
            return ['pop' => 'Pop', 'ballad' => 'Ballad', 'acoustic' => 'Acoustic', 'rnb' => 'R&B', 'rock' => 'Rock'];
        }

        if (in_array($language, SongShape::CHAHARPAREH_LANGUAGES, true)) {
            return $this->stylesByLanguage[$language] + SongShape::CHAHARPAREH;
        }

        return $this->stylesByLanguage[$language] ?? $this->stylesByLanguage['en'];
    }

    public function styleTranslation(string $language, string $style): ?string
    {
        if ($language === 'ps' && $style === 'logari') return 'automatic.logari';
        if ($language==='ps' && in_array($style,Pashto\Automatic::SIMPLE,true)) return 'automatic.'.$style;
        if ($language === 'ps' && $style === OpenMusic::MANGAY) return 'ui.music_style_labels.ps_sitar_mangay';
        if ($language === 'ps' && $style === OpenMusic::QAWWALI) return 'ui.music_style_labels.qawwali';
        $styles = $this->getStylesForLanguage($language);
        if ($language === 'ps' && isset($styles[$style])) {
            return 'ui.music_style_labels.ps_'.($style === 'modern_chaharpareh' ? 'soft_pop' : $style);
        }

        return config('song-style-labels')[$styles[$style] ?? $style] ?? null;
    }

    public const PASHTO_CHOICES = [
        'modern_ghazal', 'modern_emotional', 'modern_chaharpareh',
        'slow_ghazal', 'fast_ghazal', 'modern_tappa', 'attan_wedding', 'rubab_tabla',
        'romantic', 'sad_migration', 'wedding_song', 'patriotic',
    ];

    public function pashtoOptions(bool $forCreate = false, bool $mangay = false): array
    {
        $options = ['' => __('ui.music_style_labels.ps_automatic')];
        $keys = self::PASHTO_CHOICES;
        if ($mangay && !$forCreate) array_splice($keys, array_search('attan_wedding', $keys, true) + 1, 0, ['logari']);
        if ($mangay) array_splice($keys, array_search('rubab_tabla', $keys, true) + 1, 0, [OpenMusic::MANGAY]);
        foreach ($keys as $key) {
            $options[$key] = __($this->styleTranslation('ps', $key));
        }

        return $options;
    }

    public const GHAZAL_OPENING = 'Open with a short vocal alaap, no instrumental intro.';

    public function songIntro(int $seconds, bool $ghazal = false, string $style = '', string $language = 'ps'): ?string
    {
        if ($ghazal && $seconds === 180 && $language !== 'fa_ir') {
            $pace = $style === 'fast_ghazal'
                ? 'Use a moderately faster pace, lighter tabla and shorter vocal phrases, never rushed.'
                : 'Use a slow, unhurried pace.';
            return 'Use the full 180 seconds. '.$pace.' '.self::GHAZAL_OPENING.' '
                .'Sing in flowing phrases shaped by the poem’s meter. '
                .'Connect syllables naturally, sustain expressive vowels and ornament lightly without blurring consonants or shifting word stress. '
                .'Follow the written sections in order. [Refrain] is always the same single line; never mix lines between sections. '
                .'Keep the opening melody recognizable. Sing the closing couplet once, then fade. Leave labels unsung.';
        }
        if (self::usesFreeArrangement($language, $style)) {
            return "Use the full {$seconds} seconds. Sing only the supplied words in order. Keep one text per label. Do not sing labels or the title. Avoid a long empty ending.";
        }

        if ($seconds === 180) {
            return 'The lead singer starts the first line within the first 5 seconds. Sing every line in order. Spread the lyrics over the whole song. After the last line, end within 5 seconds.';
        }

        if (in_array($seconds, [30, 60], true)) {
            return "Use the full {$seconds} seconds. Start singing the first line within the first 2–3 seconds.".($seconds === 30 ? ' Strong rhythm and energy from the start, keeping the chosen instruments, mood and tempo.' : '')." No instrumental intro, breaks or outro. Sing each line in order exactly as written. Do not add any repeats.";
        }

        return null;
    }

    public static function chaharparehDirection(string $style, int $seconds, ?string $voice, string $language = 'ps'): string
    {
        if ($style === 'modern_chaharpareh') {
            $music = 'Keyboard, soft beat, light strings and a short rubab touch.';
        } else {
            [$region, $instruments] = match ($language) {
                'fa_af' => ['Afghan Dari', 'rubab and tar lead the melody, light dayereh'],
                'fa' => ['Dari Persian', 'rubab and tar lead the melody, light dayereh'],
                'ur' => ['Urdu', 'rubab and sitar lead the melody, light dholak'],
                default => ['Pashto', 'rubab leads the melody, light dholak and tabla'],
            };
            $music = "A song-like {$region} nazm, not a ghazal: steady rhythmic beat from the start, {$instruments}, "
                .'a simple clear memorable melody, little ornamentation, no slow free-rhythm parts, no harmonium lead. Medium tempo.';
        }
        $closing = $seconds === 180;
        $voice = SongVoices::normalize($voice);
        $singing = in_array($voice, ['duet', 'choir'], true) ? " {$voice}." : '';

        if ($language === 'ps' && $style === 'modern_chaharpareh') {
            return \App\Services\Pashto\Prompt::modernDirection('nazm')
                .' Sing each line once, as one connected flowing phrase. Each stanza is a verse; never mix lines between stanzas. Leave the labels unsung.'.$singing;
        }

        return $music.' Start [Intro] with about 5 seconds of instrumental music. Play a short phrase at each [Instrumental]. '
            .'Sing each line once, as one connected flowing phrase. Each stanza is a verse; never mix lines between stanzas. '
            .($closing ? 'Finish the last stanza fully before the closing. Repeat only the first stanza at [Closing]. '
                : 'Finish the last stanza fully before the outro. No closing repeat. ')
            .'Keep [Outro] short, at most 5 seconds. Leave the labels unsung.'.$singing;
    }

    public static function poemReadingStyle(string $language, ?string $voice, int $seconds): string
    {
        $name = match ($language) {
            'ps' => 'Pashto', 'fa_af' => 'Dari', 'fa_ir' => 'Farsi',
        };

        return "Poem narration in {$name}. One {$voice} voice simply narrates the poem in {$name}, with feeling, in a natural speaking voice. Not singing. Soft music in the background. The voice begins after 2–3 seconds; short music pause between parts.\n"
            ."Duration: {$seconds} seconds.";
    }

    public function songLanguageLabel(string $language): string
    {
        if ($language === 'fa_af') {
            return KabuliDari::SINGER;
        }

        return $language === 'fa_ir'
            ? 'Iranian Farsi with a standard Tehran accent'
            : ($this->languageLabels[$language] ?? $language);
    }

    public function buildSongPrompt(array $params): string
    {
        $lyrics = Clean::withoutTatweel($params['lyrics'] ?? '');
        $language = $params['language'] ?? 'en';
        $title = $params['title'] ?? '';
        $style = $params['style'] ?? '';
        $voice = SongVoices::normalize($params['voice'] ?? null);
        $langLabel = $this->songLanguageLabel($language);
        $musicStyle = $style === 'fast_ghazal' ? ($language === 'ur' ? 'ghazal' : 'dari_ghazal') : $style;
        $styleLabel = $this->getStylesForLanguage($language)[$musicStyle] ?? $style;
        $seconds = $this->songDurationSeconds($language, $params['generation_mode'] ?? null);
        if ($style === 'recitation') {
            return \App\Services\Pashto\Prompt::withLyrics(self::poemReadingStyle($language, $voice, $seconds)
                .($language === 'fa_af' ? "\n".KabuliDari::SINGER : ''), $lyrics,
                (string) ($params['creative_direction'] ?? ''));
        }
        $ghazal = $params['ghazal'] ?? false;
        $chaharpareh = SongShape::isChaharpareh($style, $language);
        $lengthPhrase = match (true) {
            self::usesFreeArrangement($language, $style), $ghazal, $chaharpareh => "{$seconds} seconds",
            $seconds >= 180 => 'about 3 minutes (around 180 seconds), a full-length song with intro, verses, chorus, and a bridge',
            default => "about {$seconds} seconds",
        };
        $prompt = "Create an original song of {$lengthPhrase}.\n";
        $prompt .= "Language: {$langLabel}\n";
        if (self::usesFreeArrangement($language, $style)) {
            $sounds = self::FREE_ARRANGEMENT[$language];
            $sound = $sounds[$style] ?? $sounds[''];
            $prompt .= "Music style: {$sound} Arrange the music freely.\n";
        } elseif ($style) {
            $prompt .= "Music style: {$styleLabel}\n";
        }
        if ($chaharpareh) {
            $prompt .= self::chaharparehDirection($style, $seconds, $voice, $language)."\n";
        }
        if (! $chaharpareh && isset(SongVoices::PROMPTS[$voice])) {
            $prompt .= SongVoices::PROMPTS[$voice]."\n";
        } elseif (in_array($voice, ['male', 'female'], true)) {
            $voiceLabel = $voice === 'male' ? 'male vocal, male singer, male voice' : 'female vocal, female singer, female voice';
            $prompt .= "Voice: {$voiceLabel}\n";
            $prompt .= "Important: use a {$voice} singer only.\n";
        }
        if ($title) {
            $prompt .= "Title: {$title}\n";
        }
        $prompt .= self::creativeDirectionLine((string) ($params['creative_direction'] ?? ''));
        $intro = $chaharpareh ? null : $this->songIntro($seconds, $ghazal, $style, $language);
        if ($intro !== null) {
            $prompt .= $intro."\n";
        }
        $prompt .= "Lyrics:\n{$lyrics}\n";
        $prompt .= "Sing the lyrics exactly as written. Do not translate or rewrite them. Do not imitate any existing artist or song.\n";
        $prompt .= "Target duration: {$lengthPhrase}.\n";

        return trim($prompt);
    }

    public static function creativeDirectionLine(string $direction): string
    {
        $direction = preg_replace('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]+/u', ' ', $direction) ?? '';
        $direction = preg_replace('/\s+/u', ' ', $direction) ?? '';

        $direction = trim($direction);

        return $direction ? "Creative direction: {$direction}\n" : '';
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
