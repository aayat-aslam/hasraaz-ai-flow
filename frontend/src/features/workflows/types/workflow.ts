export type WorkflowStatus =
    | "draft"
    | "published"
    | "archived";

export type WorkflowNodeType =
    | 'trigger'
    | 'ai'
    | 'http'
    | 'condition'
    | 'transform'
    | 'output'
    | 'switch'
    | 'loop'
    | 'merge'
    | 'filter'
    | 'delay'
    | 'connector'
    | 'subworkflow';

export interface WorkflowNodeData {
    [key: string]: unknown;

    /** The published version that a sub-workflow node runs. */
    workflow_version_id?: string;

    /** Set on AI-generated and imported nodes until someone configures them. */
    needs_configuration?: boolean;

    /** The AI assistant's tip for a node that still has to be configured. */
    configuration_hint?: string;
}

export interface WorkflowNode {
    id: string;
    type: WorkflowNodeType;
    position: {
        x: number;
        y: number;
    };
    data: WorkflowNodeData;
}

export interface WorkflowEdge {
    id: string;
    source: string;
    target: string;
    sourceHandle?: string | null;
    targetHandle?: string | null;
}

export interface WorkflowDefinition {
    nodes: WorkflowNode[];
    edges: WorkflowEdge[];
    settings: Record<string, unknown>;
}

export interface WorkflowVersion {
    id: string;
    workflow_id: string;
    version: number;
    definition: WorkflowDefinition;
    checksum: string;
    published_at: string;
}

export interface Workflow {
    id: string;
    organization_id: string;
    name: string;
    description: string | null;
    status: WorkflowStatus;
    draft_definition: WorkflowDefinition;
    published_version_id: string | null;
    published_version?: WorkflowVersion | null;
    created_at: string;
    updated_at: string;
    revision: number;

    can: {
        update: boolean;
        publish: boolean;
        delete: boolean;
        execute: boolean;
    };
}

export interface PaginatedResponse<T> {
    data: T[];
    links: Record<string, string | null>;
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
}
