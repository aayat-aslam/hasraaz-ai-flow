import {
    useEffect,
    useState,
    type FormEvent,
} from "react";

import { Link } from "react-router-dom";

import { KeyRound, Trash2 } from "lucide-react";

import { aiApi } from "../../../api/aiApi";

import { errorMessage } from "../../../utils/errorMessage";

import { useAuthStore } from "../../auth/authStore";

import {
    providerNames,
    type AiCredential,
    type AiModel,
    type AiProvider,
} from "../types/ai";

function ProviderSettings({
                              organizationId,
                              canManage,
                              canViewUsage,
                          }: {
    organizationId: string;
    canManage: boolean;
    canViewUsage: boolean;
}) {
    const [credentials, setCredentials] =
        useState<AiCredential[]>([]);

    const [models, setModels] =
        useState<AiModel[]>([]);

    const [provider, setProvider] =
        useState<AiProvider>("openai");

    const [name, setName] = useState("");

    const [apiKey, setApiKey] = useState("");

    const [rotationId, setRotationId] =
        useState<string | null>(null);

    const [loaded, setLoaded] = useState(false);

    const [busy, setBusy] = useState(false);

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
                    setError("Unable to load AI settings.");
                }
            });

        return () => {
            active = false;
        };
    }, [organizationId]);

    const rotating = credentials.find(
        item => item.id === rotationId
    );

    async function submit(
        event: FormEvent<HTMLFormElement>
    ) {
        event.preventDefault();

        setBusy(true);
        setError("");

        try {
            const credential = rotationId
                ? await aiApi.rotateCredential(
                    organizationId,
                    rotationId,
                    apiKey
                )
                : await aiApi.createCredential(
                    organizationId,
                    {
                        provider,
                        name,
                        api_key: apiKey,
                    }
                );

            setCredentials(current => [
                credential,
                ...current.filter(
                    item => item.id !== credential.id
                ),
            ]);

            setName("");
            setApiKey("");
            setRotationId(null);

        } catch (error) {
            // Keep the key in the form, so a mistake can be corrected.
            setError(
                errorMessage(
                    error,
                    "Unable to save the AI credential."
                )
            );

        } finally {
            setBusy(false);
        }
    }

    async function disconnect({ id, name }: AiCredential) {
        if (!window.confirm(
            `Disconnect "${name}"?\n\n` +
            "Published workflows that use it will stop working until " +
            "you add a new key with Rotate Key, or choose another " +
            "connection and publish them again."
        )) {
            return;
        }

        setBusy(true);
        setError("");

        try {
            await aiApi.disconnectCredential(
                organizationId,
                id
            );

            setCredentials(current =>
                current.map(item =>
                    item.id === id
                        ? { ...item, enabled: false }
                        : item
                )
            );

            if (rotationId === id) {
                setRotationId(null);
                setApiKey("");
            }

        } catch (error) {
            setError(
                errorMessage(error, "Unable to disconnect credential.")
            );

        } finally {
            setBusy(false);
        }
    }

    return (
        <main className="mx-auto max-w-6xl space-y-8 p-8">

            <header className="flex items-center justify-between">

                <div>
                    <h1 className="text-2xl font-bold">
                        AI Providers
                    </h1>

                    <p className="mt-2 text-gray-500">
                        Manage organization AI connections.
                    </p>
                </div>

                {canViewUsage && (
                    <Link
                        to="/ai/usage"
                        className="rounded-lg border border-slate-200 px-4 py-2"
                    >
                        Usage History
                    </Link>
                )}

            </header>

            {error && (
                <p role="alert" className="text-brand-red-dark">
                    {error}
                </p>
            )}

            {canManage && (
                <form
                    onSubmit={submit}
                    className="space-y-4 rounded-xl border border-slate-200 bg-white p-6"
                >

                    <h2 className="font-semibold">
                        {rotating
                            ? `Rotate API Key: ${rotating.name} (${providerNames[rotating.provider]})`
                            : "Connect AI Provider"}
                    </h2>

                    {!rotationId && (
                        <>
                            <select
                                value={provider}
                                onChange={event =>
                                    setProvider(
                                        event.target.value as AiProvider
                                    )
                                }
                                className="w-full rounded-lg border border-slate-200 p-3"
                            >
                                {Object.entries(providerNames).map(
                                    ([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    )
                                )}
                            </select>

                            <input
                                required
                                value={name}
                                onChange={event =>
                                    setName(event.target.value)
                                }
                                placeholder="Connection name"
                                maxLength={150}
                                className="w-full rounded-lg border border-slate-200 p-3"
                            />
                        </>
                    )}

                    <input
                        // Starting a rotation moves the focus here.
                        key={rotationId ?? "new"}
                        autoFocus={rotationId !== null}
                        required
                        type="password"
                        autoComplete="new-password"
                        value={apiKey}
                        onChange={event =>
                            setApiKey(event.target.value)
                        }
                        placeholder="Enter provider API key"
                        className="w-full rounded-lg border border-slate-200 p-3"
                    />

                    <button
                        disabled={busy}
                        className="rounded-lg bg-brand-blue px-5 py-3 text-white disabled:opacity-50"
                    >
                        {busy ? "Saving..." : "Save Credential"}
                    </button>

                    {rotationId && (
                        <button
                            type="button"
                            onClick={() => {
                                setRotationId(null);
                                setApiKey("");
                            }}
                            className="ml-3 rounded-lg border border-slate-200 px-4 py-3"
                        >
                            Cancel
                        </button>
                    )}

                </form>
            )}

            <section>
                <h2 className="mb-4 text-lg font-semibold">
                    Connections
                </h2>

                {loaded && !credentials.length && (
                    <p className="text-gray-500">
                        {canManage
                            ? "No connections yet. Add an API key above to use AI in your workflows."
                            : "No connections yet. An admin has to add an API key."}
                    </p>
                )}

                <div className="grid gap-4 md:grid-cols-2">

                    {credentials.map(credential => (
                        <div
                            key={credential.id}
                            className="rounded-xl border border-slate-200 bg-white p-5"
                        >
                            <div className="flex items-center gap-3">

                                <KeyRound className="text-brand-blue"/>

                                <div className="flex-1">
                                    <h3 className="font-semibold">
                                        {credential.name}
                                    </h3>

                                    <p className="text-sm text-gray-500">
                                        {providerNames[credential.provider]}
                                    </p>
                                </div>

                                <span className={
                                    credential.enabled
                                        ? "text-sm text-brand-green-dark"
                                        : "text-sm text-gray-500"
                                }>
                  {credential.enabled
                      ? "Configured"
                      : "Disconnected"}
                </span>

                            </div>

                            {canManage && (
                                <div className="mt-4 flex gap-3">

                                    <button
                                        disabled={busy}
                                        className="text-sm text-brand-blue"
                                        onClick={() => {
                                            setRotationId(credential.id);
                                            setApiKey("");
                                        }}
                                    >
                                        Rotate Key
                                    </button>

                                    {credential.enabled && (
                                        <button
                                            disabled={busy}
                                            onClick={() =>
                                                void disconnect(credential)
                                            }
                                            className="flex gap-2 text-sm text-brand-red-dark"
                                        >
                                            <Trash2 size={16}/>
                                            Disconnect
                                        </button>
                                    )}

                                </div>
                            )}
                        </div>
                    ))}

                </div>
            </section>

            <section>
                <h2 className="mb-4 text-lg font-semibold">
                    Available Models
                </h2>

                {loaded && !models.length && (
                    <p className="text-gray-500">
                        No AI models are approved yet.
                    </p>
                )}

                <div className="space-y-3">

                    {models.map(model => (
                        <div
                            key={model.id}
                            className="flex justify-between rounded-lg border border-slate-200 bg-white p-4"
                        >
                            <div>
                                <p className="font-medium">
                                    {model.name}
                                </p>

                                <p className="text-sm text-gray-500">
                                    {model.model}
                                </p>
                            </div>

                            <div className="text-right text-sm">
                                <p>{providerNames[model.provider]}</p>

                                <p className="text-gray-500">
                                    {model.supports_structured_output
                                        ? "Text + JSON"
                                        : "Text"}
                                </p>
                            </div>
                        </div>
                    ))}

                </div>
            </section>

        </main>
    );
}

export default function AiProvidersPage() {
    const user = useAuthStore(state => state.user);

    const organizationId =
        user?.current_organization_id ??
        user?.organizations[0]?.id;

    const organization = user?.organizations.find(
        item => item.id === organizationId
    );

    if (!organizationId) {
        return <p>Select an organization.</p>;
    }

    return (
        <ProviderSettings
            key={organizationId}
            organizationId={organizationId}
            canManage={
                organization?.permissions.includes(
                    "integrations.manage"
                ) ?? false
            }
            canViewUsage={
                organization?.permissions.includes(
                    "billing.view"
                ) ?? false
            }
        />
    );
}
