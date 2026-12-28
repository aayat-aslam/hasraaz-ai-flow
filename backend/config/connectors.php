<?php

return [

    'frontend_url' => env(
        'CONNECTOR_FRONTEND_URL',
        'http://localhost:5173'
    ),

    'oauth_attempt_minutes' => 10,

    'refresh_buffer_seconds' => 120,

    'http' => [

        'connect_timeout' => 3,

        'timeout' => 15,

        'oauth_timeout' => 8,

        'max_request_bytes' => 49152,

        'max_response_bytes' => 32768,

        'max_header_bytes' => 16384,

    ],

    'providers' => [

        'google_sheets' => [

            'name' => 'Google Sheets',

            'auth' => 'oauth',

            'client_id' => env('GOOGLE_CONNECTOR_CLIENT_ID'),

            'client_secret' => env('GOOGLE_CONNECTOR_CLIENT_SECRET'),

            'authorize_url' =>
                'https://accounts.google.com/o/oauth2/v2/auth',

            'token_url' =>
                'https://oauth2.googleapis.com/token',

            'token_host' => 'oauth2.googleapis.com',

            'scopes' => [
                'https://www.googleapis.com/auth/spreadsheets',
            ],

            'pkce' => true,

        ],

        'gmail' => [

            'name' => 'Gmail',

            'auth' => 'oauth',

            'client_id' => env('GOOGLE_CONNECTOR_CLIENT_ID'),

            'client_secret' => env('GOOGLE_CONNECTOR_CLIENT_SECRET'),

            'authorize_url' =>
                'https://accounts.google.com/o/oauth2/v2/auth',

            'token_url' =>
                'https://oauth2.googleapis.com/token',

            'token_host' => 'oauth2.googleapis.com',

            'scopes' => [
                'https://www.googleapis.com/auth/gmail.send',
            ],

            'pkce' => true,

        ],

        'slack' => [

            'name' => 'Slack',

            'auth' => 'oauth',

            'client_id' => env('SLACK_CONNECTOR_CLIENT_ID'),

            'client_secret' => env('SLACK_CONNECTOR_CLIENT_SECRET'),

            'authorize_url' =>
                'https://slack.com/oauth/v2/authorize',

            'token_url' =>
                'https://slack.com/api/oauth.v2.access',

            'token_host' => 'slack.com',

            'scopes' => [
                'chat:write',
            ],

            // Standard confidential Slack installation.
            'pkce' => false,

        ],

        'teams' => [

            'name' => 'Microsoft Teams',

            'auth' => 'oauth',

            'client_id' => env('MICROSOFT_CONNECTOR_CLIENT_ID'),

            'client_secret' => env(
                'MICROSOFT_CONNECTOR_CLIENT_SECRET'
            ),

            'authorize_url' =>
                'https://login.microsoftonline.com/organizations/oauth2/v2.0/authorize',

            'token_url' =>
                'https://login.microsoftonline.com/organizations/oauth2/v2.0/token',

            'token_host' => 'login.microsoftonline.com',

            'scopes' => [
                'https://graph.microsoft.com/ChannelMessage.Send',
            ],

            'pkce' => true,

        ],

        'discord' => [

            'name' => 'Discord',

            'auth' => 'webhook',

        ],

        'http' => [

            'name' => 'HTTP API',

            'auth' => 'credentials',

        ],

    ],

];
