import { useEffect, useState } from "react";

import { monitoringApi } from "../../../api/monitoringApi";
import { workflowApi } from "../../../api/workflowApi";
import { PRIMARY_BUTTON } from "../../../utils/depth";
import RunWorkflow from "../../workflows/components/RunWorkflow";
import type { Workflow } from "../../workflows/types/workflow";
import type { ExecutionSnapshot } from "../types/monitoring";

interface Props {
    organizationId: string;
    execution: ExecutionSnapshot;
}

/** Runs the workflow of a manual run again, starting from the same input. */
export default function RunAgain({ organizationId, execution }: Props) {
    const [workflow, setWorkflow] = useState<Workflow | null>(null);

    useEffect(() => {
        let active = true;

        workflowApi
            .get(execution.workflow_id, organizationId)
            .then((result) => active && setWorkflow(result))
            // Such as an archived workflow, which can't run. No button then.
            .catch(() => {});

        return () => {
            active = false;
        };
    }, [execution.workflow_id, organizationId]);

    if (!workflow || workflow.status === "archived") return null;

    async function lastInput() {
        const trigger = execution.nodes.find(
            ({ node_type }) => node_type === "trigger"
        );

        if (!trigger) return null;

        const { input } = await monitoringApi.nodeData(
            organizationId,
            execution.id,
            trigger.id,
            new AbortController().signal
        );

        return input;
    }

    return (
        <RunWorkflow
            workflow={workflow}
            label="Run again"
            loadInput={lastInput}
            className={`rounded-lg bg-brand-blue px-4 py-2 text-sm font-medium text-white hover:bg-brand-blue-dark ${PRIMARY_BUTTON}`}
        />
    );
}
