import { Flag } from "lucide-react";

import GlassCard from "../../../components/GlassCard";
import IconTile from "../../../components/IconTile";
import type { ExecutionSnapshot } from "../types/monitoring";
import NodeData from "./NodeData";

interface Props {
    organizationId: string;
    execution: ExecutionSnapshot;
}

/** What a run that succeeded returned: the data of its output nodes. */
export default function RunResult({ organizationId, execution }: Props) {
    const outputs = execution.nodes.filter(
        ({ node_type, status }) =>
            node_type === "output" && status === "succeeded"
    );

    if (execution.status !== "succeeded" || !outputs.length) return null;

    return (
        <GlassCard
            colour="var(--color-brand-green)"
            reacts={false}
            className="flex flex-col gap-4 p-6"
        >
            <h2 className="flex items-center gap-3 text-lg font-semibold">
                <IconTile icon={Flag} tone="green" />
                Result
            </h2>

            {outputs.map(({ id, name }) => (
                <div key={id}>
                    {outputs.length > 1 && (
                        <h3 className="mb-1 text-sm font-medium break-words">
                            {name}
                        </h3>
                    )}

                    <NodeData
                        organizationId={organizationId}
                        executionId={execution.id}
                        nodeId={id}
                        name={name}
                        showResult
                    />
                </div>
            ))}
        </GlassCard>
    );
}
