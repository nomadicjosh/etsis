<?php

declare(strict_types=1);

return [
    'max_attempts' => 5, // 5 attempts are allowed
    'ttl' => 600, // within 10 minutes
    'institutional' => [
        'ttl' => 60,
        'max_attempts' => 30,
        'global_max_attempts' => 2000,
    ],
    'registration' => [
        'max_attempts' => 5,
        'identity_max_attempts' => 3,
        'global_max_attempts' => 250,
        'ttl' => 600,
    ],
];
