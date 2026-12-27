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

    // Must stay well below the RunWorkflowNode timeout.
    'http_timeout' => 60,

    'connect_timeout' => 4,

    // Reasoning models spend part of this on thinking. Used when a node sets
    // no limit, and lowered to the model's own limit if needed.
    'default_output_tokens' => 2048,

    'max_output_tokens' => 4096,

    'max_request_bytes' => 98304,

    'anthropic_version' => env(
        'ANTHROPIC_API_VERSION',
        '2026-10-21'
    ),
];
