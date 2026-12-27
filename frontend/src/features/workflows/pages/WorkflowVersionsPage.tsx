import { useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";

import { workflowApi } from "../../../api/workflowApi";

import type {
    WorkflowVersion,
} from "../types/workflow";

export default function WorkflowVersionsPage() {
    const { id } = useParams<{ id: string }>();

    const [versions, setVersions] =
        useState<WorkflowVersion[]>([]);

    const [loading, setLoading] = useState(true);

    useEffect(() => {
        if (!id) return;

        workflowApi.versions(id)
            .then((result) => setVersions(result.data))
            .finally(() => setLoading(false));
    }, [id]);

    return (
        <main className="mx-auto max-w-4xl px-6 py-8">
            <div className="mb-6">
                <Link
                    to={`/workflows/${id}/edit`}
                    className="text-sm text-blue-600"
                >
                    ← Back to workflow
                </Link>

                <h1 className="mt-3 text-2xl font-bold">
                    Workflow Version History
                </h1>
            </div>

            {loading ? (
                <p>Loading versions...</p>
            ) : versions.length === 0 ? (
                <p className="rounded-lg border p-6 text-gray-500">
                    No published versions yet.
                </p>
            ) : (
                <div className="space-y-4">
                    {versions.map((version) => (
                        <div
                            key={version.id}
                            className="rounded-xl border bg-white p-5"
                        >
                            <div className="flex items-center justify-between">
                                <h2 className="font-semibold">
                                    Version {version.version}
                                </h2>

                                <span className="rounded-full bg-green-50 px-3 py-1 text-xs text-green-700">
                  Published
                </span>
                            </div>

                            <p className="mt-2 text-xs text-gray-500">
                                Published:{" "}
                                {new Date(
                                    version.published_at
                                ).toLocaleString()}
                            </p>

                            <p className="mt-3 break-all text-xs text-gray-400">
                                SHA-256: {version.checksum}
                            </p>
                        </div>
                    ))}
                </div>
            )}
        </main>
    );
}
