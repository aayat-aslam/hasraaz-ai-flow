import { api } from "./axios";

import type {
    Workflow,
    WorkflowDefinition,
    WorkflowVersion,
    PaginatedResponse,
} from "../features/workflows/types/workflow";

export interface CreateWorkflowPayload {
    name: string;
    description?: string;
}

export const workflowApi = {
    async list(page = 1, organizationId?: string) {
        const response = await api.get<
            PaginatedResponse<Workflow>
        >("/workflows", {
            params: { page },
            headers: organizationId
                ? { "X-Organization-Id": organizationId }
                : {},
        });

        return response.data;
    },

    async get(id: string, organizationId?: string) {
        const response = await api.get<{ data: Workflow }>(
            `/workflows/${id}`,
            {
                headers: organizationId
                    ? { "X-Organization-Id": organizationId }
                    : {},
            }
        );

        return response.data.data;
    },

    async create(payload: CreateWorkflowPayload) {
        const response = await api.post<{ data: Workflow }>(
            "/workflows",
            payload
        );

        return response.data.data;
    },

    async update(
        id: string,
        payload: Partial<CreateWorkflowPayload>
    ) {
        const response = await api.patch<{ data: Workflow }>(
            `/workflows/${id}`,
            payload
        );

        return response.data.data;
    },

    async saveDraft(
        id: string,
        definition: WorkflowDefinition,
        revision: number,
        organizationId?: string
    ) {
        const response = await api.put<{ data: Workflow }>(
            `/workflows/${id}/draft`,
            {
                definition,
                revision,
            },
            {
                headers: organizationId
                    ? { "X-Organization-Id": organizationId }
                    : {},
            }
        );

        return response.data.data;
    },

    async publish(
        id: string,
        revision: number,
        organizationId?: string
    ) {
        const response = await api.post<{
            data: WorkflowVersion;
            workflow: Workflow;
        }>(
            `/workflows/${id}/publish`,
            {
                revision,
            },
            {
                headers: organizationId
                    ? { "X-Organization-Id": organizationId }
                    : {},
            }
        );

        return response.data;
    },

    /** Starts the published version. The same key never starts a second run. */
    async run(
        id: string,
        input: Record<string, unknown>,
        idempotencyKey: string,
        organizationId: string
    ) {
        const response = await api.post<{ data: { id: string } }>(
            `/workflows/${id}/executions`,
            { input },
            {
                headers: {
                    "X-Organization-Id": organizationId,
                    "Idempotency-Key": idempotencyKey,
                },
            }
        );

        return response.data.data;
    },

    /** Saves an image, and answers with what to put in the input for it. */
    async uploadImage(
        id: string,
        image: Blob,
        name: string,
        organizationId: string
    ) {
        const form = new FormData();
        form.append("image", image, name);

        const response = await api.post<{ data: Record<string, string> }>(
            `/workflows/${id}/files`,
            form,
            {
                headers: {
                    "Content-Type": "multipart/form-data",
                    "X-Organization-Id": organizationId,
                },
            }
        );

        return response.data.data;
    },

    async versions(id: string, page = 1) {
        const response = await api.get<
            PaginatedResponse<WorkflowVersion>
        >(`/workflows/${id}/versions`, {
            params: { page },
        });

        return response.data;
    },

    async delete(id: string) {
        await api.delete(`/workflows/${id}`);
    },
};
