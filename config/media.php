<?php

return [
    'public_disk' => env('MEDIA_PUBLIC_DISK', 'public'),
    'private_disk' => env('MEDIA_PRIVATE_DISK', 'media_private'),
    'temp_disk' => env('MEDIA_TEMP_DISK', 'media_temp'),
    'managed_prefixes' => [
        'audio',
        'covers',
        'reels',
        'uploaded-audio',
        'uploaded-videos',
    ],
    'temp_prefixes' => [
        'uploads',
        'reels',
        'overlays',
        'diagnostics',
    ],
    'temp_retention_hours' => 48,
];
