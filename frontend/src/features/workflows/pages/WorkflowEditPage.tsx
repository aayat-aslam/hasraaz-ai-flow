import { useEffect } from "react";
import { Link, useParams } from "react-router-dom";

import WorkflowForm from "../components/WorkflowForm";
import WorkflowStatus from "../components/WorkflowStatus";

import { useWorkflowStore } from "../store/workflowStore";

export default function WorkflowEditPage() {
    const { id } = useParams<{ id: string }>();

    const {
        selectedWorkflow,
        loading,
        fetchWorkflow,
        updateWorkflow,
        publishWorkflow,
    } = useWorkflowStore();

    useEffect(() => {
        if (id) {
            void fetchWorkflow(id);
        }
    }, [id, fetchWorkflow]);

    if (loading || !selectedWorkflow) {
        return (
            <div className="p-10 text-center">
                Loading workflow...
            </div>
        );
    }

    async function handleSubmit(
        name: string,
        description: string
    ) {
        if (!id) return;

        await updateWorkflow(id, {
            name,
            description,
        });
    }

    async function handlePublish() {
        if (!id) return;

        if (
            !window.confirm(
                "Publish this workflow version?"
            )
        ) {
            return;
        }

        await publishWorkflow(id);
    }

    return (
        <main className="mx-auto max-w-4xl px-6 py-8">
            <div className="mb-7 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold">
                        Edit Workflow
                    </h1>

                    <p className="mt-1 text-gray-500">
                        Manage workflow information and publication.
                    </p>
                </div>

                <WorkflowStatus
                    status={selectedWorkflow.status}
                />
            </div>

            <WorkflowForm
                key={selectedWorkflow.id}
                initialName={selectedWorkflow.name}
                initialDescription={
                    selectedWorkflow.description ?? ""
                }
                submitLabel="Save Changes"
                onSubmit={handleSubmit}
            />

            <div className="mt-6 flex flex-wrap gap-3">
                <button
                    onClick={handlePublish}
                    className="rounded-lg bg-green-600 px-5 py-3 text-sm font-medium text-white hover:bg-green-700"
                >
                    Publish Workflow
                </button>

                <Link
                    to={`/workflows/${id}/versions`}
                    className="rounded-lg border px-5 py-3 text-sm font-medium"
                >
                    Version History
                </Link>
            </div>
        </main>
    );
}
