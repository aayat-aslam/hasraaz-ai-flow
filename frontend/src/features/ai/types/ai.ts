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
    status: string;
    error_code: string | null;
    input_tokens: number | null;
    output_tokens: number | null;
    cached_input_tokens: number | null;
    cache_creation_tokens: number | null;
    estimated_cost_micros: number | null;
    latency_ms: number | null;
    created_at: string;
}

export const providerNames: Record<AiProvider, string> = {
    openai: "OpenAI",
    anthropic: "Anthropic Claude",
    gemini: "Google Gemini",
};