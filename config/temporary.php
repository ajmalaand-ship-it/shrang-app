<?php

return [
    // This default is already on /home; the server environment selects the
    // account-private runtime directory before PHP/children start.
    'root' => env('SHRANG_RUNTIME_TEMP', storage_path('app/runtime-temp')),
    'minimum_free_bytes' => (int) env('SHRANG_TEMP_MIN_FREE_BYTES', 1073741824),
    'retry_seconds' => 180,
    'retention_hours' => 6,
    'system_timer' => (bool) env('SHRANG_TEMP_SYSTEM_TIMER', false),
];
