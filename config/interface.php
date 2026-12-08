<?php

return [
    // A new language is disabled until an administrator turns it on.
    'locales' => [
        'en' => [
            'song_default' => 'en',
            'name' => 'English', 'short' => 'EN', 'brand' => 'Shrang', 'direction' => 'ltr',
            'font' => 'Inter, sans-serif', 'number' => 'en_US', 'date' => 'carbon', 'plural' => 'standard',
        ],
        'ps' => [
            'song_default' => 'ps',
            'name' => 'پښتو', 'admin_name' => 'Pashto', 'account_name' => 'پښتو — Pashto',
            'brand' => 'شرنګ', 'direction' => 'rtl', 'font' => 'Vazirmatn, sans-serif',
            'number' => 'en_US', 'date' => 'day_first', 'plural' => 'standard',
            'error_view' => 'errors.pashto', 'preview_in_english' => true, 'permission_document' => 'en',
        ],
        'fa' => [
            'song_default' => 'fa_af',
            'name' => 'دری / فارسی', 'admin_name' => 'Dari', 'brand' => 'شرنگ', 'direction' => 'rtl',
            'font' => 'Vazirmatn, sans-serif', 'number' => 'en_US', 'date' => 'months', 'plural' => 'standard',
            'error_view' => 'errors.dari', 'display_package_names' => true, 'group_create_counts' => true,
        ],
        'ur' => [
            'song_default' => 'ur',
            'name' => 'اردو', 'admin_name' => 'Urdu', 'brand' => 'شرنگ', 'direction' => 'rtl',
            'font' => 'Noto Nastaliq Urdu, Vazirmatn, Tahoma, sans-serif',
            'font_preload' => 'css/urdu/noto-nastaliq-urdu.woff2',
            'number' => 'en_US', 'date' => 'day_first', 'plural' => 'standard',
            'error_view' => 'errors.urdu', 'preview_key' => 'interface_admin.urdu_preview',
            'display_package_names' => true, 'group_create_counts' => true,
        ],
        'ar' => [
            'song_default' => 'ar',
            'name' => 'العربية', 'admin_name' => 'Arabic', 'brand' => 'شرنغ', 'direction' => 'rtl',
            'font' => 'Vazirmatn, sans-serif', 'number' => 'en_US', 'date' => 'months', 'plural' => 'arabic',
            'error_view' => 'errors.arabic', 'localized_not_found' => true, 'display_package_names' => true,
            'group_character_counts' => true,
        ],
        'hi' => [
            'song_default' => 'hi',
            'name' => 'हिन्दी', 'admin_name' => 'Hindi', 'brand' => 'श्रंग', 'direction' => 'ltr',
            'font' => 'Inter, Noto Sans Devanagari, Mangal, sans-serif',
            'number' => 'en_US', 'date' => 'months', 'plural' => 'standard',
            'auth_brand' => 'Shrang', 'legal_direction' => 'rtl',
            'error_view' => 'errors.hindi', 'localized_not_found' => true, 'display_package_names' => true,
            'group_create_counts' => true, 'group_character_counts' => true, 'create_count_units' => true,
            'font_preload' => 'css/hindi/noto-sans-devanagari.woff2',
        ],
        'es' => [
            'song_default' => 'es',
            'name' => 'Español', 'admin_name' => 'Spanish', 'lowercase_language_in_sentences' => true, 'brand' => 'Shrang', 'direction' => 'ltr',
            'font' => 'Inter, sans-serif', 'number' => 'en_US', 'date' => ['day' => 'j \d\e F \d\e Y', 'month' => 'F \d\e Y'], 'plural' => 'standard',
            'localized_not_found' => true, 'group_create_counts' => true, 'group_character_counts' => true, 'create_count_units' => true,
            'matching_terms' => [
                'ui.music_style_labels.pop', 'ui.music_style_labels.rock', 'ui.music_style_labels.r_b',
                'ui.home_package_names.Starter', 'ui.home_package_names.Creator', 'ui.home_package_names.Pro', 'ui.home_package_names.Studio',
                'ui.song_studio.reel_tab', 'ui.pricing_labels.credit_cost_reel', 'ui.progress.kind.reel',
                'ui.progress.languages.ur', 'ui.progress.languages.hi', 'ui.progress.minutes',
                'ui.create_v2.languages.ur_english', 'ui.create_v2.languages.hi_english',
                'ui.create_v2.experimental_length_experimental', 'ui.studio.timeline_reel', 'ui.studio.asset_reel',
                'ui.dashboard.chip_reel', 'ui.help.no', 'ui.dashboard_text_labels.clip', 'ui.dashboard_text_labels.clip_count',
                'ui.music_style_labels.ghazal', 'ui.music_style_labels.qawwali', 'ui.music_style_labels.khaleeji', 'ui.music_style_labels.bollywood',
                'ui.interface_language_labels.en', 'ui.create_lengths.3min', 'ui.create_sound_chips.rubab',
                'ui.create_sound_chips.sitar', 'ui.create_sound_chips.qanun', 'ui.create_sound_chips.darbuka',
                'ui.create_sound_chips.piano', 'ui.create_bed_languages.urdu', 'ui.create_bed_languages.hindi',
            ],
        ],
    ],
];
