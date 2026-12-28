import {
    useEffect,
    useState,
    type FormEvent,
} from 'react';

import GlassCard from '../../../components/GlassCard';
import Loader from '../../../components/Loader';
import { PLAIN_BUTTON, PRIMARY_BUTTON } from '../../../utils/depth';
import { errorMessage } from '../../../utils/errorMessage';

import {
    useAuthStore,
} from '../../auth/authStore';

import {
    integrationApi,
} from '../../../api/integrationApi';

import type {
    ConnectionStatus,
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

const statuses: Record<
    ConnectionStatus,
    { label: string; className: string }
> = {
    active: {
        label: 'Connected',
        className: 'bg-brand-green-light text-brand-green-dark',
    },
    reconnect_required: {
        label: 'Needs reconnecting',
        className: 'bg-brand-amber/20 text-slate-900',
    },
    disconnected: {
        label: 'Disconnected',
        className: 'bg-slate-100 text-slate-700',
    },
};

const inputClass =
    'w-full rounded-lg border border-slate-200 bg-white p-3 text-sm';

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

        }).catch(error => {

            if (active) {

                setError(errorMessage(
                    error,
                    'Unable to load integrations.'
                ));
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

    async function connect(
        event: FormEvent<HTMLFormElement>
    ) {

        event.preventDefault();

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

        } catch (error) {

            // The form stays as it is, so a mistake can be corrected.
            setError(errorMessage(
                error,
                'Unable to create connection. Check the configuration.'
            ));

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

        } catch (error) {

            setError(errorMessage(
                error,
                'Unable to disconnect integration.'
            ));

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
            <Loader label="Loading integrations..." />
        );
    }

    return (

        <main className="mx-auto max-w-6xl space-y-8 px-6 py-8">

            <header className="space-y-2">

                <h1 className="text-2xl font-bold">
                    Integrations
                </h1>

                <p className="text-gray-600">
                    Connect external applications
                    to your workflows.
                </p>

            </header>

            {error && (

                <div
                    role="alert"
                    className="rounded-lg bg-brand-red-light p-4 text-sm text-brand-red-dark"
                >
                    {error}
                </div>
            )}

            {selected && (

                <GlassCard
                    colour="var(--color-brand-blue)"
                    className="p-6"
                >

                    <form onSubmit={connect} className="space-y-4">

                    <h2 className="text-lg font-semibold">
                        Connect {selected.name}
                    </h2>

                    <label className="block space-y-2">

                        <span className="text-sm font-medium">Connection name</span>

                        <input

                            // Choosing a service moves the focus here, which
                            // also scrolls the form into view.
                            key={selected.id}

                            autoFocus

                            required

                            maxLength={100}

                            className={inputClass}

                            value={name}

                            onChange={event =>
                                setName(event.target.value)
                            }
                        />

                    </label>

                    {selected.id === 'discord' && (

                        <label className="block space-y-2">

                            <span className="text-sm font-medium">Discord webhook URL</span>

                            <input

                                type="password"

                                required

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

                                <span className="text-sm font-medium">Approved HTTPS URL</span>

                                <input

                                    required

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

                                <span className="text-sm font-medium">HTTP method</span>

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

                                <span className="text-sm font-medium">Authentication type</span>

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

                                            <span className="text-sm font-medium">Username</span>

                                            <input

                                                required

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

                                            <span className="text-sm font-medium">Password</span>

                                            <input

                                                type="password"

                                                required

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

                                        <span className="text-sm font-medium">Token or API key</span>

                                        <input

                                            type="password"

                                            required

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

                            className={`rounded-lg bg-brand-blue px-5 py-2.5 text-sm font-medium text-white hover:bg-brand-blue-dark disabled:opacity-50 ${PRIMARY_BUTTON}`}

                        >

                            {saving
                                ? 'Connecting...'
                                : 'Continue'}

                        </button>

                        <button

                            type="button"

                            disabled={saving}

                            className={`rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium disabled:opacity-50 ${PLAIN_BUTTON}`}

                            onClick={closeForm}

                        >

                            Cancel

                        </button>

                    </div>

                    </form>

                </GlassCard>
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

                            className="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-5"

                        >

                            <div className="flex items-center justify-between">

                                <h2 className="font-semibold">
                                    {provider.name}
                                </h2>

                                {activeCount > 0 && (

                                    <span className="rounded-full bg-brand-green-light px-3 py-1 text-xs font-medium text-brand-green-dark">

                                        {activeCount} connected

                                    </span>
                                )}
                            </div>

                            <p className="text-sm text-gray-600">
                                {descriptions[provider.id]}
                            </p>

                            {!provider.available && (

                                <p className="rounded-lg bg-brand-amber/20 px-3 py-2 text-sm text-slate-900">
                                    Provider configuration required.
                                </p>
                            )}

                            <button

                                type="button"

                                aria-label={`${
                                    activeCount > 0
                                        ? 'Add connection'
                                        : 'Connect'
                                }: ${provider.name}`}

                                className={`mt-auto w-full rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium disabled:opacity-50 ${PLAIN_BUTTON}`}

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

            <section className="space-y-4">

                <h2 className="text-lg font-semibold">
                    My connections
                </h2>

                {catalog && !connections.length && (

                    <p className="text-sm text-gray-600">
                        No integrations connected yet.
                    </p>
                )}

                {connections.map(connection => (

                    <article

                        key={connection.id}

                        className="flex flex-wrap items-center gap-4 rounded-xl border border-slate-200 bg-white p-4"

                    >

                        <div className="min-w-0 flex-1">

                            <h3 className="font-medium break-words">
                                {connection.name}
                            </h3>

                            <p className="text-sm text-gray-600">

                                {catalog?.providers.find(
                                    item => item.id === connection.provider
                                )?.name ?? connection.provider}

                            </p>

                        </div>

                        <span
                            className={`rounded-full px-3 py-1 text-xs font-medium ${
                                statuses[connection.status].className
                            }`}
                        >
                            {statuses[connection.status].label}
                        </span>

                        {connection.status !== 'disconnected'
                            && canManage && (

                                <button

                                    disabled={saving}

                                    onClick={() =>
                                        disconnect(connection)
                                    }

                                    type="button"

                                    aria-label={`Disconnect ${connection.name}`}

                                    className="text-sm font-medium text-brand-red-dark disabled:opacity-50"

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