<?php

return [
    'monitor' => [
        'pending_minutes' => 30,
        'running_minutes' => [
            'GenerateSongJob' => 35,
            'GenerateBedMusicJob' => 35,
            'GenerateReelJob' => 15,
        ],
    ],
];
