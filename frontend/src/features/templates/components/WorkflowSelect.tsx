import { useEffect, useState } from 'react';

import { Link } from 'react-router-dom';

import { workflowApi } from '../../../api/workflowApi';

import Pagination from '../../../components/Pagination';

import { errorMessage } from '../../../utils/errorMessage';

import type { Workflow } from '../../workflows/types/workflow';

interface Props {
    value: string;
    onChange: (workflowId: string) => void;
}

/** Chooses the workflow that a template is made from. */
export default function WorkflowSelect({ value, onChange }: Props) {
    const [page, setPage] = useState(1);

    // Kept with its page, so an older answer isn't shown for another one.
    const [result, setResult] = useState<{
        page: number;
        workflows: Workflow[];
        error: string | null;
    } | null>(null);

    const [lastPage, setLastPage] = useState(1);

    useEffect(() => {
        let active = true;

        workflowApi
            .list(page, 100)
            .then(({ data, meta }) => {
                if (!active) return;

                setResult({ page, workflows: data, error: null });
                setLastPage(meta.last_page);
            })
            .catch((failure) => {
                if (!active) return;

                setResult({
                    page,
                    workflows: [],
                    error: errorMessage(
                        failure,
                        'Unable to load your workflows.',
                    ),
                });
            });

        return () => {
            active = false;
        };
    }, [page]);

    const current = result?.page === page ? result : null;
    const workflows = current?.workflows ?? [];

    return (
        <div className="space-y-2">
            <label className="block text-sm">
                Source workflow

                <select
                    value={value}
                    disabled={!current}
                    onChange={(event) => onChange(event.target.value)}
                    className="mt-1 w-full rounded border border-slate-200 p-2"
                >
                    <option value="">
                        {current ? 'Select a workflow' : 'Loading...'}
                    </option>

                    {workflows.map((workflow) => (
                        <option key={workflow.id} value={workflow.id}>
                            {workflow.name}
                            {workflow.status === 'draft' && ' (draft)'}
                        </option>
                    ))}
                </select>

                <span className="mt-1 block text-xs text-gray-500">
                    The template is a copy of the workflow as it is saved now,
                    including changes that are not published yet.
                </span>
            </label>

            <Pagination
                page={page}
                lastPage={lastPage}
                onChange={(next) => {
                    // The chosen one is not in the next list.
                    onChange('');
                    setPage(next);
                }}
            />

            {current?.error && (
                <p role="alert" className="text-sm text-brand-red-dark">
                    {current.error}
                </p>
            )}

            {current && !current.error && !workflows.length && (
                <p className="rounded-lg bg-brand-amber/20 p-3 text-sm text-slate-900">
                    You have no workflows yet.{' '}
                    <Link to="/workflows/create" className="underline">
                        Create one
                    </Link>{' '}
                    first.
                </p>
            )}
        </div>
    );
}
