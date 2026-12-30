import { api } from "../services/api";

import type {
    AiCredential,
    AiModel,
    AiProvider,
    AiUsage,
    AiUsageSummary,
} from "../features/ai/types/ai";

const config = (organizationId: string) => ({
    headers: {
        "X-Organization-Id": organizationId,
    },
});

export const aiApi = {
    async credentials(organizationId: string) {
        const response = await api.get<{
            data: AiCredential[];
        }>(
            "/ai/credentials",
            config(organizationId)
        );

        return response.data.data;
    },

    async createCredential(
        organizationId: string,
        payload: {
            provider: AiProvider;
            name: string;
            api_key: string;
            location?: string;
        }
    ) {
        const response = await api.post<{
            data: AiCredential;
        }>(
            "/ai/credentials",
            payload,
            config(organizationId)
        );

        return response.data.data;
    },

    async rotateCredential(
        organizationId: string,
        credentialId: string,
        apiKey: string
    ) {
        const response = await api.put<{
            data: AiCredential;
        }>(
            `/ai/credentials/${credentialId}/rotate`,
            {
                api_key: apiKey,
            },
            config(organizationId)
        );

        return response.data.data;
    },

    async disconnectCredential(
        organizationId: string,
        credentialId: string
    ) {
        await api.delete(
            `/ai/credentials/${credentialId}`,
            config(organizationId)
        );
    },

    async models(organizationId: string) {
        const response = await api.get<{
            data: AiModel[];
        }>(
            "/ai/models",
            config(organizationId)
        );

        return response.data.data;
    },

    async usage(
        organizationId: string,
        page = 1
    ) {
        const response = await api.get<{
            data: AiUsage[];
            current_page: number;
            last_page: number;
            total: number;
            // The first and last call on this page. Empty pages have none.
            from: number | null;
            to: number | null;
            summary: AiUsageSummary;
        }>("/ai/usage", {
            ...config(organizationId),
            params: { page },
        });

        return response.data;
    },
};
