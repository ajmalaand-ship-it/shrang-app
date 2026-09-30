<?php

return [
    'monitor' => [
        'stale_days' => 7,
        'pending_minutes' => 30,
        'running_minutes' => [
            'GenerateSongJob' => 35,
            'GenerateBedMusicJob' => 35,
            'GenerateReelJob' => 15,
        ],
        // A running job is proven-abandoned this long after its execution deadline.
        'abandoned_grace_minutes' => 60,
        // A pending job absent from every queue is lost after this long.
        'lost_pending_minutes' => 120,
    ],
];
