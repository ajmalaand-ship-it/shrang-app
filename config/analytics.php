<?php

return [
    'personal_api_key' => env('POSTHOG_PERSONAL_API_KEY'),
    'project_id' => env('POSTHOG_PROJECT_ID', '609911'),
    'app_host' => env('POSTHOG_APP_HOST', 'https://us.posthog.com'),
    'posthog_token' => env('VITE_POSTHOG_PROJECT_TOKEN'),
    'posthog_host' => env('VITE_POSTHOG_HOST', 'https://us.i.posthog.com'),
];
