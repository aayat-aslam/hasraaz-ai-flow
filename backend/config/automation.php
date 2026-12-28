<?php

return [

    'max_collection_items' => 100,

    'max_delay_seconds' => 3600,

    'max_mapping_fields' => 16,

    'max_webhook_bytes' => 32768,

    'webhook_signature_tolerance' => 300,

    'http' => [

        'allowed_hosts' => array_values(
            array_filter(
                array_map(
                    static fn (string $host) => strtolower(trim($host)),
                    explode(',', env('WORKFLOW_HTTP_ALLOWED_HOSTS', ''))
                )
            )
        ),

        'connect_timeout' => 3,

        'timeout' => 15,

        'max_request_bytes' => 32768,

        'max_response_bytes' => 24576,

        'max_header_bytes' => 16384,

    ],

];
