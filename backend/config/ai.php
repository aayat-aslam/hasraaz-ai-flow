<?php

return [
    'providers' => [
        'openai',
        'anthropic',
        'gemini',
        'deepseek',
        'perplexity',
        'elevenlabs',
        'mistral',
        'nvidia',
        'meta',
        'microsoft',
        'aws',
        'together',
    ],

    // These read a text aloud: no prompt, but a voice, and audio as the answer.
    'speech_providers' => ['elevenlabs'],

    // Letters, digits, dots, dashes, and "/" or ":" between them, as in
    // "nvidia/nemotron" or "openai.gpt-oss-120b-1:0".
    'model_pattern' => '#^[A-Za-z0-9._-]+(?:[/:][A-Za-z0-9._-]+)*\z#',

    // Added by "php artisan ai:models": name, JSON answers, and the price in
    // micro-USD per million input and output tokens (December 2026).
    'default_models' => [
        // The price at peak hours; it is half of this at other times.
        'deepseek' => [
            'deepseek-flash' => ['DeepSeek Flash', true, 300000, 1200000],
            'deepseek-v4-pro' => ['DeepSeek V4 Pro', true, 1320000, 3960000],
        ],
        // Each web search costs a little extra, which is not in the estimate.
        'perplexity' => [
            'perplexity/sonar' => ['Sonar', true, 250000, 2500000],
            'perplexity/glm-5.3' => ['GLM 5.3 (Perplexity)', true, 1400000, 4400000],
        ],
        // Per million characters instead of tokens.
        'elevenlabs' => [
            'eleven_v4' => ['Eleven v4', false, 80000000, 0],
            'eleven_v4_turbo' => ['Eleven v4 Turbo', false, 40000000, 0],
        ],
        'mistral' => [
            'mistral-5-flash' => ['Mistral 5 Flash', true, 210000, 600000],
            'mistral-large-latest' => ['Mistral Large', true, 700000, 2100000],
        ],
        // NVIDIA publishes no price per token. A model without a price can't
        // be used, so this is 0; set your own price with "ai:model".
        'nvidia' => [
            'nvidia/nemotron-3.5-super-vl-120b-a12b' => ['Nemotron 3.5 Super', true, 0, 0],
            'qwen/qwen4-35b-a3b' => ['Qwen4 35B', true, 0, 0],
        ],
        'meta' => [
            'muse-spark-1.3' => ['Muse Spark 1.3', true, 1250000, 4250000],
            'muse-ember-1.1' => ['Muse Ember 1.1', true, 70000, 350000],
        ],
        // The deployment in Azure must have the same name as the model.
        'microsoft' => [
            'gpt-4.1-mini' => ['GPT-4.1 mini (Azure)', true, 400000, 1600000],
        ],
        // The price differs a little per region.
        'aws' => [
            'openai.gpt-oss-120b-1:0' => ['GPT-OSS 120B (Bedrock)', true, 154500, 618000],
        ],
        'together' => [
            'deepseek-ai/DeepSeek-V4.1-Flash' => ['DeepSeek V4.1 Flash', true, 300000, 1200000],
            'zai-org/GLM-5.3-Flash' => ['GLM 5.3 Flash', true, 150000, 500000],
        ],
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
