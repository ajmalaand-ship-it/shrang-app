<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Lang;
use NumberFormatter;

final class InterfaceFormat
{
    public static function number(int|float $value, int $decimals = 0): string
    {
        if (in_array(app()->getLocale(), ['en', 'ps', 'ur', 'fa', 'ar', 'hi'], true) || ! class_exists(NumberFormatter::class)) {
            return number_format($value, $decimals);
        }

        $formatter = new NumberFormatter(app()->getLocale(), NumberFormatter::DECIMAL);
        $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $decimals);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $decimals);

        return $formatter->format($value) ?: number_format($value, $decimals);
    }

    public static function price(int $cents, string $currency): string
    {
        if (app()->getLocale() !== 'en' && class_exists(NumberFormatter::class)) {
            $formatter = new NumberFormatter(in_array(app()->getLocale(), ['ps', 'ur', 'fa', 'ar', 'hi'], true) ? 'en_US' : app()->getLocale(), NumberFormatter::CURRENCY);
            if ($amount = $formatter->formatCurrency($cents / 100, strtoupper($currency))) {
                return $amount;
            }
        }

        return '$'.self::number($cents / 100, 2);
    }

    public static function date(CarbonInterface $date, string $pattern, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        if (in_array($locale, ['fa', 'ar', 'hi'], true)) {
            $months = __('dates.months', [], $locale);
            $monthAndYear = $months[$date->month - 1].' '.$date->year;

            return in_array($pattern, ['F Y', 'M Y'], true) ? $monthAndYear : $date->day.' '.$monthAndYear;
        }

        if (in_array($locale, ['ps', 'ur'], true) && in_array($pattern, ['M j, Y', 'd M Y'], true)) {
            $pattern = 'j F Y';
        }

        return $date->copy()->locale($locale)->translatedFormat($pattern);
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
