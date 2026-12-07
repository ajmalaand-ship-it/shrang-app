<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Lang;
use NumberFormatter;

final class InterfaceFormat
{
    public static function number(int|float $value, int $decimals = 0): string
    {
        if (app()->getLocale() === 'en' || ! class_exists(NumberFormatter::class)) {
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
            $formatter = new NumberFormatter(app()->getLocale(), NumberFormatter::CURRENCY);
            if ($amount = $formatter->formatCurrency($cents / 100, strtoupper($currency))) {
                return $amount;
            }
        }

        return '$'.self::number($cents / 100, 2);
    }

    public static function date(CarbonInterface $date, string $pattern): string
    {
        return $date->copy()->locale(app()->getLocale())->translatedFormat($pattern);
    }

    public static function named(string $key, string $fallback): string
    {
        return Lang::has($key) ? __($key) : $fallback;
    }
}
