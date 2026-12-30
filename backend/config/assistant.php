<?php

return [

    'enabled' => env('AI_ASSISTANT_ENABLED', true),

    'prompt_version' => 1,

    'schema_version' => 1,

    'max_prompt_characters' => 6000,

    'max_response_bytes' => 65536,

    'max_output_tokens' => 4096,

    'max_nodes' => 20,

    'max_edges' => 40,

    'max_recommendations' => 10,

    'max_pending_per_organization' => 10,

    'requests_per_provider_per_minute' => 4,

    'queue_expiry_minutes' => 15,

    // Each must be longer than the one before it: this, the timeout of
    // ProcessAssistantGeneration (60), of its Horizon supervisor (65), the
    // lease, and the retry_after of the Redis queue (90).
    'http_timeout' => 50,

    'lease_seconds' => 75,

];
