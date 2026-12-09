<?php

namespace App\Services;

final class ArabicCount
{
    private const PARAMETERS = [
        'counts.studio_regeneration_cost' => ['cost' => 'points', 'balance' => 'points'],
        'help.package_price' => ['credits' => 'points'],
        'seo.home.meta_title' => ['count' => 'languages'],
        'seo.home.meta_description' => ['count' => 'languages'],
        'pages.home.hero_sub' => ['count' => 'languages'],
        'pages.home.langs_title' => ['count' => 'languages_label'],
        'pages.home.pricing_sub' => ['bonus' => 'free_points_object'],
        'pages.home.hero_promise' => ['bonus' => 'free_points'],
        'pages.home.pricing_song_note' => ['credits' => 'points'],
        'pages.home.free_credits' => ['bonus' => 'points'],
        'pages.home.free_desc' => ['bonus' => 'free_points_object'],
        'pages.pricing.signup_offer' => ['bonus' => 'free_points'],
        'pages.pricing.free_beds' => ['beds' => 'tracks', 'credits' => 'points'],
        'pages.pricing.free_songs' => ['credits' => 'points'],
        'pages.pricing.free_intro' => ['bonus' => 'free_points_object'],
        'pages.about.about_languages_body' => ['count' => 'languages'],
        'pages.mail.welcome_credits' => ['credits' => 'free_points'],
        'pages.mail.welcome_pending' => ['bonus' => 'free_points_object'],
        'pages.mail.welcome_languages' => ['count' => 'languages'],
        'pages.mail.reset_expiry' => ['expireMinutes' => 'minutes'],
        'pages.mail.expiry_subject' => ['reminderDays' => 'days'],
        'pages.mail.expiry_message' => ['keepDays' => 'days'],
        'pages.checkout.line_item' => ['credits' => 'points'],
        'ui.auth.register_sub' => ['bonus' => 'free_points_object'],
        'ui.covers.credit_amount' => ['credits' => 'points'],
        'ui.covers.price' => ['credits' => 'points', 'balance' => 'points'],
        'ui.create_v2.uses_balance' => ['credits' => 'points', 'balance' => 'points'],
        'ui.create_v2.create_bed_for_credits' => ['credits' => 'points'],
        'ui.create_v2_text_labels.credit_count' => ['count' => 'points'],
        'ui.create_messages.creating_a_song_requires_cost_credits_you' => ['cost' => 'points', 'balance' => 'points'],
        'ui.create_messages.creating_background_music_requires_cost_credits_you' => ['cost' => 'points', 'balance' => 'points'],
        'ui.credits_messages.insufficient_credits_you_need_cost_credits_but' => ['cost' => 'points_object', 'balance' => 'points'],
        'ui.progress.length' => ['seconds' => 'seconds_label'],
        'ui.progress.minutes' => ['minutes' => 'minutes_label'],
        'ui.pricing_live.credits' => ['credits' => 'points'],
        'ui.pricing_live.package_songs' => ['songs' => 'songs'],
        'ui.pricing_live.daily' => ['limit' => 'reels'],
        'ui.pricing_live.reel_limit' => ['limit' => 'reels_object'],
        'ui.validation_messages.too_many_login_attempts_please_try_again' => ['seconds' => 'seconds'],
        'ui.verification_notices.pending' => ['credits' => 'free_points_object'],
        'ui.verification_notices.granted' => ['credits' => 'free_points'],
    ];

    public static function phrase(string $unit, int $count, ?string $displayCount = null): string
    {
        return trans_choice('counts.'.$unit, self::pluralCount($count), [
            'count' => $displayCount ?? number_format($count),
        ], 'ar');
    }

    public static function label(string $key, array $parameters): string
    {
        if (LanguageService::interfaceProfile()['plural'] === 'arabic') {
            foreach (self::PARAMETERS[$key] ?? [] as $name => $unit) {
                $count = str_replace(',', '', (string) ($parameters[$name] ?? ''));
                if (ctype_digit($count)) {
                    $parameters[$name] = self::phrase($unit, (int) $count);
                }
            }
        } elseif (LanguageService::interfaceProfile()['localized_counts'] ?? false) {
            foreach ($parameters as $name => $value) {
                if (is_int($value) || is_float($value)) {
                    $precision = is_int($value) || floor($value) === $value ? 0 : 2;
                    $parameters[$name] = InterfaceFormat::number($value, $precision);
                }
            }
        }

        if (LanguageService::interfaceProfile()['plural'] === 'arabic' && $key === 'pages.pricing.free_songs') {
            $songs = (int) $parameters['songs'];
            $parameters['songs'] = number_format($songs);

            return trans_choice($key, self::pluralCount($songs), $parameters);
        }

        return InterfaceFormat::agreeWithCounts(__($key, $parameters));
    }

    public static function points(?int $count, string $fallbackLabel, bool $group = false): string
    {
        if (LanguageService::interfaceProfile()['plural'] === 'arabic') {
            return $count === null ? '—' : self::phrase('points', $count);
        }

        return InterfaceFormat::agreeWithCounts(($group ? InterfaceFormat::number($count ?? 0) : $count).InterfaceFormat::countSeparator().__($fallbackLabel));
    }

    public static function choice(string $key, int $count, array $parameters = []): string
    {
        if (LanguageService::interfaceProfile()['plural'] === 'arabic') {
            $parameters['count'] = number_format($count);
            $count = self::pluralCount($count);
        } elseif (LanguageService::interfaceProfile()['localized_counts'] ?? false) {
            $parameters['count'] = InterfaceFormat::number($count);
        }

        return trans_choice($key, $count, $parameters);
    }

    private static function pluralCount(int $count): int
    {
        // Keep the full number on screen. Compound hundreds use the form of their final two digits.
        $ending = $count % 100;

        return $count >= 100 && $ending >= 3 ? $ending : $count;
    }

    public static function browserForms(string $unit): ?array
    {
        if (LanguageService::interfaceProfile()['plural'] !== 'arabic') {
            return null;
        }

        return array_map(fn (int $count) => self::phrase($unit, $count, ':count'), [0, 1, 2, 3, 11, 100]);
    }
}
