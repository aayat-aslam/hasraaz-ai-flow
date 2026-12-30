import { useEffect, useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";

import Loader from "../../../components/Loader";
import { useAuthStore } from "../../auth/authStore";
import WorkflowPortabilityPanel from "../../templates/components/WorkflowPortabilityPanel";
import RunWorkflow from "../components/RunWorkflow";
import WorkflowForm from "../components/WorkflowForm";
import WorkflowStatus from "../components/WorkflowStatus";

import { useWorkflowStore } from "../store/workflowStore";
import {
    PLAIN_BUTTON,
    PRIMARY_BUTTON,
    PUBLISH_BUTTON,
} from "../../../utils/depth";
import { errorMessage } from "../../../utils/errorMessage";

export default function WorkflowEditPage() {
    const { id } = useParams<{ id: string }>();
    const navigate = useNavigate();
    const user = useAuthStore((state) => state.user);

    const {
        selectedWorkflow,
        selectedError,
        fetchWorkflow,
        updateWorkflow,
        publishWorkflow,
    } = useWorkflowStore();

    const [publishing, setPublishing] = useState(false);

    // Stored with its workflow, so it is not shown on another one.
    const [publishFailure, setPublishFailure] = useState<{
        id: string;
        message: string;
    } | null>(null);

    const publishError =
        publishFailure?.id === id ? publishFailure?.message : null;

    useEffect(() => {
        if (id) {
            void fetchWorkflow(id);
        }
    }, [id, fetchWorkflow]);

    if (selectedError) {
        return (
            <main className="mx-auto max-w-4xl px-6 py-8">
                <div
                    role="alert"
                    className="rounded-lg bg-brand-red-light p-4 text-brand-red-dark"
                >
                    {selectedError}
                </div>

                <div className="mt-5 flex flex-wrap items-center gap-5">
                    <button
                        onClick={() => id && fetchWorkflow(id)}
                        className={`rounded-lg bg-brand-blue px-5 py-3 text-sm font-medium text-white hover:bg-brand-blue-dark ${PRIMARY_BUTTON}`}
                    >
                        Try again
                    </button>

                    <Link
                        to="/workflows"
                        className="text-sm font-medium text-brand-blue"
                    >
                        Back to workflows
                    </Link>
                </div>
            </main>
        );
    }

    if (!selectedWorkflow || selectedWorkflow.id !== id) {
        return (
            <Loader label="Loading workflow..." className="py-24" />
        );
    }

    const organizationId = selectedWorkflow.organization_id;
    const permissions =
        user?.organizations.find((item) => item.id === organizationId)
            ?.permissions ?? [];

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

        setPublishFailure(null);
        setPublishing(true);

        try {
            await publishWorkflow(id);
        } catch (error) {
            setPublishFailure({
                id,
                message: errorMessage(
                    error,
                    "Unable to publish workflow."
                ),
            });
        } finally {
            setPublishing(false);
        }
    }

    return (
        <main className="mx-auto max-w-4xl px-6 py-8">
            <div className="mb-7 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold">
                        Edit Workflow
                    </h1>

                    <p className="mt-1 text-gray-600">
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

            {publishError && (
                <div
                    role="alert"
                    className="mt-6 rounded-lg bg-brand-red-light p-4 text-sm text-brand-red-dark"
                >
                    {publishError}
                </div>
            )}

            <div className="mt-8 flex flex-wrap gap-4">
                <button
                    onClick={handlePublish}
                    disabled={publishing}
                    className={`rounded-lg bg-brand-green-dark px-5 py-3 text-sm font-medium text-white hover:brightness-90 disabled:opacity-50 ${PUBLISH_BUTTON}`}
                >
                    {publishing ? "Publishing..." : "Publish Workflow"}
                </button>

                <RunWorkflow
                    workflow={selectedWorkflow}
                    className={`rounded-lg border border-slate-300 bg-white px-5 py-3 text-sm font-medium ${PLAIN_BUTTON}`}
                />

                <Link
                    to={`/workflows/${id}/versions`}
                    className={`rounded-lg border border-slate-300 bg-white px-5 py-3 text-sm font-medium ${PLAIN_BUTTON}`}
                >
                    Version History
                </Link>
                <Link
                    to={`/workflows/${id}/triggers`}
                    className={`rounded-lg border border-slate-300 bg-white px-5 py-3 text-sm font-medium ${PLAIN_BUTTON}`}
                >
                    Triggers
                </Link>
                <Link
                    to={`/workflows/${id}/builder`}
                    className={`rounded-lg bg-brand-blue px-5 py-3 text-sm font-medium text-white hover:bg-brand-blue-dark ${PRIMARY_BUTTON}`}
                >
                    Open Workflow Builder
                </Link>
            </div>

            <WorkflowPortabilityPanel
                key={`${organizationId}:${id}`}
                className="mt-8"
                organizationId={organizationId}
                workflowId={id}
                workflowName={selectedWorkflow.name}
                canImport={permissions.includes("workflows.create")}
                canExport={permissions.includes("workflows.update")}
                onImported={(workflowId) =>
                    navigate(`/workflows/${workflowId}/edit`)
                }
            />
        </main>
    );
}
