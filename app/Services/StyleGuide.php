<?php

namespace App\Services;

use App\Models\Clip;

final class StyleGuide
{
    public static function options(string $language): array
    {
        $prompt = app(PromptService::class);
        $styles = $language === 'ps' ? $prompt->pashtoOptions(forCreate: true)
            : ['' => __('ui.create_v2_text_labels.style_default')] + array_map(
                fn ($name) => __(config('song-style-labels')[$name]), $prompt->getStylesForLanguage($language)
            );
        if (isset($styles['fast_ghazal']) && ! app(AdminSettingsService::class)->threeMinuteAllowed($language)) {
            unset($styles['fast_ghazal']);
        }

        return $styles;
    }

    public static function catalog(string $locale): array
    {
        $pages = [];
        foreach (self::options(config("interface.locales.$locale.song_default")) as $key => $label) {
            $slug = match ($key) {
                '' => 'automatic',
                'modern_tappa' => 'tappa',
                'modern_chaharpareh' => $locale === 'ps' ? 'soft-pop' : 'modern-chaharpareh',
                'modern_ghazal', 'slow_ghazal', 'dari_ghazal', 'persian_ghazal' => 'ghazal',
                'modern_emotional', 'modern_pop', 'iranian_pop' => 'pop',
                'sad_migration' => 'sad',
                'attan_wedding' => 'attan',
                'classical' => $locale === 'hi' ? 'hindustani-classical' : 'classical',
                'folk' => $locale === 'hi' ? 'indian-folk' : 'folk',
                default => str_replace('_', '-', $key),
            };
            $pages[$slug] = compact('key', 'label');
        }

        return $pages;
    }

    public static function songUrl(Clip $clip, ?string $style): string
    {
        $locale = InterfaceLinks::playerLocale($clip);
        foreach (self::catalog($locale) as $slug => $option) {
            if ($option['key'] === $style) {
                return InterfaceLinks::route('styles.show', $slug, locale: $locale);
            }
        }

        return InterfaceLinks::route('styles.index', locale: $locale);
    }
}
