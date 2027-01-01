import { useEffect, useState } from "react";

import { Plug, Search, Unplug } from "lucide-react";
import { useLocation, useNavigate } from "react-router-dom";

import { integrationApi } from "../../../api/integrationApi";
import Loader from "../../../components/Loader";
import { askUser } from "../../../utils/dialog";
import { errorMessage } from "../../../utils/errorMessage";
import { useAuthStore } from "../../auth/authStore";
import ConnectForm from "../components/ConnectForm";
import ConnectionCard from "../components/ConnectionCard";
import ServiceCard from "../components/ServiceCard";
import type {
    IntegrationCatalog,
    IntegrationConnection,
    IntegrationProviderDefinition,
    PendingOAuth,
} from "../types/integration";
import { byCategory } from "../utils/services";

// The buttons can be far below the messages, so a new one is scrolled into view.
const showMessage = (element: HTMLElement | null) =>
    element?.scrollIntoView?.({ block: "nearest" });

interface Props {
    organizationId: string;
    canManage: boolean;
}

function Marketplace({ organizationId, canManage }: Props) {
    const location = useLocation();
    const navigate = useNavigate();

    const [catalog, setCatalog] = useState<IntegrationCatalog | null>(null);

    const [connections, setConnections] = useState<IntegrationConnection[]>([]);

    // The number makes the form start again when a service is chosen twice.
    const [form, setForm] = useState<{
        id: number;
        service: IntegrationProviderDefinition;
        name: string;
    } | null>(null);

    const [search, setSearch] = useState("");

    const [busy, setBusy] = useState(false);

    const [error, setError] = useState("");

    // The callback page leaves a message when a sign-in is finished.
    const [notice, setNotice] = useState<string>(location.state?.notice ?? "");

    useEffect(() => {
        // Otherwise it would be shown again after a reload.
        if (location.state) navigate(".", { replace: true, state: null });
    }, [location.state, navigate]);

    useEffect(() => {
        let active = true;

        Promise.all([
            integrationApi.catalog(organizationId),
            integrationApi.connections(organizationId),
        ])
            .then(([catalogResult, connectionResult]) => {
                if (!active) return;

                setCatalog(catalogResult);
                setConnections(connectionResult);
            })
            .catch((error) => {
                if (active) {
                    setError(
                        errorMessage(error, "Unable to load integrations.")
                    );
                }
            });

        return () => {
            active = false;
        };
    }, [organizationId]);

    function openForm(service: IntegrationProviderDefinition, name: string) {
        setForm((current) => ({ id: (current?.id ?? 0) + 1, service, name }));
        setError("");
        setNotice("");
    }

    async function connect(
        name: string,
        configuration: Record<string, string>
    ) {
        if (!form) return;

        const { id, auth } = form.service;

        setBusy(true);
        setError("");
        setNotice("");

        try {
            if (auth === "oauth") {
                const { authorization_url, state, browser_proof } =
                    await integrationApi.startOAuth(organizationId, id, name);

                const pending: PendingOAuth = {
                    provider: id,
                    organizationId,
                    state,
                    browser_proof,
                };

                sessionStorage.setItem(
                    "hasraaz:connector-oauth",
                    JSON.stringify(pending)
                );

                window.location.assign(authorization_url);

                return;
            }

            const connection = await integrationApi.create(
                organizationId,
                id,
                name,
                configuration
            );

            setConnections((current) => [connection, ...current]);
            setNotice(`"${connection.name}" was connected.`);
            setForm(null);
        } catch (error) {
            // The form stays as it is, so a mistake can be corrected.
            setError(
                errorMessage(
                    error,
                    "Unable to create connection. Check the configuration."
                )
            );
        } finally {
            setBusy(false);
        }
    }

    async function disconnect({ id, name }: IntegrationConnection) {
        if (
            !(await askUser({
                title: "Disconnect this connection?",
                subject: name,
                text:
                    "Published workflows that use it will stop working until " +
                    "you choose another connection and publish them again.",
                action: "Disconnect",
                tone: "danger",
                icon: Unplug,
            }))
        ) {
            return;
        }

        setBusy(true);
        setError("");
        setNotice("");

        try {
            await integrationApi.disconnect(organizationId, id);

            setConnections((current) =>
                current.map((item) =>
                    item.id === id
                        ? { ...item, status: "disconnected", expires_at: null }
                        : item
                )
            );
            setNotice(`"${name}" was disconnected.`);
        } catch (error) {
            setError(errorMessage(error, "Unable to disconnect integration."));
        } finally {
            setBusy(false);
        }
    }

    const services = catalog?.providers ?? [];

    const query = search.trim().toLowerCase();

    // The name of a category finds all of its services.
    const found = byCategory(services)
        .map((category) => ({
            ...category,
            services: category.services.filter((item) =>
                `${category.name}\n${item.name}`.toLowerCase().includes(query)
            ),
        }))
        .filter((category) => category.services.length > 0);

    const card = (connection: IntegrationConnection) => {
        const service = services.find(
            (item) => item.id === connection.provider
        );

        return (
            <ConnectionCard
                key={connection.id}
                connection={connection}
                serviceName={service?.name ?? connection.provider}
                canManage={canManage}
                busy={busy}
                onReconnect={
                    service?.available
                        ? () => openForm(service, connection.name)
                        : undefined
                }
                onDisconnect={() => void disconnect(connection)}
            />
        );
    };

    // What needs attention comes first.
    const current = [
        ...connections.filter((item) => item.status === "reconnect_required"),
        ...connections.filter((item) => item.status === "active"),
    ];
    const disconnected = connections.filter(
        (item) => item.status === "disconnected"
    );

    return (
        <main className="mx-auto max-w-[112rem] space-y-8 px-5 py-8 sm:px-8">
            <header>
                <h1 className="text-2xl font-bold">Integrations</h1>

                <p className="mt-1 text-gray-600">
                    Connect the apps your team uses, then add them to a workflow
                    with an Integration node.
                </p>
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

            {!catalog && !error && <Loader label="Loading integrations..." />}

            {form && (
                <ConnectForm
                    key={form.id}
                    service={form.service}
                    defaultName={form.name}
                    busy={busy}
                    onSubmit={(name, configuration) =>
                        void connect(name, configuration)
                    }
                    onCancel={() => {
                        setForm(null);
                        setError("");
                    }}
                />
            )}

            {catalog && (
                <>
                    <section aria-labelledby="services">
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-4">
                            <h2 id="services" className="text-lg font-semibold">
                                Available services
                            </h2>

                            <label className="relative w-full sm:w-72">
                                <Search
                                    aria-hidden="true"
                                    size={16}
                                    className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-gray-500"
                                />

                                <input
                                    type="search"
                                    aria-label="Search integrations"
                                    placeholder="Search integrations..."
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    className="w-full rounded-lg border border-slate-200 bg-white py-2.5 pr-3 pl-9 text-sm"
                                />
                            </label>
                        </div>

                        {found.length ? (
                            <div className="space-y-8">
                                {found.map((category, index) => (
                                    <section
                                        key={category.name}
                                        aria-labelledby={`category-${index}`}
                                    >
                                        <h3
                                            id={`category-${index}`}
                                            className="mb-3 font-medium text-gray-700"
                                        >
                                            {category.name}
                                        </h3>

                                        <div className="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                                            {category.services.map((service) => (
                                                <ServiceCard
                                                    key={service.id}
                                                    service={service}
                                                    connected={
                                                        connections.filter(
                                                            (item) =>
                                                                item.provider ===
                                                                    service.id &&
                                                                item.status === "active"
                                                        ).length
                                                    }
                                                    needsReconnecting={connections.some(
                                                        (item) =>
                                                            item.provider === service.id &&
                                                            item.status ===
                                                                "reconnect_required"
                                                    )}
                                                    selected={
                                                        form?.service.id === service.id
                                                    }
                                                    busy={busy}
                                                    onConnect={
                                                        canManage
                                                            ? () =>
                                                                openForm(
                                                                    service,
                                                                    `${service.name} Connection`
                                                                )
                                                            : undefined
                                                    }
                                                />
                                            ))}
                                        </div>
                                    </section>
                                ))}
                            </div>
                        ) : (
                            <p className="text-sm text-gray-600">
                                No service matches your search.
                            </p>
                        )}
                    </section>

                    <section aria-labelledby="connections">
                        <h2
                            id="connections"
                            className="mb-4 text-lg font-semibold"
                        >
                            Your connections
                        </h2>

                        {current.length ? (
                            <div className="grid gap-6 md:grid-cols-2">
                                {current.map(card)}
                            </div>
                        ) : (
                            <div className="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center">
                                <Plug
                                    aria-hidden="true"
                                    className="mx-auto mb-3 size-8 text-gray-400"
                                />

                                <p className="font-semibold">
                                    {disconnected.length
                                        ? "No active connections"
                                        : "No connections yet"}
                                </p>

                                <p className="mt-1 text-sm text-gray-500">
                                    {canManage
                                        ? "Connect a service above, then choose it in an Integration node in your workflow."
                                        : "An admin has to connect a service before Integration nodes can run."}
                                </p>
                            </div>
                        )}

                        {disconnected.length > 0 && (
                            <details className="mt-6">
                                <summary className="cursor-pointer text-sm font-medium text-gray-700">
                                    Disconnected ({disconnected.length})
                                </summary>

                                <div className="mt-4 grid gap-6 md:grid-cols-2">
                                    {disconnected.map(card)}
                                </div>
                            </details>
                        )}
                    </section>
                </>
            )}
        </main>
    );
}

export default function IntegrationMarketplacePage() {
    const user = useAuthStore((state) => state.user);

    const organizationId =
        user?.current_organization_id ?? user?.organizations[0]?.id;

    const permissions =
        user?.organizations.find((item) => item.id === organizationId)
            ?.permissions ?? [];

    if (!organizationId || !permissions.includes("integrations.view")) {
        return <p className="p-6">Integration access is unavailable.</p>;
    }

    return (
        <Marketplace
            key={organizationId}
            organizationId={organizationId}
            canManage={permissions.includes("integrations.manage")}
        />
    );
}
