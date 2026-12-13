<?php

namespace App\Services;

use App\Models\Clip;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

final class InterfaceLinks
{
    public static function split(?string $name): array
    {
        if (str_starts_with($name ?? '', 'interface.')) {
            [, $locale, $base] = explode('.', $name, 3);

            return [$locale, $base];
        }

        return ['en', $name];
    }

    public static function localized(?string $name): bool
    {
        return $name !== null && Route::has('interface.ps.'.$name);
    }

    public static function route(string $name, mixed $parameters = [], bool $absolute = true, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $translated = 'interface.'.$locale.'.'.$name;

        return route($locale !== 'en' && Route::has($translated) ? $translated : $name, $parameters, $absolute);
    }

    public static function playerCanonical(Clip $clip): string
    {
        $language = $clip->language === 'fa' ? 'fa_af' : $clip->language;
        foreach (app(LanguageService::class)->interfaceLocales() as $locale => $interface) {
            if ($interface['song_default'] === $language) {
                return self::route('player.show', $clip->slug, locale: $locale);
            }
        }

        return self::route('player.show', $clip->slug, locale: 'en');
    }

    public static function alternates(Request $request): array
    {
        [, $name] = self::split($request->route()?->getName());
        if ($request->attributes->get('interface_preview') || ! in_array($name, [
            'home', 'discover', 'player.show', 'pricing', 'help.index', 'help.topic', 'help.article',
            'about', 'support', 'terms', 'privacy', 'login', 'register',
        ], true)) {
            return [];
        }

        $parameters = $request->route()->parameters();
        if ($name === 'discover' && ($page = filter_var($request->query('page'), FILTER_VALIDATE_INT)) > 1) {
            $parameters['page'] = $page;
        }
        $links = [];
        foreach (app(LanguageService::class)->interfaceLocales() as $code => $language) {
            $links[$code] = self::route($name, $parameters, locale: $code);
        }

        return $links + ['x-default' => $links['en']];
    }

    public static function rememberAfterSignIn(Request $request): void
    {
        $choice = $request->session()->pull('interface_auth_choice');
        if (is_string($choice) && app(LanguageService::class)->resolveInterface($choice) === $choice) {
            $request->user()->update(['preferred_language' => $choice]);
        }
    }
}
