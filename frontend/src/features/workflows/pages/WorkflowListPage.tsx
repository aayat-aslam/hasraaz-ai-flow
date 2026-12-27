import { useEffect } from "react";
import { Link } from "react-router-dom";
import { Plus, Workflow as WorkflowIcon } from "lucide-react";

import { useWorkflowStore } from "../store/workflowStore";
import WorkflowCard from "../components/WorkflowCard";

export default function WorkflowListPage() {
    const {
        workflows,
        loading,
        error,
        fetchWorkflows,
    } = useWorkflowStore();

    useEffect(() => {
        void fetchWorkflows();
    }, [fetchWorkflows]);

    return (
        <main className="mx-auto max-w-7xl px-6 py-8">
            <div className="mb-8 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">
                        Workflows
                    </h1>

                    <p className="mt-1 text-gray-500">
                        Create and manage your AI automation workflows.
                    </p>
                </div>

                <Link
                    to="/workflows/create"
                    className="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-blue-700"
                >
                    <Plus size={18} />
                    Create Workflow
                </Link>
            </div>

            {error && (
                <div className="mb-5 rounded-lg bg-red-50 p-4 text-red-700">
                    {error}
                </div>
            )}

            {loading ? (
                <p className="py-12 text-center text-gray-500">
                    Loading workflows...
                </p>
            ) : workflows.length === 0 ? (
                <div className="rounded-xl border border-dashed p-12 text-center">
                    <WorkflowIcon className="mx-auto mb-4 h-10 w-10 text-gray-400" />

                    <h2 className="text-lg font-semibold">
                        No workflows yet
                    </h2>

                    <p className="mt-2 text-sm text-gray-500">
                        Create your first AI automation workflow.
                    </p>

                    <Link
                        to="/workflows/create"
                        className="mt-5 inline-block rounded-lg bg-blue-600 px-5 py-2.5 text-white"
                    >
                        Create your first workflow
                    </Link>
                </div>
            ) : (
                <div className="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
                    {workflows.map((workflow) => (
                        <WorkflowCard
                            key={workflow.id}
                            workflow={workflow}
                        />
                    ))}
                </div>
            )}
        </main>
    );
}
