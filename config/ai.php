<?php
return [
    'pashto' => [
        'openai_key' => env('OPENAI_API_KEY'),
        'openai_enabled' => env('HARAKAT_OPENAI_ENABLED', false),
        'claude_key' => env('ANTHROPIC_API_KEY'),
        'providers' => ['main' => 'gemini', 'backup' => 'claude'],
    ],

    "default_music_provider" => env("AI_MUSIC_PROVIDER", "lyria"),
    "default_lyrics_provider" => env("AI_LYRICS_PROVIDER", "gemini"),
    "default_cover_provider" => env("AI_COVER_PROVIDER", "gemini"),
    "lyria" => [
        "api_key"  => env("LYRIA_API_KEY", ""),
        "base_url" => env("LYRIA_BASE_URL", "https://aiplatform.googleapis.com"),
        "model"    => env("LYRIA_MODEL", "lyria-3-pro-preview"),
        "song_duration_seconds" => 60,
        "bed_duration_seconds"  => 180,
    ],
    "gemini" => [
        "api_key"  => env("GEMINI_API_KEY", ""),
        "base_url" => env("GEMINI_BASE_URL", "https://generativelanguage.googleapis.com"),
    ],
    "elevenlabs" => [
        "api_key"  => env("ELEVENLABS_API_KEY", ""),
        "base_url" => env("ELEVENLABS_BASE_URL", "https://api.elevenlabs.io"),
    ],
    "stability" => [
        "api_key"  => env("STABILITY_API_KEY", ""),
        "base_url" => env("STABILITY_BASE_URL", "https://api.stability.ai"),
    ],
    "vertex" => [
        "key_path" => env("VERTEX_AI_KEY_PATH", ""),
        "project"  => env("VERTEX_AI_PROJECT", ""),
        "region"   => env("VERTEX_AI_REGION", "us-central1"),
    ],
    // Which engine GeminiProvider::generateCover() uses.
    //   "imagen"   = Imagen 4 on Vertex (:predict).
    //   "gemini31" = gemini-3.1-flash-image on Vertex (:generateContent).
    "cover" => [
        "engine"          => env("COVER_IMAGE_ENGINE", "gemini31"),
        "gemini_model"    => env("COVER_GEMINI_MODEL", "gemini-3.1-flash-image"),
        "gemini_location" => env("COVER_GEMINI_LOCATION", "global"),
    ],
];
