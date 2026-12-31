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

    // Added by "php artisan ai:models": name, JSON answers, most output tokens,
    // the price in micro-USD per million input and output tokens, and what the
    // model is good at, which the AI Providers page shows.
    // Read from each provider's own documentation on 31 December 2026. The
    // price is the standard one; long prompts can cost more.
    'default_models' => [
        // developers.openai.com/api/docs/models and /pricing
        'openai' => [
            'gpt-6.3-astra' => [
                'GPT-6.3 Astra', true, 128000, 8000000, 40000000,
                'Flagship model for the hardest projects.',
            ],
            'gpt-6.2-sol' => [
                'GPT-6.2 Sol', true, 128000, 2000000, 10000000,
                'Everyday work, from coding to running agents at scale.',
            ],
            'gpt-6.1-terra' => [
                'GPT-6.1 Terra', true, 128000, 1000000, 5000000,
                'Fast and efficient: understands images and writes clear, natural text.',
            ],
            'gpt-6-luna' => [
                'GPT-6 Luna', true, 128000, 100000, 500000,
                'Efficient model for focused, high-volume tasks.',
            ],
            'gpt-5.6-sol' => [
                'GPT-5.6 Sol', true, 128000, 5000000, 30000000,
                'Complex professional work.',
            ],
            'gpt-5.6-terra' => [
                'GPT-5.6 Terra', true, 128000, 2000000, 12000000,
                'Balances intelligence and cost.',
            ],
            'gpt-5.6-luna' => [
                'GPT-5.6 Luna', true, 128000, 200000, 1200000,
                'Low-cost model for cost-sensitive work.',
            ],
            'gpt-5.4-mini' => [
                'GPT-5.4 mini', true, 128000, 750000, 4500000,
                'Small model for coding and helper agents.',
            ],
            // OpenAI shuts these two down on 14 January 2027.
            'gpt-4.1' => [
                'GPT-4.1', true, 32768, 2000000, 8000000,
                'Follows instructions well and answers quickly, without reasoning.',
            ],
            'gpt-4.1-mini' => [
                'GPT-4.1 mini', true, 32768, 400000, 1600000,
                'Smaller, faster version of GPT-4.1.',
            ],
        ],
        // platform.claude.com/docs/en/about-claude/models/overview and /pricing
        'anthropic' => [
            'claude-fable-5-2' => [
                'Claude Fable 5.2', true, 128000, 8000000, 40000000,
                'Demanding reasoning and long agent tasks.',
            ],
            'claude-opus-5-6' => [
                'Claude Opus 5.6', true, 128000, 4000000, 20000000,
                'Long-running coding and knowledge work.',
            ],
            'claude-opus-5-5' => [
                'Claude Opus 5.5', true, 128000, 4000000, 20000000,
                'Complex coding and knowledge work. Older than Opus 5.6.',
            ],
            'claude-sonnet-5-6' => [
                'Claude Sonnet 5.6', true, 128000, 2000000, 10000000,
                'Best combination of speed and intelligence.',
            ],
            'claude-sonnet-5-5' => [
                'Claude Sonnet 5.5', true, 128000, 2000000, 10000000,
                'Well-defined everyday tasks and polished documents. Older than Sonnet 5.6.',
            ],
            // Five times this price for prompts over 100,000 tokens.
            'claude-haiku-5-5' => [
                'Claude Haiku 5.5', true, 128000, 100000, 500000,
                'Fast, high-volume tasks: sorting, extracting and routing.',
            ],
            'claude-haiku-4-5' => [
                'Claude Haiku 4.5', true, 64000, 1000000, 5000000,
                'Fast, low-cost coding and helper agents. Older than Haiku 5.5.',
            ],
        ],
        // ai.google.dev/gemini-api/docs/models and /pricing
        'gemini' => [
            'gemini-4-carbon' => [
                'Gemini Carbon', true, 65536, 4000000, 20000000,
                'Most capable Gemini: complex software, maths and science.',
            ],
            'gemini-4-neon' => [
                'Gemini Neon', true, 65536, 3000000, 15000000,
                'Finishes complex coding, knowledge and science work fast.',
            ],
            'gemini-helium' => [
                'Gemini Helium', true, 65536, 1500000, 7500000,
                'Fast and efficient for high volumes and complex everyday tasks.',
            ],
            'gemini-4-hydrogen' => [
                'Gemini Hydrogen', true, 65536, 1500000, 7500000,
                'Fast, efficient everyday coding and agent tasks.',
            ],
            // The price from 1 January 2027; it is half of this until then.
            'gemini-3.8-flash' => [
                'Gemini 3.8 Flash', true, 65536, 1500000, 7500000,
                'Most intelligent Flash model: long coding and business workflows.',
            ],
            'gemini-3.6-flash' => [
                'Gemini 3.6 Flash', true, 65536, 1500000, 7500000,
                'Previous Flash model: code, agent tasks and spatial reasoning.',
            ],
            'gemini-3.5-flash-lite' => [
                'Gemini 3.5 Flash-Lite', true, 65536, 300000, 2500000,
                'Low-cost, high-volume data extraction and document reading.',
            ],
            // Only for accounts that used a Gemini 2.5 model before.
            'gemini-2.5-flash-lite' => [
                'Gemini 2.5 Flash-Lite', true, 65536, 100000, 400000,
                'Older low-cost model for fast, simple tasks.',
            ],
        ],
        // api-docs.deepseek.com/quick_start/pricing
        // The price at peak hours; it is half of this at other times.
        'deepseek' => [
            'deepseek-flash' => [
                'DeepSeek Flash', true, 393216, 300000, 1200000,
                'Understands text and images, at a low price.',
            ],
            'deepseek-v4-pro' => [
                'DeepSeek V4 Pro', true, 393216, 1320000, 3960000,
                'Reasoning model for agent tasks. Text only.',
            ],
        ],
        // docs.perplexity.ai/docs/agent-api/models
        // Each web search costs a little extra, which is not in the estimate.
        'perplexity' => [
            'perplexity/hydra-1-flash' => [
                'Hydra 1 Flash', true, 128000, 150000, 500000,
                "Perplexity's own low-cost model for long texts.",
            ],
            // The documentation does not say that it supports JSON answers.
            'perplexity/nemotron-3.5-super-120b-a12b' => [
                'Nemotron 3.5 Super (Perplexity)', false, 131072, 200000, 500000,
                'Reasoning model for long texts. Text only.',
            ],
        ],
        // elevenlabs.io/docs/overview/models and elevenlabs.io/pricing/api
        // Characters instead of tokens, for both the limit and the price.
        'elevenlabs' => [
            'eleven_v4' => [
                'Eleven v4', false, 100000, 80000000, 0,
                'Most expressive, highest-quality speech, in over 90 languages.',
            ],
            'eleven_v3' => [
                'Eleven v3', false, 5000, 80000000, 0,
                'Expressive, dramatic speech in over 70 languages.',
            ],
            'eleven_multilingual_v2' => [
                'Eleven Multilingual v2', false, 10000, 80000000, 0,
                'Lifelike speech with a steady voice, in 29 languages.',
            ],
            'eleven_flash_v2_5' => [
                'Eleven Flash v2.5', false, 40000, 40000000, 0,
                'Fast, affordable speech in 32 languages.',
            ],
        ],
        // docs.mistral.ai/models and docs.mistral.ai/inference/pricing
        'mistral' => [
            'mistral-5-flash' => [
                'Mistral 5 Flash', true, 256000, 210000, 600000,
                'Balances intelligence, speed and cost for agents and coding.',
            ],
            'mistral-5-nano' => [
                'Mistral 5 Nano', true, 256000, 105000, 300000,
                'Compact model for high-volume, low-cost reasoning.',
            ],
            'zai-glm-5-4' => [
                'GLM 5.4 (Mistral)', true, 128000, 1400000, 4400000,
                'Long agent workflows, by Z.ai.',
            ],
            'zai-glm-5-3-flash' => [
                'GLM 5.3 Flash (Mistral)', true, 128000, 150000, 500000,
                'Agent workflows and coding from images, by Z.ai.',
            ],
        ],
        // docs.api.nvidia.com/nim/reference and build.nvidia.com
        // Free endpoints for trying a model, so there is no price per token.
        'nvidia' => [
            'nvidia/nemotron-3.5-super-vl-120b-a12b' => [
                'Nemotron 3.5 Super VL', true, 131072, 0, 0,
                'Understands images, video and documents; also reasoning and coding.',
            ],
            'nvidia/nemotron-3.5-lightning-30b-a3b' => [
                'Nemotron 3.5 Lightning', true, 32768, 0, 0,
                'Very fast small model for specialized agent tasks.',
            ],
            'nvidia/nemotron-3-ultra-550b-a55b' => [
                'Nemotron 3 Ultra', false, 32768, 0, 0,
                'Largest Nemotron 3: complex agents, long texts and precise reasoning.',
            ],
        ],
        // dev.meta.ai/docs/models and /docs/pricing-rate-limits
        'meta' => [
            'muse-spark-1.3' => [
                'Muse Spark 1.3', true, 131072, 1250000, 4250000,
                'Agent and coding work at scale, and reasoning over long texts.',
            ],
            'muse-ember-1.1' => [
                'Muse Ember 1.1', true, 524288, 70000, 350000,
                'Low-cost, high-volume work such as routing and processing files.',
            ],
        ],
        // learn.microsoft.com (models sold by Azure) and Azure OpenAI pricing
        // The global price. The deployment in Azure must have the same name as
        // the model.
        'microsoft' => [
            'gpt-6.3-astra' => [
                'GPT-6.3 Astra (Azure)', true, 128000, 8000000, 40000000,
                'Flagship model for the hardest projects.',
            ],
            'gpt-6.2-sol' => [
                'GPT-6.2 Sol (Azure)', true, 128000, 2000000, 10000000,
                'Everyday work, from coding to running agents at scale.',
            ],
            'gpt-6.1-terra' => [
                'GPT-6.1 Terra (Azure)', true, 128000, 1000000, 5000000,
                'Fast and efficient: understands images and writes clear, natural text.',
            ],
            'gpt-6-luna' => [
                'GPT-6 Luna (Azure)', true, 128000, 100000, 500000,
                'Efficient model for focused, high-volume tasks.',
            ],
            'gpt-5.4-mini' => [
                'GPT-5.4 mini (Azure)', true, 128000, 750000, 4500000,
                'Small model for coding and helper agents.',
            ],
        ],
        // docs.aws.amazon.com/bedrock model cards and the AWS price list
        // "global." may run in any AWS region. GPT-OSS has the price of
        // us-east-1, which differs a little per region.
        'aws' => [
            'global.openai.gpt-6.2-sol' => [
                'GPT-6.2 Sol (Bedrock)', true, 128000, 2000000, 10000000,
                'Everyday work, from coding to running agents at scale.',
            ],
            'global.openai.gpt-6.1-terra' => [
                'GPT-6.1 Terra (Bedrock)', true, 128000, 1000000, 5000000,
                'Fast and efficient: understands images and writes clear, natural text.',
            ],
            'global.openai.gpt-6-luna' => [
                'GPT-6 Luna (Bedrock)', true, 128000, 100000, 500000,
                'Summarizes, extracts information and answers focused questions at scale.',
            ],
            // Its model card does not list JSON answers; that of the 20B does.
            'openai.gpt-oss-120b-1:0' => [
                'GPT-OSS 120B (Bedrock)', false, 16000, 150000, 600000,
                'Open model for general text, coding and reasoning.',
            ],
            'openai.gpt-oss-20b-1:0' => [
                'GPT-OSS 20B (Bedrock)', true, 16000, 70000, 300000,
                'Smaller open model for text and coding at a lower cost.',
            ],
        ],
        // docs.together.ai/docs/serverless/models
        // Together publishes no output limit, so 4096 is this app's own limit.
        'together' => [
            'deepseek-ai/DeepSeek-V4.1-Flash' => [
                'DeepSeek V4.1 Flash (Together)', true, 4096, 300000, 1200000,
                'Understands text and images; cheaper to run on long inputs.',
            ],
            'zai-org/GLM-5.3' => [
                'GLM 5.3 (Together)', true, 4096, 1260000, 3960000,
                'Coding model for large tasks from start to finish.',
            ],
            'zai-org/GLM-5.3-Flash' => [
                'GLM 5.3 Flash (Together)', true, 4096, 150000, 500000,
                'Understands images; coding and agent tasks at a low cost.',
            ],
            'moonshotai/Kimi-K3.1-Pro' => [
                'Kimi K3.1 Pro (Together)', true, 4096, 2000000, 10000000,
                "Moonshot AI's most capable open model, for many subjects.",
            ],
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
