import { useEffect, useState } from "react";

import {
    aiApi,
    type AiCredential,
    type AiModel,
} from "../../../../api/aiApi";

const PROVIDERS = [
    { value: "openai", label: "OpenAI" },
    { value: "anthropic", label: "Anthropic" },
    { value: "gemini", label: "Gemini" },
];

const fieldClass =
    "w-full rounded-lg border border-slate-200 p-3 text-sm";

interface Option {
    value: string;
    label: string;
}

interface Props {
    organizationId: string;
    data: Record<string, unknown>;
    readOnly: boolean;
    onChange: (changes: Record<string, unknown>, field: string) => void;
}

export default function AiNodeFields({
    organizationId,
    data,
    readOnly,
    onChange,
}: Props) {
    const [catalog, setCatalog] = useState<{
        credentials: AiCredential[];
        models: AiModel[];
    } | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        let active = true;

        Promise.all([
            aiApi.credentials(organizationId),
            aiApi.models(organizationId),
        ]).then(
            ([credentials, models]) => {
                if (active) {
                    setCatalog({ credentials, models });
                }
            },
            () => {
                if (active) {
                    setFailed(true);
                }
            }
        );

        return () => {
            active = false;
        };
    }, [organizationId]);

    const text = (key: string) => String(data[key] ?? "");

    const provider = text("provider");
    const providerName =
        PROVIDERS.find((item) => item.value === provider)?.label ?? provider;

    const credentials = (catalog?.credentials ?? []).filter(
        (item) => item.provider === provider && item.enabled
    );
    const models = (catalog?.models ?? []).filter(
        (item) => item.provider === provider
    );
    const model = models.find((item) => item.model === text("model"));

    const select = (
        key: string,
        label: string,
        options: Option[],
        choose = (value: string) => onChange({ [key]: value }, key),
        value = text(key)
    ) => (
        <label className="block space-y-2">
            <span className="text-sm font-medium">{label}</span>

            <select
                value={value}
                disabled={readOnly}
                onChange={(event) => choose(event.target.value)}
                className={fieldClass}
            >
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </label>
    );

    // Keep showing a saved choice that is no longer offered.
    const choices = (key: string, prompt: string, options: Option[]) => {
        const saved = text(key);
        const missing =
            saved !== "" && !options.some((item) => item.value === saved);

        return [
            { value: "", label: prompt },
            ...(missing
                ? [{
                    value: saved,
                    label: catalog
                        ? `${key === "model" ? saved : "Saved key"} (unavailable)`
                        : "Loading...",
                }]
                : []),
            ...options,
        ];
    };

    const hint = (message: string) => (
        <p className="text-xs text-gray-500">{message}</p>
    );

    return (
        <>
            {failed && (
                <p role="alert" className="text-sm text-brand-red-dark">
                    Couldn&apos;t load the AI models and API keys. Select the
                    node again to retry.
                </p>
            )}

            {select("provider", "AI Provider", PROVIDERS, (value) =>
                // Keys and models belong to one provider.
                onChange(
                    { provider: value, model: "", credential_id: null },
                    "provider"
                )
            )}

            {select(
                "credential_id",
                "API Key",
                choices(
                    "credential_id",
                    "Choose an API key",
                    credentials.map((item) => ({
                        value: item.id,
                        label: item.name,
                    }))
                )
            )}
            {catalog && credentials.length === 0 &&
                hint(`No ${providerName} API key yet. An admin has to add one.`)}

            {select(
                "model",
                "Model",
                choices(
                    "model",
                    "Choose a model",
                    models.map((item) => ({
                        value: item.model,
                        label: item.name,
                    }))
                )
            )}
            {catalog && models.length === 0 &&
                hint(`No ${providerName} model is approved yet.`)}

            <label className="block space-y-2">
                <span className="text-sm font-medium">Prompt</span>
                <textarea
                    rows={5}
                    value={text("prompt")}
                    disabled={readOnly}
                    onChange={(event) =>
                        onChange({ prompt: event.target.value }, "prompt")
                    }
                    className={fieldClass}
                />
            </label>

            {select(
                "response_format",
                "Answer Format",
                [
                    { value: "text", label: "Text" },
                    { value: "json", label: "JSON" },
                ],
                undefined,
                text("response_format") || "text"
            )}

            {data.response_format === "json" && (
                <>
                    <label className="block space-y-2">
                        <span className="text-sm font-medium">
                            JSON Fields
                        </span>
                        <textarea
                            rows={4}
                            value={text("schema_fields")}
                            disabled={readOnly}
                            placeholder='{"summary": "string", "score": "integer"}'
                            onChange={(event) =>
                                onChange(
                                    { schema_fields: event.target.value },
                                    "schema_fields"
                                )
                            }
                            className={`${fieldClass} font-mono`}
                        />
                    </label>
                    {hint("Types: string, number, integer or boolean.")}
                    {model && !model.supports_structured_output &&
                        hint("This model can't answer in JSON.")}
                </>
            )}

            <label className="block space-y-2">
                <span className="text-sm font-medium">
                    Output Token Limit
                </span>
                <input
                    type="number"
                    min={1}
                    max={model?.max_output_tokens}
                    value={text("max_output_tokens")}
                    disabled={readOnly}
                    placeholder="Default"
                    onChange={(event) =>
                        onChange(
                            {
                                max_output_tokens:
                                    event.target.value === ""
                                        ? null
                                        : Number(event.target.value),
                            },
                            "max_output_tokens"
                        )
                    }
                    className={fieldClass}
                />
            </label>
            {model && hint(`Up to ${model.max_output_tokens} for this model.`)}
        </>
    );
}
