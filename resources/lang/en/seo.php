<?php

$brand = config('interface.locales.en.brand');

return [
    'titles' => [
    'studio_title' => ':title — Studio',
    'create_title' => 'Create a song',
    ],
    'home' => [
        'meta_title' => "AI Song Maker – Turn Poetry into Music | {$brand}",
        'meta_description' => 'Turn your poems or lyrics into songs with vocals and music. Choose your language, style and voice.',
    ],
    'descriptions' => [
        'create' => 'Write your own lyrics or let Shrang write them. Then make a song.',
        'progress_show' => 'Follow the progress of your song, cover, or reel.',
        'studio_show' => 'Play and download your song. Make a cover or reel.',
        'dashboard' => 'Find your songs and reels and open them in Studio.',
        'discover' => 'Discover songs made with Shrang.',
        'player_show' => 'Listen to :title on Shrang.',
        'pricing' => 'See what songs, covers, and reels cost with Shrang credits.',
        'help_index' => 'Find answers about making, downloading, and managing songs on Shrang.',
        'help_topic' => 'Read Shrang help articles about :topic.',
        'help_article' => 'Find answers in Shrang Help: :title.',
        'about' => 'Learn how Shrang turns your words into songs in your language.',
        'support' => 'Contact the Shrang team for help with your account or songs.',
        'terms' => 'Read the terms for using Shrang.',
        'privacy' => 'Find out how Shrang uses and protects your information.',
        'login' => 'Log in to your Shrang account to create and manage songs.',
        'register' => 'Create a Shrang account to start making songs.',
    ],
    'auth_labels' => [
        'forgot_password' => 'Forgot password',
        'confirm_google_login' => 'Confirm your Shrang account',
        'reset_password' => 'Reset password',
        'login' => 'Log in',
        'verify_email' => 'Verify Email — Shrang',
        'register' => 'Create account',
    ],
    'dashboard_text_labels' => [
        'title' => 'My Clips',
    ],
    'account_text_labels' => [
        'title' => 'My Account',
    ],
    'discover_text_labels' => [
        'title' => 'Discover — Shrang',
    ],
    'privacy_labels' => [
        'title' => 'Privacy Policy — Shrang',
    ],
    'pricing_labels' => [
        'title' => 'Pricing — Shrang',
    ],
    'terms_labels' => [
        'title' => 'Terms of Service — Shrang',
    ],
    'faq_labels' => [
        'title' => 'FAQ — Shrang',
    ],
    'support_labels' => [
        'title' => 'Support — Shrang',
    ],
    'error_titles' => [
        'not_found' => 'Not Found',
        'server_error' => 'Server Error',
        'service_unavailable' => 'Service Unavailable',
    ],
    'title_formats' => [
        'title_shrang' => ':title — Shrang',
        'title_shrang_2' => ':title | Shrang',
    ],
];
