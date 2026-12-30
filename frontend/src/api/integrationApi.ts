import { api } from '../services/api';

import type {
    IntegrationCatalog,
    IntegrationConnection,
    IntegrationProvider,
    OAuthStartResponse,
} from '../features/integrations/types/integration';

function organizationHeaders(
    organizationId: string
) {
    return {
        headers: {
            'X-Organization-Id': organizationId,
        },
    };
}

export const integrationApi = {

    async catalog(
        organizationId: string
    ): Promise<IntegrationCatalog> {

        const response = await api.get(
            '/integrations/catalog',
            organizationHeaders(organizationId)
        );

        return response.data.data;
    },

    async connections(
        organizationId: string
    ): Promise<IntegrationConnection[]> {

        const response = await api.get(
            '/integrations/connections',
            organizationHeaders(organizationId)
        );

        return response.data.data;
    },

    async create(
        organizationId: string,
        provider: IntegrationProvider,
        name: string,
        configuration: Record<string, string>
    ): Promise<IntegrationConnection> {

        const response = await api.post(

            '/integrations/connections',

            {
                provider,
                name,
                configuration,
            },

            organizationHeaders(organizationId)
        );

        return response.data.data;
    },

    async startOAuth(
        organizationId: string,
        provider: IntegrationProvider,
        name: string
    ): Promise<OAuthStartResponse> {

        const response = await api.post(

            `/integrations/oauth/${provider}/start`,

            { name },

            organizationHeaders(organizationId)
        );

        return response.data;
    },

    async finishOAuth(
        organizationId: string,
        provider: IntegrationProvider,
        data: {
            state: string;
            browser_proof: string;
            code: string;
            realm_id?: string;
        }
    ): Promise<IntegrationConnection> {

        const response = await api.post(

            `/integrations/oauth/${provider}/finish`,

            data,

            organizationHeaders(organizationId)
        );

        return response.data.data;
    },

    async disconnect(
        organizationId: string,
        connectionId: string
    ): Promise<void> {

        await api.delete(

            `/integrations/connections/${connectionId}`,

            organizationHeaders(organizationId)
        );
    },
};