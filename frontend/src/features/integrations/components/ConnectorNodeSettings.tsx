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

import { byCategory } from '../utils/services';
import LogoSelect from './LogoSelect';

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

const TITLE_HINT =
    'Uses the "title" field of its input, and "text" for the description if it is there. If your data has other names, set the input mapping below, for example {"title":"subject","text":"message"}.';

const inputHints: Record<string, string> = {
    'gmail.send_email': TEXT_HINT,
    'slack.send_message': TEXT_HINT,
    'teams.send_message': TEXT_HINT,
    'discord.send_message': TEXT_HINT,
    'telegram.send_message': TEXT_HINT,
    'whatsapp.send_message':
        `${TEXT_HINT} It only arrives if the person wrote to you in the last 24 hours. Otherwise, send a template.`,
    'whatsapp.send_template':
        'Fills the template with the "values" field of its input, in the order of its placeholders, for example ["Ann", 1042].',
    'facebook.create_post': `${TEXT_HINT} A "link" field is added to the post if it is there.`,
    'instagram.create_post':
        'Uses the "image_url" field of its input, the public address of a JPEG picture, and "text" for the caption if it is there.',
    'x.create_post': `${TEXT_HINT} X allows 280 characters, or more with X Premium.`,
    'linkedin.create_post': TEXT_HINT,
    'twilio.send_sms': TEXT_HINT,
    'google_drive.create_file':
        'Uses the "title" field of its input as the name and "text" as the content. The file is saved in My Drive.',
    'google_calendar.create_event':
        'Uses the "title", "start" and "end" fields of its input, and "text" for the description if it is there. Write times like 2027-01-31T14:30.',
    'notion.create_page': TITLE_HINT,
    'jira.create_issue': TITLE_HINT,
    'github.create_issue': TITLE_HINT,
    'trello.create_card': TITLE_HINT,
    'airtable.create_record':
        'Adds the "fields" field of its input, which names the column of each value, for example {"Name":"Ann","Amount":5}.',
    'hubspot.create_contact':
        'Uses the "email" field of its input, and "firstname", "lastname", "phone" and "company" if they are there.',
    'figma.create_comment': TEXT_HINT,
    'canva.create_design':
        'Uses the "title" field of its input as the name of the design.',
    'autocad.convert_to_pdf':
        'Uses the "drawing_url" field of its input, where Autodesk can download the DWG file, and "result_url", an upload address where it puts the PDF. This only starts the conversion.',
    'autocad.get_conversion':
        'Uses the "id" field of its input, which the action that started the conversion passes on.',
    'salesforce.create_lead':
        'Uses the "lastname" and "company" fields of its input, and "firstname", "email", "phone" and "text" if they are there.',
    'zendesk.create_ticket':
        'Uses the "title" and "text" fields of its input, and "email" and "name" of the customer if they are there.',
    'zoho_cliq.send_message': TEXT_HINT,
    'zoho_projects.create_task': TITLE_HINT,
    'powerbi.add_rows':
        'Adds the "rows" field of its input, which names the column of each value, for example [{"Name":"Ann","Amount":5}]. This only works with push datasets.',
    'quickbooks.create_customer':
        'Uses the "name" field of its input, and "email" and "phone" if they are there.',
    'quickbooks.create_invoice':
        'Uses the "customer_id" and "amount" fields of its input, and "text" for the description if it is there. The customer ID is the "id" that creating a customer passes on.',
    'tally.create_ledger':
        'Uses the "name" field of its input, and "email" if it is there. A ledger with the same name is changed.',
    'tally.create_voucher':
        'Uses the "date" (like 2027-01-31), "debit_ledger", "credit_ledger" and "amount" fields of its input, and "text" for the narration if it is there.',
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

    const providers = (catalog?.providers ?? []).filter(provider =>
        catalog!.actions.some(item => item.provider === provider.id)
    );

    const savedConnection = connections.find(
        connection => connection.id === connectionId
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

            <LogoSelect
                label="Connector action"
                groups={byCategory(providers).flatMap(category =>
                    category.services.map(({ id, name }, index) => ({
                        id,
                        name,
                        // Above its first service.
                        category: index === 0 ? category.name : undefined,
                        items: catalog!.actions.filter(
                            item => item.provider === id
                        ),
                    }))
                )}
                value={actionId}
                placeholder={
                    !actionId
                        ? 'Select an action'
                        : catalog
                            ? `${actionId} (unavailable)`
                            : placeholder
                }
                empty={placeholder}
                disabled={readOnly}
                describedBy={
                    inputHints[actionId] ? 'connector-input-hint' : undefined
                }
                onChange={id => update('connector_action', id)}
            />

            {inputHints[actionId] && (

                <p
                    id="connector-input-hint"
                    className="text-xs break-words text-gray-600"
                >
                    {inputHints[actionId]}
                </p>
            )}

            <LogoSelect
                label="Connection"
                groups={
                    eligibleConnections.length > 0
                        ? [{
                            id: 'connections',
                            items: eligibleConnections.map(item => ({
                                id: item.id,
                                label: item.name,
                                provider: item.provider,
                            })),
                        }]
                        : []
                }
                value={connectionId}
                placeholder={
                    !connectionId
                        ? 'Select a connection'
                        : catalog
                            ? `${savedConnection?.name ?? 'Connection'} (unavailable)`
                            : placeholder
                }
                placeholderLogo={savedConnection?.provider}
                empty={
                    !catalog
                        ? placeholder
                        : action
                            ? 'This app is not connected yet.'
                            : 'Select an action first.'
                }
                disabled={readOnly}
                onChange={id => update('connection_id', id)}
            />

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
