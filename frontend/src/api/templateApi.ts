import { api } from './axios';

import type {
    ImportResult,
    PaginatedResponse,
    SubworkflowVersion,
    TemplateCategory,
    TemplateDetail,
    TemplateMetadata,
    TemplateScope,
    TemplateShare,
    WorkflowPackage,
    WorkflowTemplate,
} from '../features/templates/types';

const headers = (organizationId: string) => ({
    'X-Organization-Id': organizationId,
});

export async function getTemplates(
    organizationId: string,
    scope: TemplateScope,
    search = '',
    category?: TemplateCategory,
    page = 1,
): Promise<PaginatedResponse<WorkflowTemplate>> {
    const response = await api.get('/templates', {
        headers: headers(organizationId),
        params: { scope, search, category, page },
    });

    return response.data;
}

export async function getTemplate(
    organizationId: string,
    templateId: string,
    versionId: string,
): Promise<TemplateDetail> {
    const response = await api.get(
        `/templates/${templateId}/versions/${versionId}`,
        { headers: headers(organizationId) },
    );

    return response.data.data;
}

export async function createTemplate(
    organizationId: string,
    metadata: TemplateMetadata,
): Promise<TemplateDetail> {
    const response = await api.post(
        '/templates',
        metadata,
        { headers: headers(organizationId) },
    );

    return response.data.data;
}

export async function createTemplateVersion(
    organizationId: string,
    templateId: string,
    expectedVersion: number,
    metadata: TemplateMetadata,
): Promise<TemplateDetail> {
    const response = await api.post(
        `/templates/${templateId}/versions`,
        {
            ...metadata,
            expected_version: expectedVersion,
        },
        { headers: headers(organizationId) },
    );

    return response.data.data;
}

export async function getTemplateHistory(
    organizationId: string,
    templateId: string,
    page = 1,
) {
    const response = await api.get(
        `/templates/${templateId}/versions`,
        {
            headers: headers(organizationId),
            params: { page },
        },
    );

    return response.data;
}

export async function installTemplate(
    organizationId: string,
    templateId: string,
    versionId: string,
    name: string,
    idempotencyKey: string,
): Promise<ImportResult> {
    const response = await api.post(
        `/templates/${templateId}/versions/${versionId}/install`,
        { name },
        {
            headers: {
                ...headers(organizationId),
                'Idempotency-Key': idempotencyKey,
            },
        },
    );

    return response.data.data;
}

export async function shareTemplate(
    organizationId: string,
    templateId: string,
    versionId: string,
    recipientId: string,
): Promise<void> {
    await api.post(
        `/templates/${templateId}/shares`,
        {
            version_id: versionId,
            recipient_organization_id: recipientId,
            confirmed: true,
        },
        { headers: headers(organizationId) },
    );
}

export async function getTemplateShares(
    organizationId: string,
    templateId: string,
    page = 1,
): Promise<PaginatedResponse<TemplateShare>> {
    const response = await api.get(
        `/templates/${templateId}/shares`,
        {
            headers: headers(organizationId),
            params: { page },
        },
    );

    return response.data;
}

export async function revokeTemplateShare(
    organizationId: string,
    templateId: string,
    recipientId: string,
): Promise<void> {
    await api.delete(
        `/templates/${templateId}/shares/${recipientId}`,
        { headers: headers(organizationId) },
    );
}

export async function archiveTemplate(
    organizationId: string,
    templateId: string,
): Promise<void> {
    await api.delete(
        `/templates/${templateId}`,
        { headers: headers(organizationId) },
    );
}

export async function unlistTemplate(
    organizationId: string,
    templateId: string,
): Promise<void> {
    await api.post(
        `/templates/${templateId}/unlist`,
        {},
        { headers: headers(organizationId) },
    );
}

export async function exportWorkflow(
    organizationId: string,
    workflowId: string,
): Promise<WorkflowPackage> {
    const response = await api.get(
        `/workflows/${workflowId}/export`,
        { headers: headers(organizationId) },
    );

    return response.data.data;
}

export async function importWorkflow(
    organizationId: string,
    name: string,
    workflowPackage: WorkflowPackage,
    idempotencyKey: string,
): Promise<ImportResult> {
    const response = await api.post(
        '/workflows/import',
        {
            name,
            package: workflowPackage,
        },
        {
            headers: {
                ...headers(organizationId),
                'Idempotency-Key': idempotencyKey,
            },
        },
    );

    return response.data.data;
}

export async function getSubworkflows(
    organizationId: string,
    excludeWorkflowId?: string,
    page = 1,
): Promise<PaginatedResponse<SubworkflowVersion>> {
    const response = await api.get('/subworkflows', {
        headers: headers(organizationId),

        params: {
            exclude_workflow_id: excludeWorkflowId,
            page,
        },
    });

    return response.data;
}