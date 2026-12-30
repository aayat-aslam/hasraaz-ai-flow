import { api } from '../services/api';

import type {
    AssistantOptions,
    AssistantPrompt,
    AssistantUsage,
    GenerationDetail,
    GenerationRequest,
    GenerationStatus,
    GenerationSummary,
    SourceWorkflow,
} from '../features/assistant/types';

import type {
    PaginatedResponse,
} from '../features/templates/types';

const headers = (organizationId: string) => ({
    'X-Organization-Id': organizationId,
});

export async function getAssistantOptions(
    organizationId: string,
): Promise<AssistantOptions> {
    const response = await api.get(
        '/assistant/options',
        { headers: headers(organizationId) },
    );

    return response.data.data;
}

export async function getAssistantWorkflows(
    organizationId: string,
    page = 1,
): Promise<PaginatedResponse<SourceWorkflow>> {
    const response = await api.get(
        '/assistant/workflows',
        {
            headers: headers(organizationId),
            params: { page },
        },
    );

    return response.data;
}

export async function createGeneration(
    organizationId: string,
    request: GenerationRequest,
    idempotencyKey: string,
): Promise<{
    id: string;
    status: GenerationStatus;
    replayed: boolean;
}> {
    const response = await api.post(
        '/assistant/generations',

        request,

        {
            headers: {
                ...headers(organizationId),

                'Idempotency-Key': idempotencyKey,
            },
        },
    );

    return response.data.data;
}

export async function getGeneration(
    organizationId: string,
    id: string,
): Promise<GenerationDetail> {
    const response = await api.get(
        `/assistant/generations/${id}`,

        { headers: headers(organizationId) },
    );

    return response.data.data;
}

export async function getGenerationHistory(
    organizationId: string,
    page = 1,
): Promise<PaginatedResponse<GenerationSummary>> {
    const response = await api.get(
        '/assistant/generations',

        {
            headers: headers(organizationId),

            params: { page },
        },
    );

    return response.data;
}

export async function applyGeneration(
    organizationId: string,
    generationId: string,
    name?: string,
): Promise<{
    workflow_id: string;

    replayed: boolean;
}> {
    const response = await api.post(
        `/assistant/generations/${generationId}/apply`,

        // Without one, the workflow gets the proposed title.
        name ? { name } : {},

        { headers: headers(organizationId) },
    );

    return response.data.data;
}

export async function getAssistantUsage(
    organizationId: string,
): Promise<AssistantUsage> {
    const response = await api.get(
        '/assistant/usage',

        { headers: headers(organizationId) },
    );

    return response.data.data;
}

export async function getAssistantPrompts(
    organizationId: string,
    page = 1,
): Promise<PaginatedResponse<AssistantPrompt>> {
    const response = await api.get(
        '/assistant/prompts',

        {
            headers: headers(organizationId),

            params: { page },
        },
    );

    return response.data;
}

export async function createAssistantPrompt(
    organizationId: string,
    name: string,
    instructions: string,
): Promise<void> {
    await api.post(
        '/assistant/prompts',

        { name, instructions },

        { headers: headers(organizationId) },
    );
}

export async function createPromptVersion(
    organizationId: string,
    promptId: string,
    expectedVersion: number,
    instructions: string,
): Promise<void> {
    await api.post(
        `/assistant/prompts/${promptId}/versions`,

        {
            expected_version: expectedVersion,

            instructions,
        },

        { headers: headers(organizationId) },
    );
}

export async function getPromptHistory(
    organizationId: string,
    promptId: string,
    page = 1,
) {
    const response = await api.get(
        `/assistant/prompts/${promptId}/versions`,

        {
            headers: headers(organizationId),

            params: { page },
        },
    );

    return response.data;
}

export async function archiveAssistantPrompt(
    organizationId: string,
    promptId: string,
): Promise<void> {
    await api.delete(
        `/assistant/prompts/${promptId}`,

        { headers: headers(organizationId) },
    );
}