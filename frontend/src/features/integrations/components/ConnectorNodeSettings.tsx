import {
    useEffect,
    useState,
} from 'react';

import {
    Link,
} from 'react-router-dom';

import {
    useAuthStore,
} from '../../auth/authStore';

import {
    integrationApi,
} from '../../../api/integrationApi';

import type {
    IntegrationCatalog,
    IntegrationConnection,
} from '../types/integration';

interface Props {
    data: Record<string, unknown>;
    update: (key: string, value: string) => void;
}

const inputClass =
    'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm';

function Settings({
                      data,
                      update,
                      organizationId,
                  }: Props & {
    organizationId: string;
}) {

    const [catalog, setCatalog] =
        useState<IntegrationCatalog | null>(null);

    const [connections, setConnections] =
        useState<IntegrationConnection[]>([]);

    const [error, setError] =
        useState('');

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

                setError(
                    'Unable to load connector configuration.'
                );
            }
        });

        return () => {

            active = false;
        };

    }, [organizationId]);

    const actionId = String(
        data.connector_action ?? ''
    );

    const action = catalog?.actions.find(
        item => item.id === actionId
    );

    const eligibleConnections = connections.filter(

        connection =>
            connection.provider === action?.provider
            && connection.status === 'active'
    );

    const connectionId = String(
        data.connection_id ?? ''
    );

    const validConnection =
        eligibleConnections.some(
            connection => connection.id === connectionId
        );

    return (

        <div className="space-y-4">

            {error && (

                <p className="text-sm text-red-600">
                    {error}
                </p>
            )}

            <label className="block space-y-2">

                <span className="text-sm font-medium">
                    Connector action
                </span>

                <select

                    className={inputClass}

                    value={actionId}

                    onChange={event =>
                        update(
                            'connector_action',
                            event.target.value
                        )
                    }
                >

                    <option value="">
                        Select an action
                    </option>

                    {catalog?.actions.map(item => (

                        <option
                            key={item.id}
                            value={item.id}
                        >

                            {item.provider} — {item.label}

                        </option>
                    ))}

                </select>

            </label>

            <label className="block space-y-2">

                <span className="text-sm font-medium">
                    Connection
                </span>

                <select

                    className={inputClass}

                    value={
                        validConnection
                            ? connectionId
                            : ''
                    }

                    onChange={event =>
                        update(
                            'connection_id',
                            event.target.value
                        )
                    }
                >

                    <option value="">
                        Select a connection
                    </option>

                    {eligibleConnections.map(connection => (

                        <option
                            key={connection.id}
                            value={connection.id}
                        >

                            {connection.name}

                        </option>
                    ))}

                </select>

            </label>

            {action && (

                <Link

                    to="/integrations"

                    className="text-sm text-blue-600"

                >

                    Manage connections

                </Link>
            )}

            {connectionId && !validConnection && (

                <p className="text-xs text-amber-700">

                    The selected connection is unavailable
                    or does not match this action.

                </p>
            )}

            <label className="block space-y-2">

                <span className="text-sm font-medium">
                    Action parameters (JSON)
                </span>

                <textarea

                    className={`${inputClass} font-mono`}

                    rows={8}

                    value={String(
                        data.parameters_json ?? '{}'
                    )}

                    onChange={event =>
                        update(
                            'parameters_json',
                            event.target.value
                        )
                    }
                />

            </label>

            {action && (

                <button

                    className="rounded-lg border px-3 py-2 text-xs"

                    onClick={() =>

                        update(

                            'parameters_json',

                            JSON.stringify(
                                action.example,
                                null,
                                2
                            )
                        )
                    }

                >

                    Insert example parameters

                </button>
            )}

            <p className="text-xs text-slate-500">

                Use input mapping to provide dynamic data.
                Destination parameters are configured in
                this published workflow.

            </p>

        </div>
    );
}

export default function ConnectorNodeSettings(
    props: Props
) {

    const organizationId = useAuthStore(

        state =>
            state.user?.current_organization_id
            ?? state.user?.organizations[0]?.id
    );

    if (!organizationId) {

        return null;
    }

    return (

        <Settings
            key={organizationId}
            organizationId={organizationId}
            {...props}
        />
    );
}