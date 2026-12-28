import { useEffect, useState } from "react";

import {
    Link,
    useParams,
} from "react-router-dom";

import { workflowApi } from "../../../api/workflowApi";

import Loader from "../../../components/Loader";

import { errorMessage } from "../../../utils/errorMessage";

import { useAuthStore } from "../../auth/authStore";

import WorkflowEditor from "../editor/WorkflowEditor";
import { waitForSave } from "../editor/utils/pendingSaves";

import type {
    Workflow,
} from "../types/workflow";

function BuilderLoader({
                           id,
                           organizationId,
                       }: {
    id: string;
    organizationId: string;
}) {
    const [workflow, setWorkflow] =
        useState<Workflow | null>(null);

    const [error, setError] = useState("");

    useEffect(() => {
        let active = true;

        // Reopening right after leaving must not load the older draft.
        waitForSave(id)
            .then(() => workflowApi.get(id, organizationId))
            .then((result) => {
                if (active) {
                    setWorkflow(result);
                }
            })
            .catch((error) => {
                if (active) {
                    setError(
                        errorMessage(error, "Unable to load workflow.")
                    );
                }
            });

        return () => {
            active = false;
        };

    }, [id, organizationId]);

    if (error) {
        return (
            <div className="space-y-4 p-10">

                <p className="text-brand-red-dark">
                    {error}
                </p>

                <Link
                    to="/workflows"
                    className="text-brand-blue"
                >
                    Back to workflows
                </Link>

            </div>
        );
    }

    if (!workflow) {
        return (
            <Loader
                label="Loading workflow editor..."
                className="min-h-screen"
            />
        );
    }

    return (
        <WorkflowEditor
            workflow={workflow}
        />
    );
}

export default function WorkflowBuilderPage() {
    const { id } = useParams<{ id: string }>();

    const organizationId = useAuthStore(
        (state) =>
            state.user?.current_organization_id ??
            state.user?.organizations[0]?.id
    );

    if (!id || !organizationId) {
        return (
            <div className="p-10 text-center">
                Select an organization and workflow.
            </div>
        );
    }

    return (
        <BuilderLoader
            key={`${organizationId}:${id}`}
            id={id}
            organizationId={organizationId}
        />
    );
}
