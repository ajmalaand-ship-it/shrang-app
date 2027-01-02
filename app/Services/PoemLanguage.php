<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

final class PoemLanguage
{
    // Whole words only. Shared words alone are not enough to change a language.
    private const WORDS = [
        'ps' => 'زه زما ستا زموږ ستاسو پښتو یم راغلی جوند نن سره لپاره څنګه وطنه لرم ته چې دی په مې کې ده دې د زړه ژوند خپل خو مینه شپه رڼا ښکلی جانانه',
        'ur' => 'میں ہوں نہیں مجھے تمہاری کا کی کے اور سے کو ہے میرے یہ ہیں تم میرا تھا تمہیں رہا میری لیکن دل',
        'fa' => 'میخواهم میکنم میشود است هست هستم نیست را از برای به در با این آن می من تو شود بود دارم هستی هستند خانه مرا که اگر روز روی یک توی ستاره قلبم دوست دلم باران عشق رویا شب',
        'ar' => 'أنا نحن أنت هو هي هذا هذه ذلك الذي التي إلى على في من لا يا بين قلبي تحت كل كان إن الليل أحبك قمر نور السماء صباح جميل حبيبي لقد سوف لنا هنا والقمر',
        'en' => 'the and with that this these those my your our you are is was were through when where what how not from have will can all for we me she they he of in to it shines sky sun light love heart stars night moon morning river dream walks wind home world hello bright rain again i am a song sing words about walk dreams under over trees fields blue water green quiet along beyond day see go feel breathe free still tomorrow fall falls comes back into dancing hope life like beautiful down time hear every never up keeps singing waiting past us them here there carry across mountain brings',
        'fr' => 'le la les des une un et dans mon mes ma pour ton cœur coeur sous avec sur qui que est sont nous vous je tu il elle du pas aux au de se en ciel soleil brille nuit lune étoiles amour bonjour toujours lumière vent mer monde chanson chante chanteur arbre rivière rêve rêves chemin matin soir jour maison ville vie jamais encore toi moi quand joli jolie bleu bleue petite marche',
        'de' => 'der die das den dem des ein eine und ich du er wir mit mein meine dein ist sind über unter auf durch für im es zu wie wenn nicht von am in uns herz sonne scheint nacht mond sterne liebe himmel licht wind heute welt lied morgen träume blumen wasser fluss geht weht dich mir bei tag immer wieder wege feld schön',
        'es' => 'el la los las un una de del en con que por para bajo y mi mis tu yo te es soy se al como donde eres cada corazón cielo sol brilla noche luna estrellas amor luz siempre canta quiero viento hola mundo canción casa mar río siento sueño vida día mañana camino agua flores sobre sin hermosa azul hasta está',
        'pt' => 'o os as uma um de do da dos das em no na com que para por sob e meu minha seus você eu sou é são como não ao coração céu sol brilha noite lua estrelas amor luz sempre canta quero vento olá mundo canção casa mar rio sinto sonho vida dia manhã caminho água flores sobre sem linda azul está pelo pela seu nosso saudade',
        'roman' => 'zma zama sta staa zmong zamong staso za yaw yawa sara meena mina khkule khkuli zra zrah watan jaanana janana da pa ke de ye yam ta che chi raasha rasha kha khkala kawi janan daasay spogmay pashto pukhto pakhto laram kawom shpa spogmai',
    ];

