import {
    useEffect,
    useState,
    type FormEvent,
} from "react";

import { Link } from "react-router-dom";

import { ExternalLink, KeyRound, LockKeyhole, Unplug } from "lucide-react";

import { aiApi } from "../../../api/aiApi";

import { askUser } from "../../../utils/dialog";
import { errorMessage } from "../../../utils/errorMessage";

import { useAuthStore } from "../../auth/authStore";

import Loader from "../../../components/Loader";
import GlassCard from "../../../components/GlassCard";
import { PLAIN_BUTTON, PRIMARY_BUTTON } from "../../../utils/depth";

import ConnectionCard from "../components/ConnectionCard";
import ModelTable from "../components/ModelTable";
import ProviderOverview from "../components/ProviderOverview";

import {
    providerKeyUrls,
    providerLocations,
    providerNames,
    type AiCredential,
    type AiModel,
    type AiProvider,
} from "../types/ai";

// The form can be far below the messages, so a new one is scrolled into view.
const showMessage = (element: HTMLElement | null) =>
    element?.scrollIntoView?.({ block: "nearest" });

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

    const [location, setLocation] = useState("");

    const [rotationId, setRotationId] =
        useState<string | null>(null);

    const [loaded, setLoaded] = useState(false);

    const [busy, setBusy] = useState(false);

    const [error, setError] = useState("");

    const [notice, setNotice] = useState("");

    // Goes up each time "Add key" is used, to move the focus to the form.
    const [addRequests, setAddRequests] = useState(0);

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

    const keyProvider = rotating?.provider ?? provider;

    const locationField = rotating ? undefined : providerLocations[provider];

    const connected = new Set(
        credentials
            .filter(item => item.enabled)
            .map(item => item.provider)
    );

    function startAdding(value: AiProvider) {
        setProvider(value);
        setLocation("");
        setRotationId(null);
        setApiKey("");
        setAddRequests(current => current + 1);
    }

    function startRotating(id: string) {
        setRotationId(id);
        setApiKey("");
        setAddRequests(0);
    }

    async function submit(
        event: FormEvent<HTMLFormElement>
    ) {
        event.preventDefault();

        setBusy(true);
        setError("");
        setNotice("");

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
                        ...(locationField && { location: location.trim() }),
                    }
                );

            setCredentials(current => [
                credential,
                ...current.filter(
                    item => item.id !== credential.id
                ),
            ]);

            setNotice(
                rotationId
                    ? `The key for "${credential.name}" was changed.`
                    : `"${credential.name}" was connected.`
            );
            setName("");
            setApiKey("");
            setLocation("");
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
        if (!(await askUser({
            title: "Disconnect this connection?",
            subject: name,
            text:
                "Published workflows that use it will stop working until " +
                "you add a new key to it, or choose another " +
                "connection and publish them again.",
            action: "Disconnect",
            tone: "danger",
            icon: Unplug,
        }))) {
            return;
        }

        setBusy(true);
        setError("");
        setNotice("");

        try {
            await aiApi.disconnectCredential(
                organizationId,
                id
            );

            setCredentials(current =>
                current.map(item =>
                    item.id === id
                        ? {
                            ...item,
                            enabled: false,
                            updated_at: new Date().toISOString(),
                        }
                        : item
                )
            );

            setNotice(`"${name}" was disconnected.`);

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

    const fieldClass =
        "w-full rounded-lg border border-slate-200 bg-white p-3 text-sm shadow-[inset_0_2px_4px_rgb(0_0_0/0.1)]";

    const form = canManage && (
        <div className="lg:sticky lg:top-24">
            <GlassCard colour="var(--color-brand-blue)" className="p-6">
                <form
                    onSubmit={submit}
                    className="space-y-4"
                >
                    <div>
                        <h2 className="text-lg font-semibold break-words">
                            {rotating
                                ? `Rotate API Key: ${rotating.name} (${providerNames[rotating.provider]})`
                                : "Connect AI Provider"}
                        </h2>

                        <p className="mt-1 text-sm text-gray-700">
                            {rotating
                                ? "The new key replaces the old one. Workflows using this connection don't need to change."
                                : "Add an API key from your provider account. The provider bills you for its use."}
                        </p>
                    </div>

                    {!rotating && (
                        <>
                            <label className="block space-y-2">
                                <span className="text-sm font-medium">Provider</span>

                                <select
                                    value={provider}
                                    onChange={event => {
                                        setProvider(
                                            event.target.value as AiProvider
                                        );
                                        setLocation("");
                                    }}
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
                                    Connection name
                                </span>

                                <input
                                    key={addRequests}
                                    autoFocus={addRequests > 0}
                                    required
                                    value={name}
                                    onChange={event =>
                                        setName(event.target.value)
                                    }
                                    placeholder="Support team key"
                                    maxLength={150}
                                    className={fieldClass}
                                />

                                <span className="block text-xs text-gray-700">
                                    Shown when choosing a connection in an AI node.
                                </span>
                            </label>
                        </>
                    )}

                    {locationField && (
                        <label className="block space-y-2">
                            <span className="text-sm font-medium">
                                {locationField.label}
                            </span>

                            <input
                                required
                                value={location}
                                onChange={event =>
                                    setLocation(event.target.value)
                                }
                                placeholder={locationField.placeholder}
                                maxLength={64}
                                autoCapitalize="none"
                                spellCheck={false}
                                className={fieldClass}
                            />

                            <span className="block text-xs text-gray-700">
                                {locationField.help}
                            </span>
                        </label>
                    )}

                    <label className="block space-y-2">
                        <span className="text-sm font-medium">API key</span>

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
                            placeholder={`Enter ${providerNames[keyProvider]} API key`}
                            className={fieldClass}
                        />
                    </label>

                    <a
                        href={providerKeyUrls[keyProvider]}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex items-center gap-1 text-sm font-medium text-brand-blue hover:text-brand-blue-dark"
                    >
                        Get a key from {providerNames[keyProvider]}
                        <ExternalLink aria-hidden="true" size={14}/>
                    </a>

                    <div className="flex flex-wrap gap-3">
                        <button
                            disabled={busy}
                            className={`rounded-lg bg-brand-blue px-5 py-2.5 text-sm font-medium text-white hover:bg-brand-blue-dark disabled:opacity-50 ${PRIMARY_BUTTON}`}
                        >
                            {busy ? "Saving..." : "Save Credential"}
                        </button>

                        {rotating && (
                            <button
                                type="button"
                                onClick={() => {
                                    setRotationId(null);
                                    setApiKey("");
                                }}
                                className={`rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium ${PLAIN_BUTTON}`}
                            >
                                Cancel
                            </button>
                        )}
                    </div>

                    <p className="flex gap-2 border-t border-slate-900/10 pt-4 text-xs text-gray-700">
                        <LockKeyhole
                            aria-hidden="true"
                            size={16}
                            className="shrink-0"
                        />
                        Keys are stored encrypted and are never shown again. Saving
                        doesn&apos;t test the key, so a wrong one only fails when a
                        workflow runs.
                    </p>
                </form>
            </GlassCard>
        </div>
    );

    return (
        <main className="mx-auto max-w-[112rem] space-y-8 px-5 py-8 sm:px-8">

            <header className="flex flex-wrap items-center justify-between gap-4">

                <div>
                    <h1 className="text-2xl font-bold">
                        AI Providers
                    </h1>

                    <p className="mt-1 text-gray-600">
                        Connect the AI services your workflows use, and
                        compare their models.
                    </p>
                </div>

                {canViewUsage && (
                    <Link
                        to="/ai/usage"
                        className={`rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium ${PLAIN_BUTTON}`}
                    >
                        Usage History
                    </Link>
                )}

            </header>

            {error && (
                <p
                    ref={showMessage}
                    role="alert"
                    className="rounded-lg bg-brand-red-light p-4 text-sm text-brand-red-dark"
                >
                    {error}
                </p>
            )}

            {notice && (
                <p
                    ref={showMessage}
                    role="status"
                    className="rounded-lg bg-brand-green-light p-4 text-sm text-brand-green-dark"
                >
                    {notice}
                </p>
            )}

            {!loaded && !error && (
                <Loader label="Loading AI settings..." />
            )}

            {loaded && (
                <ProviderOverview
                    credentials={credentials}
                    models={models}
                    onAddKey={canManage ? startAdding : undefined}
                />
            )}

            {loaded && (
                <section>
                    <h2 className="text-lg font-semibold">
                        Available Models
                    </h2>

                    {models.length ? (
                        <>
                            <p className="mt-1 mb-4 text-sm text-gray-600">
                                Prices are in US dollars and are used to
                                estimate costs. Your provider&apos;s bill may
                                differ. Without a price, the cost shows as
                                unknown.
                            </p>

                            <ModelTable
                                models={models}
                                connected={connected}
                            />
                        </>
                    ) : (
                        <p className="mt-1 text-sm text-gray-600">
                            No AI models are approved yet.
                        </p>
                    )}
                </section>
            )}

            <div className={
                canManage
                    ? "grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_24rem]"
                    : ""
            }>
                {/* Kept even when empty, so the form stays on the right. */}
                <section>
                    {loaded && (
                        <>
                            <h2 className="mb-4 text-lg font-semibold">
                                Connections
                            </h2>

                            {credentials.length ? (
                                <div className="space-y-6">
                                    {credentials.map(credential => (
                                        <ConnectionCard
                                            key={credential.id}
                                            credential={credential}
                                            canManage={canManage}
                                            busy={busy}
                                            rotating={
                                                credential.id === rotationId
                                            }
                                            onRotate={() =>
                                                startRotating(credential.id)
                                            }
                                            onDisconnect={() =>
                                                void disconnect(credential)
                                            }
                                        />
                                    ))}
                                </div>
                            ) : (
                                <div className="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center">
                                    <KeyRound
                                        aria-hidden="true"
                                        className="mx-auto mb-3 size-8 text-gray-400"
                                    />

                                    <p className="font-semibold">
                                        No connections yet
                                    </p>

                                    <p className="mt-1 text-sm text-gray-500">
                                        {canManage
                                            ? "Add an API key, then choose it in an AI node in your workflow."
                                            : "An admin has to add an API key before AI nodes can run."}
                                    </p>
                                </div>
                            )}
                        </>
                    )}
                </section>

                {form}
            </div>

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
