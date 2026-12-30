import {
    useEffect,
    useState,
} from 'react';

import {
    getSubworkflows,
} from '../../../../api/templateApi';

import { PLAIN_BUTTON } from '../../../../utils/depth';

import type {
    SubworkflowVersion,
} from '../../../templates/types';

interface Props {
    organizationId: string;
    currentWorkflowId: string;
    readOnly: boolean;
    value?: string;

    onChange: (
        versionId: string,
    ) => void;
}

export default function SubworkflowConfiguration({
    organizationId,
    currentWorkflowId,
    readOnly,
    value,
    onChange,
}: Props) {
    const [versions, setVersions] =
        useState<SubworkflowVersion[]>([]);

    const [page, setPage] = useState(1);

    const [lastPage, setLastPage] = useState(1);

    const [loading, setLoading] = useState(true);

    const [error, setError] =
        useState<string | null>(null);

    useEffect(() => {
        let active = true;

        getSubworkflows(
            organizationId,

            currentWorkflowId,

            page,
        )
            .then((response) => {
                if (active) {
                    setVersions(response.data);

                    setLastPage(response.last_page);

                    setLoading(false);

                    setError(null);
                }
            })
            .catch(() => {
                if (active) {
                    setVersions([]);

                    setError(
                        'Unable to load reusable workflows.',
                    );

                    setLoading(false);
                }
            });

        return () => {
            active = false;
        };
    }, [
        organizationId,
        currentWorkflowId,
        page,
    ]);

    const selectedOnPage = versions.some(
        (version) => version.version_id === value,
    );

    function show(next: number) {
        setLoading(true);
        setPage(next);
    }

    const pageButton = `rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium disabled:opacity-50 ${PLAIN_BUTTON}`;

    return (
        <fieldset
            disabled={readOnly}
            className="min-w-0 space-y-3"
        >
            <label className="block space-y-2">
                <span className="text-sm font-medium">
                    Published workflow version
                </span>

                <select
                    value={value ?? ''}
                    disabled={loading}
                    onChange={(event) =>
                        onChange(event.target.value)
                    }
                    className="w-full rounded-lg border border-slate-200 p-3 text-sm"
                >
                    <option value="">
                        {loading ? 'Loading...' : 'Select a workflow'}
                    </option>

                    {value && !selectedOnPage && (
                        <option value={value}>
                            {loading
                                ? 'Loading...'
                                : 'Previously selected version'}
                        </option>
                    )}

                    {versions.map((version) => (
                        <option
                            key={version.version_id}
                            value={version.version_id}
                        >
                            {version.name} — v{version.version}
                        </option>
                    ))}
                </select>
            </label>

            {lastPage > 1 && (
                <div className="flex items-center justify-between gap-2 text-sm">
                    <button
                        type="button"
                        disabled={loading || page <= 1}
                        onClick={() => show(page - 1)}
                        className={pageButton}
                    >
                        Previous
                    </button>

                    <span>{page}/{lastPage}</span>

                    <button
                        type="button"
                        disabled={loading || page >= lastPage}
                        onClick={() => show(page + 1)}
                        className={pageButton}
                    >
                        Next
                    </button>
                </div>
            )}

            {error && (
                <p role="alert" className="text-sm text-brand-red-dark">
                    {error}
                </p>
            )}

            {!loading && !error && !versions.length && (
                <p className="rounded-lg bg-brand-amber/20 p-3 text-xs text-slate-900">
                    There is no other published workflow with one output yet.
                </p>
            )}

            <p className="text-xs text-gray-600">
                Only workflows with a manual trigger and one output can be
                reused. This node keeps running the version you select, also
                after a newer one is published.
            </p>
        </fieldset>
    );
}
