<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Lang;
use NumberFormatter;

final class InterfaceFormat
{
    public static function number(int|float $value, int $decimals = 0): string
    {
        if (config('interface.locales.'.app()->getLocale().'.number') === 'en_US' || ! class_exists(NumberFormatter::class)) {
            return number_format($value, $decimals);
        }

        $formatter = new NumberFormatter(config('interface.locales.'.app()->getLocale().'.number', app()->getLocale()), NumberFormatter::DECIMAL);
        $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $decimals);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $decimals);

        return $formatter->format($value) ?: number_format($value, $decimals);
    }

    public static function agreeWithCounts(string $text): string
    {
        $units = LanguageService::interfaceProfile()['singular_count_units'] ?? [];
        if ($units === []) {
            return $text;
        }

        $pattern = '/(?<![\d.,]|\d\h)([01]\h+)('.implode('|', array_map(fn ($word) => preg_quote($word, '/'), array_keys($units))).')\b/u';

        return preg_replace_callback($pattern, fn ($match) => $match[1].$units[$match[2]], $text) ?? $text;
    }

    public static function price(int $cents, string $currency): string
    {
        $usdSuffix = LanguageService::interfaceProfile()['usd_suffix'] ?? null;
        if ($usdSuffix !== null && strtoupper($currency) === 'USD') {
            return self::number($cents / 100, 2).$usdSuffix;
        }

        if (app()->getLocale() !== 'en' && class_exists(NumberFormatter::class)) {
            $formatter = new NumberFormatter(config('interface.locales.'.app()->getLocale().'.number', app()->getLocale()), NumberFormatter::CURRENCY);
            if ($amount = $formatter->formatCurrency($cents / 100, strtoupper($currency))) {
                return $amount;
            }
        }

        return '$'.self::number($cents / 100, 2);
    }

    public static function date(CarbonInterface $date, string $pattern, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $format = LanguageService::interfaceProfile($locale)['date'];
        if (is_array($format)) {
            $pattern = $format[in_array($pattern, ['F Y', 'M Y'], true) ? 'month' : 'day'];
        }
        if ($format === 'months') {
            $months = __('dates.months', [], $locale);
            $monthAndYear = $months[$date->month - 1].' '.$date->year;

            return in_array($pattern, ['F Y', 'M Y'], true) ? $monthAndYear : $date->day.' '.$monthAndYear;
        }

        if ($format === 'day_first' && in_array($pattern, ['M j, Y', 'd M Y'], true)) {
            $pattern = 'j F Y';
        }

        return $date->copy()->locale($locale)->translatedFormat($pattern);
    }

    public static function pageTitle(string $title, bool $appendBrand = false): string
    {
        $profile = LanguageService::interfaceProfile();
        if (isset($profile['title_separator'])) {
            $brand = $profile['brand'];
            if ($title === $brand || str_starts_with($title, $brand.$profile['title_separator'])
                || str_ends_with($title, $profile['title_separator'].$brand)) {
                return $title;
            }

            return $title.$profile['title_separator'].$brand;
        }

        return $appendBrand ? $title.' '.__('ui.layouts_labels.shrang') : $title;
    }

    public static function countSeparator(): string
    {
        return LanguageService::interfaceProfile()['count_separator'] ?? ' ';
    }

    public static function labelColon(): string
    {
        return LanguageService::interfaceProfile()['label_colon'] ?? ':';
    }

    public static function navigationArrow(bool $forward): string
    {
        return $forward === self::isRtl() ? '←' : '→';
    }

    public static function navigationLabel(string $key, bool $forward): string
    {
        $label = __($key);

        return self::isRtl() ? str_replace(['←', '→'], self::navigationArrow($forward), $label) : $label;
    }

    private static function isRtl(): bool
    {
        return app(LanguageService::class)->getDirection(app()->getLocale())->value === 'rtl';
    }

    public static function named(string $key, string $fallback): string
    {
        return Lang::has($key) ? __($key) : $fallback;
    }
}
