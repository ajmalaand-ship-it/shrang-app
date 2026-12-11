<?php

namespace App\Services;

use App\Enums\Language;
use App\Enums\ScriptDirection;

class LanguageService
{
    /*
     * Music/content languages.
     *
     * fa_af = Dari Persian as used for Afghan/Dari song generation.
     * fa_ir = Iranian Farsi as used for Farsi song generation.
     * fa    = interface Farsi + legacy value for older clips/users.
     */
    public const SUPPORTED = ['ps', 'fa_af', 'fa_ir', 'ur', 'ar', 'hi', 'en', 'fa', 'de', 'es', 'fr', 'pt', 'ja', 'ko'];

    /*
     * Interface languages stay separate from music-generation languages.
     */
    public static function interfaceProfile(?string $locale = null): array
    {
        return config('interface.locales.'.($locale ?? app()->getLocale()), config('interface.locales.en'));
    }

    public static function usesTranslatedInterface(?string $locale = null): bool
    {
        $locale ??= app()->getLocale();

        return $locale !== 'en' && array_key_exists($locale, config('interface.locales'));
    }

    public function interfaceLocales(): array
    {
        return array_intersect_key(config('interface.locales'), ['en' => true] + $this->enabledInterfaceSettings());
    }

    public function enabledInterfaceSettings(): array
    {
        $request = app('request');
        $memoize = ! app()->runningInConsole() || app()->runningUnitTests() || $request->route() !== null;
        if ($memoize && $request->attributes->has('enabled_interface_languages')) {
            return $request->attributes->get('enabled_interface_languages');
        }

        $keys = [];
        foreach (array_diff(array_keys(config('interface.locales')), ['en']) as $code) {
            $keys['interface_language_'.$code] = $code;
        }
        $enabled = [];
        try {
            $rows = \App\Models\AdminSetting::query()->whereIn('key', array_keys($keys))->where('value', '1')->pluck('key');
            foreach ($rows as $key) {
                $enabled[$keys[$key]] = true;
            }
        } catch (\Illuminate\Database\QueryException $e) {
            // English remains available while the settings table is being installed.
            if (($e->errorInfo[1] ?? null) !== 1146 && ! str_contains($e->getMessage(), 'no such table: admin_settings')) {
                throw $e;
            }
        }
        if ($memoize) {
            $request->attributes->set('enabled_interface_languages', $enabled);
        }

        return $enabled;
    }

    public function setInterfaceEnabled(string $code, bool $enabled, ?string $actor = null): void
    {
        $key = 'interface_language_'.$code;
        \App\Models\AdminSetting::updateOrCreate(['key' => $key], [
            'value' => $enabled ? '1' : '0', 'cast' => 'bool', 'group' => 'language',
            'label' => 'Interface language '.$code, 'is_public' => false, 'updated_by' => $actor,
        ]);
        app('request')->attributes->remove('enabled_interface_languages');
    }

    public const GENERATION = ['ps', 'en', 'fa_af', 'fa_ir', 'ur', 'ar', 'hi', 'de', 'es', 'fr', 'pt', 'ja', 'ko'];

    public const RTL_LANGUAGES = ['ps', 'fa', 'fa_af', 'fa_ir', 'ur', 'ar'];

    public function resolve(string $code): string
    {
        $code = str_replace('-', '_', strtolower(trim($code)));

        return in_array($code, self::SUPPORTED, true)
            ? $code
            : config('app.locale', 'en');
    }

    public function resolveInterface(string $code): string
    {
        // The hyphenated interface locale is distinct from a legacy fa_ir song preference.
        $code = strtolower(trim($code));
        if (! array_key_exists($code, config('interface.locales'))) {
            $code = str_replace('-', '_', $code);
        }

        $code = in_array($code, ['fa_af', 'fa_ir'], true) ? 'fa' : $code;
        if ($code === 'en' || ! array_key_exists($code, config('interface.locales'))) {
            return 'en';
        }

        return isset($this->enabledInterfaceSettings()[$code]) ? $code : 'en';
    }

    public function getDirection(string $code): ScriptDirection
    {
        return (config('interface.locales.'.$code.'.direction') ?? ($this->isRtl($code) ? 'rtl' : 'ltr')) === 'rtl'
            ? ScriptDirection::Rtl
            : ScriptDirection::Ltr;
    }

    public function isRtl(string $code): bool
    {
        return in_array($code, self::RTL_LANGUAGES, true);
    }

    public function generationLanguages(): array
    {
        $original = __('ui.create_v2.languages', [], 'en');
        $names = array_replace($original, __('ui.create_v2.languages'));
        $languages = [];
        foreach (self::GENERATION as $code) {
            $languages[$code] = ['native' => $original[$code.'_native'], 'english' => $names[$code.'_english']];
        }

        return $languages;
    }

    public function supportedLanguages(): array
    {
        return Language::labelMap();
    }
}
