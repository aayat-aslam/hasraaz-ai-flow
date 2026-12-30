import {
    useRef,
    useState,
} from 'react';

import {
    exportWorkflow,
    importWorkflow,
} from '../../../api/templateApi';

import {
    downloadWorkflowPackage,
    readWorkflowFile,
} from '../utils/workflowFile';

import {
    PLAIN_BUTTON,
    PRIMARY_BUTTON,
} from '../../../utils/depth';

import { errorMessage } from '../../../utils/errorMessage';

import { uuid } from '../../../utils/network';

import type {
    WorkflowPackage,
} from '../types';

interface Props {
    className?: string;
    organizationId: string;
    workflowId?: string;
    workflowName?: string;
    canImport: boolean;
    canExport: boolean;

    onImported: (
        workflowId: string,
    ) => void;
}

export default function WorkflowPortabilityPanel({
                                                     className = '',
                                                     organizationId,
                                                     workflowId,
                                                     workflowName,
                                                     canImport,
                                                     canExport,
                                                     onImported,
                                                 }: Props) {
    const inputRef = useRef<HTMLInputElement>(null);

    const importKey = useRef<string | null>(null);

    const busyRef = useRef(false);

    const [workflowPackage, setWorkflowPackage] =
        useState<WorkflowPackage | null>(null);

    const [name, setName] =
        useState('Imported Workflow');

    const [busy, setBusy] = useState(false);

    const [error, setError] =
        useState<string | null>(null);

    async function chooseFile(file?: File) {
        if (!file || busyRef.current) {
            return;
        }

        setError(null);

        try {
            const pkg = await readWorkflowFile(file);

            importKey.current = uuid();

            setWorkflowPackage(pkg);
        } catch {
            setWorkflowPackage(null);

            setError('Invalid or unsupported workflow file.');
        }
    }

    async function doImport() {
        if (
            !workflowPackage ||
            !name.trim() ||
            busyRef.current ||
            !canImport
        ) {
            return;
        }

        busyRef.current = true;
        setBusy(true);
        setError(null);

        importKey.current ??= uuid();

        try {
            const result = await importWorkflow(
                organizationId,

                name,

                workflowPackage,

                importKey.current,
            );

            setWorkflowPackage(null);

            onImported(result.workflow_id);
        } catch (failure) {
            // For example that the name is already in use.
            setError(
                errorMessage(
                    failure,
                    'Import failed. Check the file and retry.',
                ),
            );
        } finally {
            busyRef.current = false;
            setBusy(false);
        }
    }

    async function doExport() {
        if (
            !workflowId ||
            !canExport ||
            busyRef.current
        ) {
            return;
        }

        busyRef.current = true;
        setBusy(true);
        setError(null);

        try {
            const pkg = await exportWorkflow(
                organizationId,
                workflowId,
            );

            downloadWorkflowPackage(
                pkg,
                workflowName ?? 'workflow',
            );
        } catch (failure) {
            setError(
                errorMessage(failure, 'Unable to export workflow.'),
            );
        } finally {
            busyRef.current = false;
            setBusy(false);
        }
    }

    if (!canImport && !(workflowId && canExport)) {
        return null;
    }

    return (
        <section
            className={`rounded-xl border border-slate-200 bg-white p-5 ${className}`}
        >
            <h2 className="font-semibold">
                Workflow import & export
            </h2>

            <p className="mt-2 text-sm text-slate-500">
                Import files as drafts. External credentials
                and active trigger settings are not portable.
            </p>

            <div className="mt-4 flex flex-wrap gap-3">
                {canImport && (
                    <button
                        disabled={busy}
                        onClick={() => inputRef.current?.click()}
                        className={`rounded-lg bg-brand-blue px-4 py-2 text-sm font-medium text-white hover:bg-brand-blue-dark disabled:opacity-50 ${PRIMARY_BUTTON}`}
                    >
                        Import JSON
                    </button>
                )}

                {workflowId && canExport && (
                    <button
                        disabled={busy}
                        onClick={doExport}
                        className={`rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium disabled:opacity-50 ${PLAIN_BUTTON}`}
                    >
                        Export JSON
                    </button>
                )}
            </div>

            <input
                ref={inputRef}
                type="file"
                accept=".json,application/json"
                hidden
                onChange={(event) => {
                    const file = event.target.files?.[0];

                    void chooseFile(file);

                    event.target.value = '';
                }}
            />

            {workflowPackage && (
                <div className="mt-5 space-y-3 rounded-lg border border-slate-200 bg-slate-50 p-4">
                    <p className="text-sm">
                        Nodes: {workflowPackage.definition.nodes.length}
                    </p>

                    <p className="text-sm">
                        Edges: {workflowPackage.definition.edges.length}
                    </p>

                    <label className="block text-sm font-medium">
                        Name of the new workflow
                        <input
                            value={name}
                            maxLength={150}
                            disabled={busy}
                            onChange={(event) => {
                                setName(event.target.value);

                                importKey.current =
                                    uuid();
                            }}
                            className="mt-1 w-full rounded-lg border border-slate-200 p-2"
                        />
                    </label>

                    <button
                        disabled={busy || !name.trim()}
                        onClick={doImport}
                        className={`rounded-lg bg-brand-blue px-4 py-2 text-sm font-medium text-white hover:bg-brand-blue-dark disabled:opacity-50 ${PRIMARY_BUTTON}`}
                    >
                        {busy ? 'Importing...' : 'Create draft'}
                    </button>
                </div>
            )}

            {error && (
                <p
                    role="alert"
                    className="mt-3 text-sm text-brand-red-dark"
                >
                    {error}
                </p>
            )}
        </section>
    );
}