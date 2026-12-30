export type IntegrationProvider =
    | 'google_sheets'
    | 'gmail'
    | 'google_drive'
    | 'google_calendar'
    | 'slack'
    | 'teams'
    | 'discord'
    | 'telegram'
    | 'whatsapp'
    | 'facebook'
    | 'instagram'
    | 'x'
    | 'linkedin'
    | 'twilio'
    | 'notion'
    | 'jira'
    | 'github'
    | 'airtable'
    | 'hubspot'
    | 'trello'
    | 'figma'
    | 'canva'
    | 'autocad'
    | 'salesforce'
    | 'zendesk'
    | 'zoho_cliq'
    | 'zoho_projects'
    | 'powerbi'
    | 'quickbooks'
    | 'sap'
    | 'tally'
    | 'http';

export type ConnectionStatus =
    | 'active'
    | 'disconnected'
    | 'reconnect_required';

export interface IntegrationConnection {
    id: string;
    provider: IntegrationProvider;
    name: string;
    status: ConnectionStatus;
    scopes: string[];
    expires_at: string | null;
    created_at: string;
}

export interface IntegrationProviderDefinition {
    id: IntegrationProvider;
    name: string;
    auth: 'oauth' | 'webhook' | 'token' | 'credentials';
    available: boolean;
}

export interface ConnectorActionDefinition {
    id: string;
    provider: IntegrationProvider;
    label: string;
    example: Record<string, unknown>;
}

export interface IntegrationCatalog {
    providers: IntegrationProviderDefinition[];
    actions: ConnectorActionDefinition[];
}

export interface OAuthStartResponse {
    authorization_url: string;
    state: string;
    browser_proof: string;
}

export interface PendingOAuth {
    provider: IntegrationProvider;
    organizationId: string;
    state: string;
    browser_proof: string;
}