    private function evidence(string $text): ?string
    {
        $text = mb_strtolower(LyricsCharacterCount::withoutMarks($text));
        $letters = preg_replace('/[^\p{L}]/u', '', $text);
        $n = mb_strlen($letters);
        if (! $n) {
            return null;
        }
        foreach (['hi' => '/\p{Devanagari}/u', 'ko' => '/\p{Hangul}/u', 'ja' => '/[\p{Hiragana}\p{Katakana}\p{Han}]/u'] as $lang => $script) {
            if (preg_match_all($script, $letters) > $n / 2
                && ($lang !== 'ja' || preg_match('/[\p{Hiragana}\p{Katakana}]/u', $letters))) {
                return $lang;
            }
        }
        $arabic = preg_match_all('/\p{Arabic}/u', $letters) > $n / 2;
        if ($arabic) {
            $markers = Pashto\PoemLearningLanguage::MARKERS;
            if (preg_match('/['.$markers['ps'].']|ئ(?!\p{L})/u', $text)) {
                return 'ps';
            }
            if (preg_match('/\b(?:زما|ستا|زموږ|پښتو|لپاره|راغلی|زه|یم|چې|مې|کې)\b/u', $text)) {
                return 'ps';
            }
            if (preg_match('/[ٹڈڑںھ]|\b(?:ہے|ہیں|میں|مجھے)\b/u', $text)) {
                return 'ur';
            }
            if (preg_match('/[ةإأ]/u', $letters) && ($n < 30 || preg_match_all('/[ةإأ]/u', $letters) > 1) && ! preg_match('/[پچژگکی]/u', $letters)) {
                return 'ar';
            }
        }
        $words = array_unique(preg_split('/[^\p{L}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY));
        $scores = [];
        foreach (self::WORDS as $language => $tokens) {
            if ($arabic !== in_array($language, ['ps', 'fa', 'ur', 'ar'], true)) {
                continue;
            }
            $scores[$language] = count(array_intersect($words, explode(' ', $tokens)));
        }
        arsort($scores);
        $best = array_key_first($scores);
        [$top,$second] = array_values($scores);
        if ($top <= $second) {
            return null;
        }
        if ($arabic) {
            if ($best === 'ur' && array_intersect($words, ['میرا', 'میری', 'تمہیں', 'نہیں', 'ہوں'])) {
                return 'ur';
            }
            if ($best === 'fa') {
                if (array_intersect($words, ['هستم', 'نیست', 'هستند', 'دارم', 'میخواهم', 'میکنم', 'می‌شود', 'میشود'])) {
                    return 'fa';
                }
                if (! array_intersect($words, ['است', 'هست', 'را', 'از', 'برای', 'به', 'در', 'با', 'این', 'آن', 'می', 'من', 'تو', 'شود', 'بود', 'هستی', 'مرا', 'که', 'یک', 'دلم', 'قلبم'])) {
                    return null;
                }
            }

            return $top >= 2 ? $best : null;
        }
        if ($best === 'roman') {
            return $top >= 3 && array_intersect($words, ['zma', 'zama', 'sta', 'staa', 'zmong', 'zamong', 'pashto', 'pukhto', 'pakhto', 'zra', 'janana', 'yam']) ? 'ps' : null;
        }

        return $top >= 3 && $top >= $second + 2 ? $best : null;
    }

    public function detect(string $text): ?string
    {
        $body = preg_replace('/\[[^\]\r\n]*\]|^\h*(?:title\s*:.*|(?:intro|outro|verse|chorus|bridge|refrain)\h*\d*\h*:?)\h*$/imu', '', $text);
        $lines = array_filter(preg_split('/\R/u', $body), fn ($line) => preg_match('/\p{L}/u', $line));
        $counts = array_count_values(array_filter(array_map($this->evidence(...), $lines)));
        arsort($counts);
        if (count($counts) > 1) {
            return reset($counts) > count($lines) / 2 ? array_key_first($counts) : null;
        }
        if ($counts && reset($counts) > count($lines) / 2) {
            return array_key_first($counts);
        }

        return $this->evidence($body);
    }

    public function decide(string $text, string $selected, ?string $locale, ?string $country, ?string $choice = null): array
    {
        $detected = $this->detect($text);
        $target = $detected;
        if ($detected === 'fa') {
            $target = match (true) {
                in_array($selected, ['fa', 'fa_af', 'fa_ir'], true) => $selected,
                $locale === 'fa-ir' => 'fa_ir',
                $locale === 'fa' => 'fa_af',
                strtoupper((string) $country) === 'IR' => 'fa_ir',
                strtoupper((string) $country) === 'AF' => 'fa_af',
                default => null,
            };
        }
        $override = in_array($choice, LanguageService::SUPPORTED, true) && $choice === $selected;
        $ask = ! $override && $detected === 'fa' && ! $target;
        $language = $override ? $selected : ($target ?? $selected);

        return compact('selected', 'detected', 'language', 'override', 'ask');
    }

    public function forUser(string $text, string $selected, $user, ?string $choice = null): array
    {
        return $this->decide($text, $selected, app()->getLocale(), $user->last_country ?: $user->signup_country, $choice);
    }

    public function guard(string $text, string $language, string $prompt, array $decision): void
    {
        $expected = $this->decide($text, $language, null, null);
        if ($decision['language'] !== $language || (! $decision['override'] && ($expected['ask'] || $expected['language'] !== $language))) {
            throw new \LogicException('Song language differs from the words.');
        }
        $instructions = explode("Lyrics:\n", $prompt, 2)[0];
        if (preg_match('/^Language: ([^\r\n]+)/m', $instructions, $match)
            && trim($match[1]) !== app(PromptService::class)->songLanguageLabel($language)) {
            throw new \LogicException('Song request language differs from the resolved language.');
        }
    }

    public function resolve(array &$input, string $text, string $selected, $user): array
    {
        $decision = $this->forUser($text, $selected, $user, $input['language_choice'] ?? null);
        if ($decision['ask']) {
            throw ValidationException::withMessages(['lyrics' => __('poem_language.ask')]);
        }
        $language = $decision['language'];
        if (isset($input['language_from'])) {
            $decision['selected'] = $input['language_from'];
        }
        $changed = $language !== $selected || isset($input['language_from']) || isset($input['language_choice']);
        $style = $input['style'] ?? '';
        if ($changed && $style !== '') {
            $available = match ($style) {
                'tappa' => ($language === 'ps' && $user?->isAdmin()
                    && in_array((int) ($input['song_length'] ?? 180), Pashto\OpenMusic::mangayLengths($user), true))
                    || isset(app(PromptService::class)->createChoices($language)[$style]),
                'recitation' => PromptService::canRecite($user, $language),
                Pashto\OpenMusic::QAWWALI => $language === 'ur' || ($language === 'ps' && !PromptService::restrictedStyle($style, $user, $language)),
                'free_music', 'voice_only', 'logari', Pashto\OpenMusic::MANGAY => !PromptService::restrictedStyle($style, $user, $language),
                default => isset(app(PromptService::class)->createChoices($language)[$style]),
            };
            if (! $available) {
                $input['style'] = '';
            }
        }
        $input['language'] = $language;

        return $decision;
    }
}
