import { useEffect } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { Plus, Workflow as WorkflowIcon } from "lucide-react";

import { useWorkflowStore } from "../store/workflowStore";
import WorkflowCard from "../components/WorkflowCard";
import Pagination from "../../../components/Pagination";
import { PRIMARY_BUTTON } from "../../../utils/depth";

export default function WorkflowListPage() {
    const {
        workflows,
        lastPage,
        loading,
        error,
        fetchWorkflows,
    } = useWorkflowStore();

    // Kept in the URL, so the browser's back button returns to the same page.
    const [searchParams, setSearchParams] = useSearchParams();
    const page = Math.max(
        1,
        Math.floor(Number(searchParams.get("page"))) || 1
    );

    useEffect(() => {
        void fetchWorkflows(page);
    }, [fetchWorkflows, page]);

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
                    className={`inline-flex items-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-medium text-white hover:bg-brand-blue-dark ${PRIMARY_BUTTON}`}
                >
                    <Plus size={18} />
                    Create Workflow
                </Link>
            </div>

            {error && (
                <div className="mb-5 rounded-lg bg-brand-red-light p-4 text-brand-red-dark">
                    {error}
                </div>
            )}

            {loading ? (
                <p className="py-12 text-center text-gray-500">
                    Loading workflows...
                </p>
            ) : error ? null : workflows.length === 0 && page === 1 ? (
                <div className="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center">
                    <WorkflowIcon className="mx-auto mb-4 h-10 w-10 text-gray-400" />

                    <h2 className="text-lg font-semibold">
                        No workflows yet
                    </h2>

                    <p className="mt-2 text-sm text-gray-500">
                        Create your first AI automation workflow.
                    </p>

                    <Link
                        to="/workflows/create"
                        className={`mt-5 inline-block rounded-lg bg-brand-blue px-5 py-2.5 text-white hover:bg-brand-blue-dark ${PRIMARY_BUTTON}`}
                    >
                        Create your first workflow
                    </Link>
                </div>
            ) : workflows.length === 0 ? (
                <p className="py-12 text-center text-gray-500">
                    There are no workflows on this page.
                </p>
            ) : (
                <div className="isolate grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                    {workflows.map((workflow) => (
                        <WorkflowCard
                            key={workflow.id}
                            workflow={workflow}
                        />
                    ))}
                </div>
            )}

            {!loading && !error && (
                <Pagination
                    raised
                    page={page}
                    lastPage={lastPage}
                    onChange={(next) =>
                        setSearchParams({ page: String(next) })
                    }
                />
            )}
        </main>
    );
}
