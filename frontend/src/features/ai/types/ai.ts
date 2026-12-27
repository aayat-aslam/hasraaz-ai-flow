export type AiProvider =
    | "openai"
    | "anthropic"
    | "gemini";

export interface AiCredential {
    id: string;
    provider: AiProvider;
    name: string;
    enabled: boolean;
    created_at: string;
    updated_at: string;
}

export interface AiModel {
    id: number;
    provider: AiProvider;
    model: string;
    name: string;
    supports_structured_output: boolean;
    max_output_tokens: number;
    input_price_micros_per_million: number | null;
    output_price_micros_per_million: number | null;
    enabled: boolean;
}

export interface AiUsage {
    id: string;
    execution_id: string;
    node_execution_id: string;
    provider: AiProvider;
    model: string;
    status: AiCallStatus;
    error_code: string | null;
    input_tokens: number | null;
    output_tokens: number | null;
    cached_input_tokens: number | null;
    cache_creation_tokens: number | null;
    estimated_cost_micros: number | null;
    latency_ms: number | null;
    created_at: string;
    workflow_name: string;
}

export type AiCallStatus =
    | "started"
    | "completed"
    | "failed"
    | "rejected"
    // The provider may have processed the request, but gave no usable answer.
    | "unknown";

/** Totals for every call, not only one page. */
export interface AiUsageSummary {
    calls: number;
    completed: number;
    input_tokens: number;
    output_tokens: number;
    estimated_cost_micros: number;
    // Calls that may have cost something, but have no estimate.
    without_cost: number;
}

export const providerNames: Record<AiProvider, string> = {
    openai: "OpenAI",
    anthropic: "Anthropic Claude",
    gemini: "Google Gemini",
};

// From the providers' logos.
export const providerColours: Record<AiProvider, string> = {
    openai: "#3f3f46",
    anthropic: "#d97757",
    gemini: "#3186ff",
};

// Where each provider lets you create an API key.
export const providerKeyUrls: Record<AiProvider, string> = {
    openai: "https://platform.openai.com/api-keys",
    anthropic: "https://platform.claude.com/settings/keys",
    gemini: "https://aistudio.google.com/apikey",
};

export const providers = Object.keys(providerNames) as AiProvider[];
