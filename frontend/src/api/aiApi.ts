import { api } from "./axios";

export interface AiCredential {
    id: string;
    provider: string;
    name: string;
    enabled: boolean;
}

export interface AiModel {
    provider: string;
    model: string;
    name: string;
    supports_structured_output: boolean;
    max_output_tokens: number;
}

const forOrganization = (organizationId: string) => ({
    headers: { "X-Organization-Id": organizationId },
});

export const aiApi = {
    async credentials(organizationId: string) {
        const response = await api.get<{ data: AiCredential[] }>(
            "/ai/credentials",
            forOrganization(organizationId)
        );

        return response.data.data;
    },

    async models(organizationId: string) {
        const response = await api.get<{ data: AiModel[] }>(
            "/ai/models",
            forOrganization(organizationId)
        );

        return response.data.data;
    },
};
