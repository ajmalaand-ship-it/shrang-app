<?php

namespace App\Services;

final class InterfaceCatalogue
{
    public static function allowsIdentical(string $group, string $key, ?string $locale = null): bool
    {
        if (in_array($group.'.'.$key, config('interface.locales.'.$locale.'.matching_terms', []), true)) {
            return true;
        }

        if ($group === 'seo') {
            return in_array($key, ['title_formats.title_shrang', 'title_formats.title_shrang_2'], true);
        }

        return $group === 'ui' && (
            preg_match('/\Acreate_v2\.languages\.[a-z_]+_native\z/', $key) === 1
            || in_array($key, [
                'home.brand', 'layouts_labels.shrang', 'player.whatsapp', 'player.facebook',
                'song_studio.audio_time', 'dashboard_text_labels.rarr', 'create_smart.occasion_tag',
                'interface_language_labels.pashto', 'interface_language_labels.dari',
                'interface_language_labels.urdu', 'interface_language_labels.hindi',
                'interface_language_labels.arabic', 'reel_name_labels.brand',
                'interface_language_labels.footer_arabic', 'interface_language_labels.footer_hindi', 'media_display.upload_size_and_change',
            ], true)
        );
    }
}
