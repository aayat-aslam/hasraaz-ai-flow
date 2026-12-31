
import { useEffect, useState } from "react";
import { aiApi } from "../../../api/aiApi";
import {
    isSpeech,
    providerNames,
    type AiCredential,
    type AiModel,
} from "../types/ai";

interface Props {
    organizationId: string;
    data: Record<string, unknown>;
    readOnly: boolean;
    // The field name keeps edits to different fields apart when undoing.
    onChange: (
        data: Record<string, unknown>,
        field: string
    ) => void;
}
export default function AiNodeSettings({
                                           organizationId,
                                           data,
                                           readOnly,
                                           onChange,
                                       }: Props) {
    const [credentials, setCredentials] =
        useState<AiCredential[]>([]);

    const [models, setModels] =
        useState<AiModel[]>([]);

    const [loaded, setLoaded] = useState(false);

    const [error, setError] = useState("");

    useEffect(() => {
        let active = true;

        Promise.all([
            aiApi.credentials(organizationId),
            aiApi.models(organizationId),
        ])
            .then(([connections, catalog]) => {
                if (!active) return;

                setCredentials(connections);
                setModels(catalog);
                setLoaded(true);
            })
            .catch(() => {
                if (active) {
                    setError("Unable to load AI models and connections.");
                }
            });

        return () => {
            active = false;
        };

    }, [organizationId]);

    const provider = String(data.provider ?? "openai");

    const availableCredentials = credentials.filter(
        item =>
            item.provider === provider &&
            item.enabled
    );

    const availableModels = models.filter(
        item =>
            item.provider === provider &&
            item.enabled
    );

    const selectedModel = availableModels.find(
        item => item.model === data.model
    );

    const credentialId = String(data.credential_id ?? "");
    const modelId = String(data.model ?? "");

    const savedCredential = credentials.find(
        item => item.id === credentialId
    );

    function change(
        changes: Record<string, unknown>,
        field: string
    ) {
        onChange({ ...data, ...changes }, field);
    }

    function update(key: string, value: string) {
        change({ [key]: value }, key);
    }

    function selectModel(value: string) {
        const next = availableModels.find(
            item => item.model === value
        );

        change({
            model: value,
            // Keep the other settings if the new model allows them.
            ...(next?.supports_structured_output
                ? {}
                : { response_format: "text" }),
            ...(next &&
            Number(data.max_output_tokens ?? 0) > next.max_output_tokens
                ? { max_output_tokens: null }
                : {}),
        }, "model");
    }

    // A saved choice that is no longer offered stays visible, so it is
    // clear what has to be replaced.
    function savedOption(value: string, offered: boolean, name: string) {
        return value && !offered && (
            <option value={value}>
                {loaded ? `${name} (unavailable)` : "Loading..."}
            </option>
        );
    }

    const fieldClass = "w-full rounded-lg border border-slate-200 p-3 text-sm";

    return (
        <div className="space-y-4">
            {error && (
                <p role="alert" className="text-sm text-brand-red-dark">
                    {error}
                </p>
            )}
            <label className="block space-y-2">
        <span className="text-sm font-medium">
          Provider
        </span>
            <select
                disabled={readOnly}
                value={provider}
                onChange={event =>
                    change({
                        provider: event.target.value,
                        credential_id: "",
                        model: "",
                        response_format: "text",
                    }, "provider")
                }
                className={fieldClass}
            >
                {Object.entries(providerNames).map(
                    ([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    )
                )}
            </select>
            </label>
            <label className="block space-y-2">
        <span className="text-sm font-medium">
          API Connection
        </span>
            <select
                disabled={readOnly}
                value={credentialId}
                onChange={event =>
                    update(
                        "credential_id",
                        event.target.value
                    )
                }
                className={fieldClass}
            >
                <option value="">Select connection</option>
                {savedOption(
                    credentialId,
                    availableCredentials.some(
                        item => item.id === credentialId
                    ),
                    savedCredential?.name ?? "Saved connection"
                )}
                {availableCredentials.map(item => (
                    <option key={item.id} value={item.id}>
                        {item.name}
                    </option>
                ))}
            </select>
            </label>
            <label className="block space-y-2">
            <span className="text-sm font-medium">
              AI Model
            </span>
                <select
                    disabled={readOnly}
                    value={modelId}
                    onChange={event =>
                        selectModel(event.target.value)
                    }
                    className={fieldClass}
                >
                    <option value="">Select model</option>
                    {savedOption(
                        modelId,
                        Boolean(selectedModel),
                        modelId
                    )}
                    {availableModels.map(item => (
                        <option
                            key={item.id}
                            value={item.model}
                        >
                            {item.name}
                        </option>
                    ))}
                </select>
            </label>

            {isSpeech(provider) ? (
                <label className="block space-y-2">
                    <span className="text-sm font-medium">Voice ID</span>

                    <input
                        disabled={readOnly}
                        maxLength={64}
                        spellCheck={false}
                        value={String(data.voice_id ?? "")}
                        onChange={event =>
                            update("voice_id", event.target.value.trim())
                        }
                        className={fieldClass}
                    />

                    <span className="block text-xs text-gray-700">
                        Open{" "}
                        <a
                            href="https://elevenlabs.io/app/voice-library"
                            target="_blank"
                            rel="noreferrer"
                            className="font-medium text-brand-blue underline"
                        >
                            your voices in ElevenLabs
                        </a>
                        , and choose Copy voice ID in the menu of a voice. The
                        node reads the text of the node before it aloud, up to
                        5,000 characters, and returns an MP3 file.
                    </span>
                </label>
            ) : (
                <>
            <label className="block space-y-2">
        <span className="text-sm font-medium">
          Prompt
        </span>

                <textarea
                    disabled={readOnly}
                    rows={6}
                    maxLength={16000}
                    value={String(data.prompt ?? "")}
                    onChange={event =>
                        update("prompt", event.target.value)
                    }
                    className={fieldClass}
                />
            </label>

            <label className="block space-y-2">
        <span className="text-sm font-medium">
          Maximum Output Tokens
        </span>

                <input
                    type="number"
                    min={1}
                    max={Math.min(selectedModel?.max_output_tokens ?? 4096, 4096)}
                    disabled={readOnly}
                    value={String(data.max_output_tokens ?? "")}
                    placeholder="Default"
                    onChange={event =>
                        change({
                            max_output_tokens:
                                event.target.value === ""
                                    ? null
                                    : Number(event.target.value),
                        }, "max_output_tokens")
                    }
                    className={fieldClass}
                />
            </label>

            <label className="block space-y-2">
        <span className="text-sm font-medium">
          Response Format
        </span>

                <select
                    disabled={readOnly}
                    value={String(data.response_format ?? "text")}
                    onChange={event =>
                        update(
                            "response_format",
                            event.target.value
                        )
                    }
                    className={fieldClass}
                >
                    <option value="text">
                        Text
                    </option>

                    {(selectedModel?.supports_structured_output ||
                        data.response_format === "json") && (
                        <option value="json">
                            Structured JSON
                        </option>
                    )}
                </select>
            </label>

            {data.response_format === "json" && (
                <label className="block space-y-2">

          <span className="text-sm font-medium">
            JSON Fields
          </span>

                    <textarea
                        disabled={readOnly}
                        rows={6}
                        maxLength={4000}
                        placeholder={'{"category":"string","urgent":"boolean"}'}
                        value={String(data.schema_fields ?? "")}
                        onChange={event =>
                            update(
                                "schema_fields",
                                event.target.value
                            )
                        }
                        className={fieldClass + " font-mono"}
                    />

                </label>
            )}
                </>
            )}

            <p className="text-xs text-gray-500">
                Input data comes from the connected workflow nodes.
                AI API keys are stored separately.
            </p>

        </div>
    );
}
