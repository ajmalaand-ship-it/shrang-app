<?php

namespace App\Services;

final class SongOccasions
{
    public const WORDS = [
        'birthday' => 'birthday|birth day|سالگرہ|سالگره|زادروز|تولد|کلیزه|کليزه|زوکړې ورځ|زېږون ورځ|عيد ميلاد|عيد الميلاد|जन्मदिन|सालगिरह',
        'wedding' => 'wedding|nikah|شادی|شادي|نکاح|عروسی|عروسي|واده|ودونه|زفاف|عرس|शादी|विवाह',
        'eid' => 'eid|عید|عيد|اختر|اختره|ईद',
        'mother' => 'mother[’\x27]?s day|ماؤں کا دن|ماں کا دن|روز مادر|د مور ورځ|عيد الأم|يوم الأم|मातृ दिवस|मातृदिवस',
        'lullaby' => 'lullaby|lullabies|لالایی|لالائی|لوری|لوري|زانګو|ځانګو|تهويدة|أغنية المهد|لोरी',
        'graduation' => 'graduation|فراغت|فارغ التحصیلی|فارغ التحصیلي|تخرج|दीक्षांत|स्नातक',
    ];

    public function __construct(private readonly AdminSettingsService $settings) {}

    public function detect(string $text): ?string
    {
        $text = preg_replace('/[\x{0640}\x{064B}-\x{065F}\x{0670}]/u', '', $text);
        foreach (self::WORDS as $occasion => $words) {
            if (preg_match('/(?<![\p{L}\p{M}])(?:'.$words.')(?![\p{L}\p{M}])/iu', $text)) {
                return $occasion;
            }
        }

        return null;
    }

    public static function defaults(): array
    {
        return [
            'default' => ['birthday'=>'Bright, happy, upbeat, celebratory', 'wedding'=>'Joyful, upbeat pop', 'eid'=>'Joyful, warm, festive',
                'mother'=>'Warm, tender, heartfelt', 'lullaby'=>'Soft and gentle', 'graduation'=>'Bright, uplifting, celebratory'],
            'ps' => ['wedding'=>'Joyful dhol and attan dance energy'],
            'ur' => ['wedding'=>'Joyful dholki and mehndi rhythms'],
            'hi' => ['wedding'=>'Joyful dholki and mehndi rhythms'],
            'ar' => ['wedding'=>'Joyful zaffa procession rhythms'],
        ];
    }

    public function direction(string $language, ?string $occasion): ?string
    {
        if (! isset(self::WORDS[$occasion])) {
            return null;
        }
        $language = $language === 'fa' ? 'fa_af' : $language;
        $map = $this->settings->get('writer_occasion_music', []);
        $defaults = self::defaults();

        return $map[$language][$occasion] ?? $defaults[$language][$occasion] ?? $map['default'][$occasion] ?? $defaults['default'][$occasion];
    }

    public function forLanguage(string $language): array
    {
        return array_map(fn ($key) => $this->direction($language, $key), array_combine(array_keys(self::WORDS), array_keys(self::WORDS)));
    }
}
