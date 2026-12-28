import {
    useEffect,
    useState,
} from 'react';

import {
    Link,
} from 'react-router-dom';

import { PLAIN_BUTTON } from '../../../utils/depth';

import {
    integrationApi,
} from '../../../api/integrationApi';

import type {
    IntegrationCatalog,
    IntegrationConnection,
} from '../types/integration';

interface Props {
    // The workflow's organization, which owns the connections it can use.
    organizationId: string;
    readOnly: boolean;
    data: Record<string, unknown>;
    update: (key: string, value: string) => void;
}

const inputClass =
    'w-full rounded-lg border border-slate-200 p-3 text-sm';

// What an action reads from its input. Without it, the run fails.
const TEXT_HINT =
    'Sends the "text" field of its input. If your message has another name, set the input mapping below, for example {"text":"message"}.';

const inputHints: Record<string, string> = {
    'gmail.send_email': TEXT_HINT,
    'slack.send_message': TEXT_HINT,
    'teams.send_message': TEXT_HINT,
    'discord.send_message': TEXT_HINT,
    'google_sheets.append_rows':
        'Adds the "rows" field of its input, which is a list of rows, for example [["Ann", 5], ["Ben", 7]].',
};

export default function ConnectorNodeSettings({
                                                  organizationId,
                                                  readOnly,
                                                  data,
                                                  update,
                                              }: Props) {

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

    // A saved choice stays visible while it can't be offered.
    const placeholder = error ? 'Could not be loaded' : 'Loading...';

    return (

        <fieldset
            disabled={readOnly}
            className="min-w-0 space-y-4"
        >

            {error && (

                <p role="alert" className="text-sm text-brand-red-dark">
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

                    aria-describedby={
                        inputHints[actionId]
                            ? 'connector-input-hint'
                            : undefined
                    }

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

                    {actionId && !action && (

                        <option value={actionId}>
                            {catalog
                                ? `${actionId} (unavailable)`
                                : placeholder}
                        </option>
                    )}

                    {catalog?.providers.map(provider => (

                        <optgroup
                            key={provider.id}
                            label={provider.name}
                        >

                            {catalog.actions
                                .filter(item =>
                                    item.provider === provider.id
                                )
                                .map(item => (

                                    <option
                                        key={item.id}
                                        value={item.id}
                                    >
                                        {item.label}
                                    </option>
                                ))}

                        </optgroup>
                    ))}

                </select>

            </label>

            {inputHints[actionId] && (

                <p
                    id="connector-input-hint"
                    className="text-xs break-words text-gray-600"
                >
                    {inputHints[actionId]}
                </p>
            )}

            <label className="block space-y-2">

                <span className="text-sm font-medium">
                    Connection
                </span>

                <select

                    className={inputClass}

                    value={connectionId}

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

                    {connectionId && !validConnection && (

                        <option value={connectionId}>
                            {catalog
                                ? `${
                                    connections.find(
                                        item => item.id === connectionId
                                    )?.name ?? 'Connection'
                                } (unavailable)`
                                : placeholder}
                        </option>
                    )}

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

                    className="text-sm font-medium text-brand-blue hover:text-brand-blue-dark"

                >

                    Manage connections

                </Link>
            )}

            {/* Nothing is known until the connections are loaded. */}
            {catalog && connectionId && !validConnection && (

                <p className="rounded-lg bg-brand-amber/20 p-3 text-xs text-slate-900">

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

                    type="button"

                    className={`rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-medium disabled:opacity-50 ${PLAIN_BUTTON}`}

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

            <p className="text-xs text-gray-600">

                Use input mapping to provide dynamic data.
                Destination parameters are configured in
                this published workflow.

            </p>

        </fieldset>
    );
}
