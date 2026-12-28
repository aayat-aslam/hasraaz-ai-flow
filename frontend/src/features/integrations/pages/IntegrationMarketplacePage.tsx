import {
    useEffect,
    useState,
} from 'react';

import {
    useAuthStore,
} from '../../auth/authStore';

import {
    integrationApi,
} from '../../../api/integrationApi';

import type {
    IntegrationCatalog,
    IntegrationConnection,
    IntegrationProviderDefinition,
    PendingOAuth,
} from '../types/integration';

const descriptions: Record<string, string> = {
    google_sheets: 'Read and append spreadsheet data.',
    gmail: 'Send emails from your connected account.',
    slack: 'Send messages to Slack channels.',
    teams: 'Send Microsoft Teams channel messages.',
    discord: 'Send messages through incoming webhooks.',
    http: 'Connect authenticated external APIs.',
};

const inputClass =
    'w-full rounded-lg border border-slate-300 px-3 py-2';

interface Props {
    organizationId: string;
    canManage: boolean;
}

function Marketplace({
                         organizationId,
                         canManage,
                     }: Props) {

    const [catalog, setCatalog] =
        useState<IntegrationCatalog | null>(null);

    const [connections, setConnections] =
        useState<IntegrationConnection[]>([]);

    const [selected, setSelected] =
        useState<IntegrationProviderDefinition | null>(null);

    const [name, setName] = useState('');

    const [search, setSearch] = useState('');

    const [configuration, setConfiguration] =
        useState<Record<string, string>>({});

    const [loading, setLoading] = useState(true);

    const [saving, setSaving] = useState(false);

    const [error, setError] = useState('');

    useEffect(() => {

        let active = true;

        Promise.all([

            integrationApi.catalog(organizationId),

            integrationApi.connections(organizationId),

        ]).then(([catalogResult, connectionResult]) => {

            if (!active) return;

            setCatalog(catalogResult);

            setConnections(connectionResult);

        }).catch(() => {

            if (active) {

                setError('Unable to load integrations.');
            }

        }).finally(() => {

            if (active) setLoading(false);

        });

        return () => {
            active = false;
        };

    }, [organizationId]);

    function selectProvider(
        provider: IntegrationProviderDefinition
    ) {

        setSelected(provider);

        setName(`${provider.name} Connection`);

        setConfiguration({
            method: 'GET',
            auth_type: 'bearer',
        });

        setError('');
    }

    function updateConfiguration(
        key: string,
        value: string
    ) {

        setConfiguration(previous => ({
            ...previous,
            [key]: value,
        }));
    }

    function closeForm() {
        setSelected(null);
        setConfiguration({});
        setName('');
    }

    async function connect() {

        if (
            !selected
            || saving
            || !canManage
            || !name.trim()
        ) {
            return;
        }

        setSaving(true);

        setError('');

        try {

            if (selected.auth === 'oauth') {

                const result =
                    await integrationApi.startOAuth(

                        organizationId,

                        selected.id,

                        name.trim()
                    );

                const pending: PendingOAuth = {

                    provider: selected.id,

                    organizationId,

                    state: result.state,

                    browser_proof:
                    result.browser_proof,
                };

                sessionStorage.setItem(
                    'hasraaz:connector-oauth',
                    JSON.stringify(pending)
                );

                window.location.assign(
                    result.authorization_url
                );

                return;
            }

            if (
                selected.id !== 'http'
                && selected.id !== 'discord'
            ) {
                return;
            }

            const connection = await integrationApi.create(

                organizationId,

                selected.id,

                name.trim(),

                configuration
            );

            setConnections(previous => [
                connection,
                ...previous,
            ]);

            closeForm();

        } catch {

            setError(
                'Unable to create connection. Check the configuration.'
            );

        } finally {

            setSaving(false);
        }
    }

    async function disconnect(
        connection: IntegrationConnection
    ) {

        if (!canManage || saving) return;

        if (!window.confirm(
            `Disconnect ${connection.name}? Published workflows using it may stop working.`
        )) {
            return;
        }

        setSaving(true);

        setError('');

        try {

            await integrationApi.disconnect(

                organizationId,

                connection.id
            );

            setConnections(previous =>

                previous.map(item =>

                    item.id === connection.id
                        ? {
                            ...item,
                            status: 'disconnected',
                            expires_at: null,
                        }
                        : item
                )
            );

        } catch {

            setError(
                'Unable to disconnect integration.'
            );

        } finally {

            setSaving(false);
        }
    }

    const providers = catalog?.providers.filter(item =>
        item.name.toLowerCase().includes(
            search.toLowerCase()
        )
    ) ?? [];

    if (loading) {

        return (
            <p className="p-6">
                Loading integrations...
            </p>
        );
    }

    return (

        <main className="mx-auto max-w-7xl space-y-8 p-6">

            <header className="space-y-2">

                <h1 className="text-3xl font-semibold">
                    Integrations
                </h1>

                <p className="text-slate-500">
                    Connect external applications
                    to your workflows.
                </p>

            </header>

            {error && (

                <div
                    role="alert"
                    className="rounded-lg bg-red-50 p-4 text-red-700"
                >
                    {error}
                </div>
            )}

            <input

                className={`${inputClass} max-w-md`}

                placeholder="Search integrations..."

                aria-label="Search integrations"

                value={search}

                onChange={event =>
                    setSearch(event.target.value)
                }
            />

            <section className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">

                {providers.map(provider => {

                    const activeCount = connections.filter(

                        connection =>
                            connection.provider === provider.id
                            && connection.status === 'active'

                    ).length;

                    return (

                        <article

                            key={provider.id}

                            className="space-y-4 rounded-xl border bg-white p-5"

                        >

                            <div className="flex items-center justify-between">

                                <h2 className="font-semibold">
                                    {provider.name}
                                </h2>

                                {activeCount > 0 && (

                                    <span className="rounded-full bg-emerald-50 px-3 py-1 text-xs text-emerald-700">

                                        {activeCount} connected

                                    </span>
                                )}
                            </div>

                            <p className="text-sm text-slate-500">
                                {descriptions[provider.id]}
                            </p>

                            {!provider.available && (

                                <p className="text-sm text-amber-700">
                                    Provider configuration required.
                                </p>
                            )}

                            <button

                                className="w-full rounded-lg border px-4 py-2 text-sm font-medium disabled:opacity-50"

                                disabled={
                                    !canManage
                                    || !provider.available
                                    || saving
                                }

                                onClick={() =>
                                    selectProvider(provider)
                                }

                            >

                                {activeCount > 0
                                    ? 'Add connection'
                                    : 'Connect'}

                            </button>
                        </article>
                    );
                })}

            </section>

            {selected && (

                <section className="space-y-4 rounded-xl border bg-white p-6">

                    <h2 className="text-xl font-semibold">
                        Connect {selected.name}
                    </h2>

                    <label className="block space-y-2">

                        <span>Connection name</span>

                        <input

                            className={inputClass}

                            value={name}

                            onChange={event =>
                                setName(event.target.value)
                            }
                        />

                    </label>

                    {selected.id === 'discord' && (

                        <label className="block space-y-2">

                            <span>Discord webhook URL</span>

                            <input

                                type="password"

                                autoComplete="off"

                                className={inputClass}

                                value={
                                    configuration.webhook_url ?? ''
                                }

                                onChange={event =>
                                    updateConfiguration(
                                        'webhook_url',
                                        event.target.value
                                    )
                                }
                            />

                        </label>
                    )}

                    {selected.id === 'http' && (

                        <>

                            <label className="block space-y-2">

                                <span>Approved HTTPS URL</span>

                                <input

                                    className={inputClass}

                                    value={configuration.url ?? ''}

                                    placeholder="https://api.example.com/orders"

                                    onChange={event =>
                                        updateConfiguration(
                                            'url',
                                            event.target.value
                                        )
                                    }
                                />

                            </label>

                            <label className="block space-y-2">

                                <span>HTTP method</span>

                                <select

                                    className={inputClass}

                                    value={configuration.method}

                                    onChange={event =>
                                        updateConfiguration(
                                            'method',
                                            event.target.value
                                        )
                                    }
                                >

                                    {[
                                        'GET',
                                        'POST',
                                        'PUT',
                                        'PATCH',
                                        'DELETE',
                                    ].map(method => (

                                        <option
                                            key={method}
                                            value={method}
                                        >
                                            {method}
                                        </option>
                                    ))}

                                </select>

                            </label>

                            <label className="block space-y-2">

                                <span>Authentication type</span>

                                <select

                                    className={inputClass}

                                    value={
                                        configuration.auth_type
                                    }

                                    onChange={event => {

                                        setConfiguration(previous => ({

                                            url: previous.url,

                                            method: previous.method,

                                            auth_type:
                                            event.target.value,

                                        }));
                                    }}
                                >

                                    <option value="bearer">
                                        Bearer token
                                    </option>

                                    <option value="basic">
                                        Basic authentication
                                    </option>

                                    <option value="api_key">
                                        X-API-Key
                                    </option>

                                </select>

                            </label>

                            {configuration.auth_type === 'basic'
                                ? (

                                    <>

                                        <label className="block space-y-2">

                                            <span>Username</span>

                                            <input

                                                className={inputClass}

                                                autoComplete="off"

                                                value={
                                                    configuration.username ?? ''
                                                }

                                                onChange={event =>
                                                    updateConfiguration(
                                                        'username',
                                                        event.target.value
                                                    )
                                                }
                                            />

                                        </label>

                                        <label className="block space-y-2">

                                            <span>Password</span>

                                            <input

                                                type="password"

                                                autoComplete="new-password"

                                                className={inputClass}

                                                value={
                                                    configuration.password ?? ''
                                                }

                                                onChange={event =>
                                                    updateConfiguration(
                                                        'password',
                                                        event.target.value
                                                    )
                                                }
                                            />

                                        </label>

                                    </>

                                ) : (

                                    <label className="block space-y-2">

                                        <span>Token or API key</span>

                                        <input

                                            type="password"

                                            autoComplete="off"

                                            className={inputClass}

                                            value={
                                                configuration.token ?? ''
                                            }

                                            onChange={event =>
                                                updateConfiguration(
                                                    'token',
                                                    event.target.value
                                                )
                                            }
                                        />

                                    </label>

                                )}
                        </>
                    )}

                    <div className="flex gap-3">

                        <button

                            disabled={saving}

                            className="rounded-lg bg-blue-600 px-5 py-2 text-white disabled:opacity-50"

                            onClick={connect}

                        >

                            {saving
                                ? 'Connecting...'
                                : 'Continue'}

                        </button>

                        <button

                            disabled={saving}

                            className="rounded-lg border px-5 py-2"

                            onClick={closeForm}

                        >

                            Cancel

                        </button>

                    </div>

                </section>
            )}

            <section className="space-y-4">

                <h2 className="text-xl font-semibold">
                    My connections
                </h2>

                {!connections.length && (

                    <p className="text-sm text-slate-500">
                        No integrations connected yet.
                    </p>
                )}

                {connections.map(connection => (

                    <article

                        key={connection.id}

                        className="flex items-center justify-between gap-4 rounded-xl border p-4"

                    >

                        <div>

                            <h3 className="font-medium">
                                {connection.name}
                            </h3>

                            <p className="text-sm text-slate-500">

                                {connection.provider}
                                {' · '}
                                {connection.status}

                            </p>

                        </div>

                        {connection.status !== 'disconnected'
                            && canManage && (

                                <button

                                    disabled={saving}

                                    onClick={() =>
                                        disconnect(connection)
                                    }

                                    className="text-sm font-medium text-red-600"

                                >

                                    Disconnect

                                </button>
                            )}

                    </article>

                ))}

            </section>

        </main>
    );
}

export default function IntegrationMarketplacePage() {

    const user = useAuthStore(state => state.user);

    const organizationId =
        user?.current_organization_id
        ?? user?.organizations[0]?.id;

    const organization = user?.organizations.find(

        item => item.id === organizationId
    );

    const permissions = organization?.permissions ?? [];

    if (
        !organizationId
        || !permissions.includes('integrations.view')
    ) {
        return (
            <p className="p-6">
                Integration access is unavailable.
            </p>
        );
    }

    return (

        <Marketplace

            key={organizationId}

            organizationId={organizationId}

            canManage={
                permissions.includes('integrations.manage')
            }
        />
    );
}