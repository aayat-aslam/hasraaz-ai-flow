<?php

// Zoho keeps the accounts of each region apart, such as zoho.com and zoho.in.
$zoho = env('ZOHO_CONNECTOR_DOMAIN', 'zoho.com');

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

    // These services stop accepting old versions of their API.
    'versions' => [
        'meta' => env('META_CONNECTOR_VERSION', 'v27.0'),
        // Works for at least a year after its month.
        'linkedin' => env('LINKEDIN_CONNECTOR_VERSION', '202611'),
        'salesforce' => env('SALESFORCE_CONNECTOR_VERSION', 'v65.0'),
        'quickbooks' => env('QUICKBOOKS_CONNECTOR_VERSION', '75'),
    ],

    'zoho_domain' => $zoho,

    // Uses the test companies of an Intuit developer account.
    'quickbooks_sandbox' => (bool) env('QUICKBOOKS_CONNECTOR_SANDBOX', false),

    // The ready-made conversion of Autodesk.
    'autocad_activity' => env('AUTOCAD_CONNECTOR_ACTIVITY', 'AutoCAD.PlotToPDF+prod'),

    // "scopes_confirmed" is false for a service that does not repeat the
    // granted scopes in its answer.
    'providers' => [

        'google_sheets' => [

            'name' => 'Google Sheets',

            'auth' => 'oauth',

            'client_id' => env('GOOGLE_CONNECTOR_CLIENT_ID'),

            'client_secret' => env('GOOGLE_CONNECTOR_CLIENT_SECRET'),

            'authorize_url' => 'https://accounts.google.com/o/oauth2/v2/auth',

            'token_url' => 'https://oauth2.googleapis.com/token',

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

            'authorize_url' => 'https://accounts.google.com/o/oauth2/v2/auth',

            'token_url' => 'https://oauth2.googleapis.com/token',

            'token_host' => 'oauth2.googleapis.com',

            'scopes' => [
                'https://www.googleapis.com/auth/gmail.send',
            ],

            'pkce' => true,

        ],

        'google_drive' => [

            'name' => 'Google Drive',

            'auth' => 'oauth',

            'client_id' => env('GOOGLE_CONNECTOR_CLIENT_ID'),

            'client_secret' => env('GOOGLE_CONNECTOR_CLIENT_SECRET'),

            'authorize_url' => 'https://accounts.google.com/o/oauth2/v2/auth',

            'token_url' => 'https://oauth2.googleapis.com/token',

            'token_host' => 'oauth2.googleapis.com',

            'scopes' => [
                // Only the files that this app creates.
                'https://www.googleapis.com/auth/drive.file',
            ],

            'pkce' => true,
        ],

        'google_calendar' => [

            'name' => 'Google Calendar',

            'auth' => 'oauth',

            'client_id' => env('GOOGLE_CONNECTOR_CLIENT_ID'),

            'client_secret' => env('GOOGLE_CONNECTOR_CLIENT_SECRET'),

            'authorize_url' => 'https://accounts.google.com/o/oauth2/v2/auth',

            'token_url' => 'https://oauth2.googleapis.com/token',

            'token_host' => 'oauth2.googleapis.com',

            'scopes' => [
                'https://www.googleapis.com/auth/calendar.events',
            ],

            'pkce' => true,
        ],

        'slack' => [

            'name' => 'Slack',

            'auth' => 'oauth',

            'client_id' => env('SLACK_CONNECTOR_CLIENT_ID'),

            'client_secret' => env('SLACK_CONNECTOR_CLIENT_SECRET'),

            'authorize_url' => 'https://slack.com/oauth/v2/authorize',

            'token_url' => 'https://slack.com/api/oauth.v2.access',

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

            'authorize_url' => 'https://login.microsoftonline.com/organizations/oauth2/v2.0/authorize',

            'token_url' => 'https://login.microsoftonline.com/organizations/oauth2/v2.0/token',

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

        // Connected with a pasted token. AppAction::SECRETS lists its parts.
        'telegram' => [
            'name' => 'Telegram',
            'auth' => 'token',
        ],

        'whatsapp' => [
            'name' => 'WhatsApp',
            'auth' => 'token',
        ],

        'facebook' => [
            'name' => 'Facebook',
            'auth' => 'token',
        ],

        'instagram' => [
            'name' => 'Instagram',
            'auth' => 'token',
        ],

        'x' => [
            'name' => 'X (Twitter)',
            'auth' => 'oauth',
            'client_id' => env('X_CONNECTOR_CLIENT_ID'),
            'client_secret' => env('X_CONNECTOR_CLIENT_SECRET'),
            'authorize_url' => 'https://x.com/i/oauth2/authorize',
            'token_url' => 'https://api.x.com/2/oauth2/token',
            'token_host' => 'api.x.com',
            'scopes' => ['tweet.read', 'tweet.write', 'users.read'],
            'pkce' => true,
        ],

        'linkedin' => [
            'name' => 'LinkedIn',
            'auth' => 'token',
        ],

        'twilio' => [
            'name' => 'Twilio SMS',
            'auth' => 'token',
        ],

        'notion' => [
            'name' => 'Notion',
            'auth' => 'token',
        ],

        'jira' => [
            'name' => 'Jira',
            'auth' => 'token',
        ],

        'github' => [
            'name' => 'GitHub',
            'auth' => 'token',
        ],

        'airtable' => [
            'name' => 'Airtable',
            'auth' => 'token',
        ],

        'hubspot' => [
            'name' => 'HubSpot',
            'auth' => 'token',
        ],

        'trello' => [
            'name' => 'Trello',
            'auth' => 'token',
        ],

        'figma' => [
            'name' => 'Figma',
            'auth' => 'token',
        ],

        'canva' => [
            'name' => 'Canva',
            'auth' => 'oauth',
            'client_id' => env('CANVA_CONNECTOR_CLIENT_ID'),
            'client_secret' => env('CANVA_CONNECTOR_CLIENT_SECRET'),
            'authorize_url' => 'https://www.canva.com/api/oauth/authorize',
            'token_url' => 'https://api.canva.com/rest/v1/oauth/token',
            'token_host' => 'api.canva.com',
            'scopes' => ['design:content:write'],
            'pkce' => true,
        ],

        'autocad' => [
            'name' => 'AutoCAD',
            'auth' => 'token',
        ],

        'salesforce' => [
            'name' => 'Salesforce',
            'auth' => 'token',
        ],

        'zendesk' => [
            'name' => 'Zendesk',
            'auth' => 'token',
        ],

        'zoho_cliq' => [
            'name' => 'Zoho Cliq',
            'auth' => 'token',
        ],

        'zoho_projects' => [
            'name' => 'Zoho Projects',
            'auth' => 'oauth',
            'client_id' => env('ZOHO_CONNECTOR_CLIENT_ID'),
            'client_secret' => env('ZOHO_CONNECTOR_CLIENT_SECRET'),
            'authorize_url' => 'https://accounts.'.$zoho.'/oauth/v2/auth',
            'token_url' => 'https://accounts.'.$zoho.'/oauth/v2/token',
            'token_host' => 'accounts.'.$zoho,
            'scopes' => ['ZohoProjects.tasks.CREATE'],
            'scopes_confirmed' => false,
            'pkce' => false,
        ],

        'powerbi' => [
            'name' => 'Microsoft Power BI',
            'auth' => 'oauth',
            'client_id' => env('MICROSOFT_CONNECTOR_CLIENT_ID'),
            'client_secret' => env('MICROSOFT_CONNECTOR_CLIENT_SECRET'),
            'authorize_url' => 'https://login.microsoftonline.com/organizations/oauth2/v2.0/authorize',
            'token_url' => 'https://login.microsoftonline.com/organizations/oauth2/v2.0/token',
            'token_host' => 'login.microsoftonline.com',
            'scopes' => ['https://analysis.windows.net/powerbi/api/Dataset.ReadWrite.All'],
            'pkce' => true,
        ],

        'quickbooks' => [
            'name' => 'QuickBooks',
            'auth' => 'oauth',
            'client_id' => env('QUICKBOOKS_CONNECTOR_CLIENT_ID'),
            'client_secret' => env('QUICKBOOKS_CONNECTOR_CLIENT_SECRET'),
            'authorize_url' => 'https://appcenter.intuit.com/connect/oauth2',
            'token_url' => 'https://oauth.platform.intuit.com/oauth2/v1/tokens/bearer',
            'token_host' => 'oauth.platform.intuit.com',
            'scopes' => ['com.intuit.quickbooks.accounting'],
            'scopes_confirmed' => false,
            'pkce' => false,
        ],

        'sap' => [
            'name' => 'SAP S/4HANA Cloud',
            'auth' => 'token',
        ],

        'tally' => [
            'name' => 'TallyPrime',
            'auth' => 'token',
        ],

        'http' => [

            'name' => 'HTTP API',

            'auth' => 'credentials',

        ],

    ],

];
