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

    public static function guestDestination(Request $request): string
    {
        if (! $request->isMethod('GET') || ! $request->hasSession()
            || ! $request->routeIs('create', 'interface.*.create', 'credits', 'gifts.create')) {
            return route('login');
        }

        // Prefer the clicked page over another tab's session history. Laravel
        // already stores the protected URL as the intended destination.
        $source = $request->headers->get('referer');
        if ($source === null) {
            [$locale] = self::split($request->session()->previousRoute());
        } elseif (str_starts_with($source, $request->root().'/')) {
            $locale = explode('/', trim(parse_url($source, PHP_URL_PATH), '/'), 2)[0];
        } else {
            return route('login');
        }

        if ($locale !== 'en' && isset(config('interface.locales')[$locale])
            && app(LanguageService::class)->resolveInterface($locale) === $locale) {
            return self::route('register', locale: $locale);
        }

        return route('login');
    }

    public static function playerCanonical(Clip $clip): string
    {
        return self::route('player.show', $clip->slug, locale: self::playerLocale($clip));
    }

    public static function playerLocale(Clip $clip): string
    {
        $language = $clip->language === 'fa' ? 'fa_af' : $clip->language;
        foreach (app(LanguageService::class)->interfaceLocales() as $locale => $interface) {
            if ($interface['song_default'] === $language) {
                return $locale;
            }
        }

        return 'en';
    }

    // Only public HTML routes participate. Never rewrite signed URLs, callbacks or workspace queries.
    private const PUBLIC_PAGES = [
        'styles.index', 'styles.show',
        'home', 'discover', 'player.show', 'pricing', 'help.index', 'help.topic', 'help.article',
        'about', 'support', 'terms', 'privacy', 'login', 'register', 'password.request',
    ];

    public const WORKSPACE_PAGES = [
        'dashboard', 'account', 'create', 'studio.show', 'credits', 'gifts.show', 'gifts.create',
        'progress.show', 'progress.edit', 'pricing.resume', 'verification.notice', 'song-language',
    ];

    private const FILTERS = ['q', 'page', 'type', 'sort', 'lang', 'language', 'mode', 'output', 'email', 'campaign'];

    public static function cleanQuery(Request $request, ?string $name): ?string
    {
        if (! in_array($name, [...self::PUBLIC_PAGES, 'password.reset', 'help.error'], true)) {
            return null;
        }

        // Preserve repeated keys, encoding and order exactly, including advertising IDs.
        $raw = (string) $request->server->get('QUERY_STRING');
        $parts = array_filter(explode('&', $raw), static function (string $part): bool {
            $key = urldecode(explode('=', $part, 2)[0]);

            return in_array($key, [...self::FILTERS, 'gclid', 'gbraid', 'wbraid', 'fbclid',
                'oppref', 'oppcref', 'oaiq_test_session_id', 'oaiq_test_pixel_id'], true)
                || str_starts_with($key, 'utm_');
        });
        $clean = implode('&', $parts);

        return $raw === $clean ? null : $clean;
    }

    public static function switchUrl(Request $request, string $locale): string
    {
        $route = $request->route();
        [, $name] = self::split($route?->getName());
        if (! $name || $route->isFallback || $name === 'lang.switch') {
            return self::route('home', locale: $locale);
        }

        if ($name === 'styles.show' && ! isset(StyleGuide::catalog($locale)[$route->parameter('slug')])) {
            return self::route('styles.index', locale: $locale);
        }

        $query = $request->query();
        if (in_array($name, self::WORKSPACE_PAGES, true)) {
            // Workspace pages share a path across interfaces.
            unset($query['ui']);
            if (! Route::has('interface.'.$locale.'.'.$name)) {
                $query['ui'] = $locale;
            }
        }

        return self::route($name, $route->parameters(), locale: $locale)
            .($query ? '?'.http_build_query($query) : '');
    }

    public static function legacyTarget(Request $request, string $locale): string
    {
        $home = self::route('home', locale: $locale);
        $return = $request->query()['return'] ?? null;
        if (! is_string($return) || ! str_starts_with($return, '/') || str_starts_with($return, '//')
            || preg_match('~[[:cntrl:]\\\\#]~', $return)
            || preg_match('~%|(?:^|/)\.{1,2}(?:/|$)|//~', explode('?', $return, 2)[0])) {
            return $home;
        }

        try {
            $page = Request::create($request->getSchemeAndHttpHost().$return);
            $route = Route::getRoutes()->match($page);
            [$source, $name] = self::split($route->getName());
            if (! in_array($name, [...self::PUBLIC_PAGES, 'create', 'dashboard', 'account', 'credits', 'studio.show'], true)
                || ($source !== 'en' && app(LanguageService::class)->resolveInterface($source) !== $source)) {
                return $home;
            }
            if ($name === 'styles.show' && (! isset(StyleGuide::catalog($source)[$route->parameter('slug')])
                || ! isset(StyleGuide::catalog($locale)[$route->parameter('slug')]))) {
                return $home;
            }
            if ($name === 'studio.show') {
                $clip = (new Clip)->resolveRouteBinding($route->parameter('clip'));
                if (! $clip || ! $request->user()?->can('view', $clip)) {
                    return $home;
                }
            }
            if ($name === 'player.show') {
                $clip = Clip::publiclyAvailable()->where('slug', $route->parameter('slug'))->first();
                if (! $clip || ! app(DiscoverService::class)->canPlay($clip)) {
                    return $home;
                }
            }
            if (in_array($name, ['help.topic', 'help.article'], true)) {
                $topic = \App\Models\HelpTopic::where('slug', $route->parameter('topic'))->first();
                if (! $topic || ($name === 'help.article' && ! $topic->articles()
                    ->where('slug', $route->parameter('article'))->published()->whereIn('locale', ['en', $locale])->exists())) {
                    return $home;
                }
            }
            $query = self::cleanQuery($page, $name) ?? $page->server->get('QUERY_STRING');
            if (! self::localized($name)) {
                $query = http_build_query($page->only(['lang', 'mode', 'filter', 'page', 'seconds', 'fresh', 'order', 'cancelled', 'from']));
            }

            return self::route($name, $route->parameters(), locale: $locale).($query ? '?'.$query : '');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\InvalidArgumentException) {
            return $home;
        }
    }

    public static function alternates(Request $request): array
    {
        [, $name] = self::split($request->route()?->getName());
        if ($request->attributes->get('interface_preview') || ! in_array($name, self::PUBLIC_PAGES, true)) {
            return [];
        }

        $parameters = $request->route()->parameters();
        $parameters += match ($name) {
            'discover' => $request->only(['page', 'q', 'type', 'sort', 'lang', 'language']),
            'help.index' => $request->only(['q']),
            'register' => $request->only(['lang', 'mode']),
            default => [],
        };
        $links = [];
        foreach (app(LanguageService::class)->interfaceLocales() as $code => $language) {
            if ($name === 'styles.show' && ! isset(StyleGuide::catalog($code)[$parameters['slug']])) {
                continue;
            }
            $links[$code] = self::route($name, $parameters, locale: $code);
        }

        return $links + ['x-default' => $links['en'] ?? reset($links)];
    }

    public static function rememberAfterSignIn(Request $request): void
    {
        $choice = $request->session()->pull('interface_auth_choice');
        if (is_string($choice) && app(LanguageService::class)->resolveInterface($choice) === $choice) {
            $request->user()->update(['preferred_language' => $choice]);
        }
    }
}
