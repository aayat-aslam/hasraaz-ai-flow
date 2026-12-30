import type {
    PortableGraph,
} from '../templates/types';

export type AssistantMode =
    | 'generate'
    | 'review'
    | 'optimize';

export type GenerationStatus =
    | 'queued'
    | 'running'
    | 'completed'
    | 'failed'
    | 'rejected'
    | 'unknown';

export interface AssistantModel {
    id: number;

    provider: string;

    model: string;

    name: string;

    max_output_tokens: number;
}

export interface AssistantCredential {
    id: string;

    provider: string;

    name: string;
}

export interface AssistantOptions {
    models: AssistantModel[];

    credentials: AssistantCredential[];

    node_catalog: Record<
        string,
        {
            description: string;

            requires_configuration: boolean;
        }
    >;
}

export interface SourceWorkflow {
    id: string;

    name: string;

    revision: number;

    status: string;
}

export interface AssistantPrompt {
    id: string;

    name: string;

    version_id: string;

    version: number;
}

export interface Recommendation {
    category:
        | 'performance'
        | 'cost'
        | 'reliability'
        | 'security'
        | 'configuration';

    node_key: string;

    message: string;
}

export interface AssistantResult {
    title: string;

    summary: string;

    definition: PortableGraph | null;

    configuration_hints: Record<string, string>;

    recommendations: Recommendation[];
}

export interface GenerationRequest {
    mode: AssistantMode;

    prompt: string;

    model_id: number;

    credential_id: string;

    prompt_version_id?: string;

    workflow_id?: string;

    expected_revision?: number;

    confirmed: boolean;
}

export interface GenerationSummary {
    id: string;

    status: GenerationStatus;

    mode: AssistantMode;

    provider: string;

    model: string;

    input_tokens: number | null;

    output_tokens: number | null;

    estimated_cost_micros: number | null;

    applied_workflow_id: string | null;

    error_code: string | null;

    created_at: string;
}

export interface GenerationDetail
    extends GenerationSummary {
    prompt: string;

    source_workflow_id: string | null;

    source_revision: number | null;

    latency_ms: number | null;

    result: AssistantResult | null;
}

export interface AssistantUsage {
    requests: number;

    completed: number;

    unknown: number;

    input_tokens: number;

    output_tokens: number;

    estimated_cost_micros: number;
}