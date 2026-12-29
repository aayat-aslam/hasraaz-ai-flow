import InputFieldsEditor from './InputFieldsEditor';

interface Props {
    type: string;
    data: Record<string, unknown>;
    update: (key: string, value: string) => void;
}

const inputClass =
    'w-full rounded-lg border border-slate-300 ' +
    'bg-white px-3 py-2 text-sm';

export default function AutomationNodeSettings({
                                                   type,
                                                   data,
                                                   update,
                                               }: Props) {

    const value = (key: string, fallback = '') =>
        String(data[key] ?? fallback);

    function input(
        key: string,
        label: string,
        fallback = ''
    ) {
        return (
            <label className="block space-y-1">
                <span className="text-sm font-medium">
                    {label}
                </span>

                <input
                    className={inputClass}
                    value={value(key, fallback)}
                    onChange={event =>
                        update(key, event.target.value)
                    }
                />
            </label>
        );
    }

    function textarea(
        key: string,
        label: string,
        placeholder = ''
    ) {
        return (
            <label className="block space-y-1">

                <span className="text-sm font-medium">
                    {label}
                </span>

                <textarea
                    className={`${inputClass} font-mono`}
                    rows={5}
                    value={value(key)}
                    placeholder={placeholder}
                    onChange={event =>
                        update(key, event.target.value)
                    }
                />
            </label>
        );
    }

    function select(
        key: string,
        label: string,
        options: string[],
        fallback: string
    ) {
        return (
            <label className="block space-y-1">

                <span className="text-sm font-medium">
                    {label}
                </span>

                <select
                    className={inputClass}
                    value={value(key, fallback)}
                    onChange={event =>
                        update(key, event.target.value)
                    }
                >
                    {options.map(option => (
                        <option
                            key={option}
                            value={option}
                        >
                            {option}
                        </option>
                    ))}
                </select>
            </label>
        );
    }

    const predicateSettings = (
        <>
            {select(
                'rules_mode',
                'Condition mode',
                ['all', 'any'],
                'all'
            )}

            {textarea(
                'rules_json',
                'Rules (JSON)',
                '[{"field":"active","operator":"equals","value":true}]'
            )}

            <p className="text-xs text-slate-500">
                All requires every rule to match.
                Any requires at least one rule to match.
            </p>
        </>
    );

    return (
        <div className="space-y-4">

            {type === 'trigger' && (

                <>
                    {select(
                        'mode',
                        'Trigger type',
                        ['manual', 'webhook', 'schedule'],
                        'manual'
                    )}

                    {value('mode', 'manual') === 'manual' && (
                        <InputFieldsEditor
                            value={data.input_fields}
                            onChange={fields => update('input_fields', fields)}
                        />
                    )}

                    {value('mode') === 'schedule' && (

                        <>
                            {input('cron', 'Cron expression')}

                            <p className="text-xs text-slate-500">
                                Five fields in UTC. For example,
                                */5 * * * * runs every five minutes.
                            </p>
                        </>
                    )}

                    <p className="text-xs text-slate-500">
                        Publish the workflow before enabling
                        automatic triggers.
                    </p>
                </>
            )}

            {type === 'http' && (

                <>
                    {select(
                        'method',
                        'HTTP method',
                        ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
                        'GET'
                    )}

                    {input(
                        'url',
                        'HTTPS destination'
                    )}

                    <p className="text-xs text-slate-500">
                        Only approved HTTPS hosts are permitted.
                        Non-GET requests send the mapped input as JSON.
                        Do not enter credentials in the URL.
                    </p>
                </>
            )}

            {type === 'condition' && (

                <>
                    {predicateSettings}

                    {!value('rules_json') && (

                        <>
                            {input(
                                'field',
                                'Field path',
                                '$'
                            )}

                            {select(
                                'operator',
                                'Operator',
                                [
                                    'equals',
                                    'not_equals',
                                    'contains',
                                    'exists',
                                    'not_exists',
                                    'gt',
                                    'gte',
                                    'lt',
                                    'lte',
                                ],
                                'equals'
                            )}

                            {input(
                                'value',
                                'String value'
                            )}

                            {input(
                                'value_json',
                                'Typed JSON value (optional)'
                            )}
                        </>
                    )}
                </>
            )}

            {type === 'switch' && (

                <>
                    {input(
                        'switch_field',
                        'Switch field',
                        'category'
                    )}

                    {textarea(
                        'cases_json',
                        'Switch cases (JSON)',
                        '[{"id":"sales","value":"sales"}]'
                    )}

                    <p className="text-xs text-slate-500">
                        Connect every case and the default branch.
                    </p>
                </>
            )}

            {type === 'loop' && (

                <>
                    {input(
                        'collection_field',
                        'Collection field',
                        '$'
                    )}

                    {input(
                        'item_field',
                        'Item field',
                        '$'
                    )}

                    {input(
                        'max_items',
                        'Maximum items',
                        '100'
                    )}
                </>
            )}

            {type === 'filter' && (

                <>
                    {input(
                        'collection_field',
                        'Collection field',
                        '$'
                    )}

                    {input(
                        'max_items',
                        'Maximum items',
                        '100'
                    )}

                    {predicateSettings}
                </>
            )}

            {type === 'merge' && (

                <p className="text-sm text-slate-500">
                    Combines successful incoming outputs,
                    keyed by their predecessor node IDs.
                </p>
            )}

            {type === 'delay' && (

                <>
                    {input(
                        'seconds',
                        'Delay in seconds',
                        '30'
                    )}

                    <p className="text-xs text-slate-500">
                        Supported range: 1–3600 seconds.
                    </p>
                </>
            )}

            <div className="space-y-3 border-t border-slate-200 pt-4">

                <h3 className="text-sm font-semibold">
                    Data mapping
                </h3>

                {textarea(
                    'input_mapping',
                    'Input mapping (JSON)',
                    '{"email":"customer.email"}'
                )}

                {textarea(
                    'output_mapping',
                    'Output mapping (JSON)',
                    '{"result":"body"}'
                )}

                <p className="text-xs text-slate-500">
                    Leave blank to preserve the original data.
                    Use $ to select the entire payload.
                </p>
            </div>
        </div>
    );
}