export type AiProvider =
    | "openai"
    | "anthropic"
    | "gemini"
    | "deepseek"
    | "perplexity"
    | "elevenlabs"
    | "mistral"
    | "nvidia"
    | "meta"
    | "microsoft"
    | "aws"
    | "together";

export interface AiCredential {
    id: string;
    provider: AiProvider;
    name: string;
    // The Azure resource name or AWS region. Others have none.
    location?: string | null;
    enabled: boolean;
    created_at: string;
    updated_at: string;
}

export interface AiModel {
    id: number;
    provider: AiProvider;
    model: string;
    name: string;
    // What it is good at. Models you added yourself have none.
    description?: string | null;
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
    deepseek: "DeepSeek",
    perplexity: "Perplexity",
    elevenlabs: "ElevenLabs",
    mistral: "Mistral AI",
    nvidia: "NVIDIA",
    meta: "Meta",
    microsoft: "Microsoft",
    aws: "Amazon Web Services",
    together: "Together AI",
};

// From the providers' logos.
export const providerColours: Record<AiProvider, string> = {
    openai: "#3f3f46",
    anthropic: "#d97757",
    gemini: "#3186ff",
    deepseek: "#4d6bfe",
    perplexity: "#22b8cd",
    elevenlabs: "#52525b",
    mistral: "#fa500f",
    nvidia: "#74b71b",
    meta: "#0082fb",
    microsoft: "#00a4ef",
    aws: "#ff9900",
    together: "#ef2cc1",
};

// Where each provider lets you create an API key.
export const providerKeyUrls: Record<AiProvider, string> = {
    openai: "https://platform.openai.com/api-keys",
    anthropic: "https://platform.claude.com/settings/keys",
    gemini: "https://aistudio.google.com/apikey",
    deepseek: "https://platform.deepseek.com/api_keys",
    perplexity: "https://console.perplexity.ai",
    elevenlabs: "https://elevenlabs.io/app/developers/api-keys",
    mistral: "https://console.mistral.ai/api-keys",
    nvidia: "https://build.nvidia.com/settings/api-keys",
    meta: "https://dev.meta.ai",
    microsoft: "https://ai.azure.com",
    aws: "https://console.aws.amazon.com/bedrock/home#/api-keys",
    together: "https://api.together.ai/settings/api-keys",
};

/** Reads a text aloud: it needs a voice instead of a prompt, and returns audio. */
export const isSpeech = (provider: unknown) => provider === "elevenlabs";

interface LocationField {
    label: string;
    placeholder: string;
    help: string;
}

// These two have an address per customer or region, so a key is not enough.
export const providerLocations: Partial<Record<AiProvider, LocationField>> = {
    microsoft: {
        label: "Azure resource name",
        placeholder: "my-company-ai",
        help: "The first part of your endpoint, before .openai.azure.com. In Azure, give the deployment the same name as the model.",
    },
    aws: {
        label: "AWS region",
        placeholder: "us-east-1",
        help: "The region where you use Amazon Bedrock. Create a long-term Bedrock API key; short-term keys stop working after 12 hours.",
    },
};

export const providers = Object.keys(providerNames) as AiProvider[];
