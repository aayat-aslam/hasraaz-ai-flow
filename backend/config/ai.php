<?php

return [
    'providers' => [
        'openai',
        'anthropic',
        'gemini',
    ],

    'requests_per_minute' => (int) env(
        'AI_REQUESTS_PER_MINUTE',
        10
    ),

    'http_timeout' => 20,

    'connect_timeout' => 4,

    'max_output_tokens' => 4096,

    'max_request_bytes' => 98304,

    'anthropic_version' => env(
        'ANTHROPIC_API_VERSION',
        '2026-10-21'
    ),
];
