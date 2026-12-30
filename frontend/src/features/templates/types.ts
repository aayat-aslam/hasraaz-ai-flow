export type TemplateScope =
    | 'marketplace'
    | 'library'
    | 'shared';

export type TemplateCategory =
    | 'productivity'
    | 'marketing'
    | 'support'
    | 'data'
    | 'development'
    | 'other';

export interface PortableNode {
    id: string;
    type: string;

    position: {
        x: number;
        y: number;
    };

    data: Record<string, unknown>;
}

export interface PortableEdge {
    id: string;
    source: string;
    target: string;
    sourceHandle?: string;
    targetHandle?: string;
}

export interface PortableGraph {
    nodes: PortableNode[];
    edges: PortableEdge[];
}

export interface WorkflowPackage {
    format: 'hasraaz.workflow';
    format_version: 1;
    checksum: string;
    definition: PortableGraph;
}

export interface WorkflowTemplate {
    template_id: string;
    version_id: string;
    version: number;
    name: string;
    description: string | null;
    category: TemplateCategory;
    checksum: string;
    created_at?: string;
}

export interface TemplateDetail
    extends WorkflowTemplate {
    definition: PortableGraph;
}

export interface TemplateMetadata {
    workflow_id: string;
    name: string;
    description: string;
    category: TemplateCategory;
    confirmed: boolean;
}

export interface TemplateShare {
    recipient_organization_id: string;
    recipient_name: string;
    version_id: string;
    created_at: string;
    updated_at: string;
}

export interface SubworkflowVersion {
    workflow_id: string;
    version_id: string;
    name: string;
    version: number;
    published_at: string;
}

export interface PaginatedResponse<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
}

export interface ImportResult {
    workflow_id: string;
    replayed: boolean;
}