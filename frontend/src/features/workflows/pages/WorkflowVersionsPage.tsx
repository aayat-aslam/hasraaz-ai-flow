import { useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";

import { workflowApi } from "../../../api/workflowApi";
import GlassCard from "../../../components/GlassCard";
import Loader from "../../../components/Loader";
import Pagination from "../../../components/Pagination";
import { errorMessage } from "../../../utils/errorMessage";

import type {
    WorkflowVersion,
} from "../types/workflow";

interface Result {
    key: string;
    versions: WorkflowVersion[];
    lastPage: number;
    error?: string;
}

export default function WorkflowVersionsPage() {
    const { id } = useParams<{ id: string }>();

    const [page, setPage] = useState(1);
    const [result, setResult] = useState<Result | null>(null);

    // A result for another workflow or page means this one is still loading.
    const requestKey = `${id}:${page}`;
    const loading = result?.key !== requestKey;
    const versions = result?.versions ?? [];
    const error = result?.error;

    useEffect(() => {
        if (!id) return;

        let current = true;

        workflowApi.versions(id, page)
            .then((response) => {
                if (!current) return;

                setResult({
                    key: requestKey,
                    versions: response.data,
                    lastPage: response.meta.last_page,
                });
            })
            .catch((error) => {
                if (!current) return;

                setResult({
                    key: requestKey,
                    versions: [],
                    lastPage: 1,
                    error: errorMessage(
                        error,
                        "Unable to load version history."
                    ),
                });
            });

        // Ignore the response if the user has moved on.
        return () => {
            current = false;
        };
    }, [id, page, requestKey]);

    return (
        <main className="mx-auto max-w-4xl px-6 py-8">
            <div className="mb-6">
                <Link
                    to={`/workflows/${id}/edit`}
                    className="text-sm text-brand-blue"
                >
                    ← Back to workflow
                </Link>

                <h1 className="mt-3 text-2xl font-bold">
                    Workflow Version History
                </h1>
            </div>

            {loading ? (
                <Loader label="Loading versions..." />
            ) : error ? (
                <div
                    role="alert"
                    className="rounded-lg bg-brand-red-light p-4 text-brand-red-dark"
                >
                    {error}
                </div>
            ) : versions.length === 0 ? (
                <p className="rounded-lg border border-slate-200 bg-white p-6 text-gray-500">
                    No published versions yet.
                </p>
            ) : (
                <div className="space-y-6">
                    {versions.map((version, index) => (
                        <GlassCard
                            key={version.id}
                            // Green for the newest version, the one that
                            // runs. Older ones are grey.
                            colour={
                                page === 1 && index === 0
                                    ? "var(--color-brand-green)"
                                    : "#94a3b8"
                            }
                            className="p-5"
                        >
                            <div className="flex items-center justify-between">
                                <h2 className="font-semibold">
                                    Version {version.version}
                                </h2>

                                <span className="rounded-full bg-brand-green-light px-3 py-1 text-xs text-brand-green-dark">
                  Published
                </span>
                            </div>

                            <p className="mt-2 text-xs text-gray-700">
                                Published:{" "}
                                {new Date(
                                    version.published_at
                                ).toLocaleString()}
                            </p>

                            <p className="mt-3 break-all text-xs text-gray-700">
                                SHA-256: {version.checksum}
                            </p>
                        </GlassCard>
                    ))}
                </div>
            )}

            {!loading && !error && (
                <Pagination
                    page={page}
                    lastPage={result.lastPage}
                    onChange={setPage}
                />
            )}
        </main>
    );
}
