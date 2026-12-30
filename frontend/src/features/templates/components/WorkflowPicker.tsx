import { useEffect, useState } from 'react';

import { workflowApi } from '../../../api/workflowApi';
import Pagination from '../../../components/Pagination';

import type { Workflow } from '../../workflows/types/workflow';

interface Props {
    organizationId: string;
    value: string;
    onChange: (workflow: Workflow | null) => void;
}

/** Chooses the workflow that a template is made from. */
export default function WorkflowPicker({
    organizationId,
    value,
    onChange,
}: Props) {
    const [page, setPage] = useState(1);

    const [result, setResult] = useState<{
        page: number;
        workflows: Workflow[];
        lastPage: number;
    } | null>(null);

    const [error, setError] = useState(false);

    useEffect(() => {
        let active = true;

        workflowApi
            .list(page, organizationId)
            .then(({ data, meta }) => {
                if (!active) return;

                setError(false);
                setResult({
                    page,
                    workflows: data,
                    lastPage: meta.last_page,
                });
            })
            .catch(() => {
                if (active) setError(true);
            });

        return () => {
            active = false;
        };
    }, [organizationId, page]);

    const loading = !error && result?.page !== page;
    const workflows = result?.workflows ?? [];

    return (
        <div>
            <label className="block text-sm">
                Source workflow

                <select
                    value={value}
                    disabled={loading}
                    onChange={(event) =>
                        onChange(
                            workflows.find(
                                ({ id }) => id === event.target.value,
                            ) ?? null,
                        )
                    }
                    className="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2"
                >
                    <option value="">
                        {loading ? 'Loading...' : 'Select a workflow'}
                    </option>

                    {workflows.map(({ id, name }) => (
                        <option key={id} value={id}>
                            {name}
                        </option>
                    ))}
                </select>
            </label>

            {error && (
                <p role="alert" className="mt-2 text-sm text-brand-red-dark">
                    Unable to load your workflows.
                </p>
            )}

            <Pagination
                page={page}
                lastPage={result?.lastPage ?? 1}
                onChange={(next) => {
                    // The chosen one may not be on the next page.
                    onChange(null);
                    setPage(next);
                }}
            />
        </div>
    );
}
