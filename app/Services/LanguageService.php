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
    public const INTERFACE = ['en', 'ps', 'fa'];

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
        $code = str_replace('-', '_', strtolower(trim($code)));

        return in_array($code, self::INTERFACE, true)
            ? $code
            : 'en';
    }

    public function getDirection(string $code): ScriptDirection
    {
        return in_array($code, self::RTL_LANGUAGES, true)
            ? ScriptDirection::Rtl
            : ScriptDirection::Ltr;
    }

    public function isRtl(string $code): bool
    {
        return in_array($code, self::RTL_LANGUAGES, true);
    }

    public function supportedLanguages(): array
    {
        return Language::labelMap();
    }
}
