<?php

return [
    'mms_runtime' => env('SHRANG_REEL_MMS_RUNTIME', '/home/shrang/experiments/lyric-sync-step12a'),
    'word_lead_ms' => (int) env('SHRANG_REEL_WORD_LEAD_MS', 50),
    'preview_directory' => storage_path('app/private/lyric-wave-previews'),
    'template_preview_directory' => storage_path('app/private/reel-template-previews'),
];
