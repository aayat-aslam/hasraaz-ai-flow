import {
    Handle,
    Position,
    useNodeConnections,
    useNodesData,
} from "@xyflow/react";

import { NODE_REGISTRY } from "../utils/graph";
import type { CanvasNode } from "./WorkflowNodeCard";

interface Props {
    nodeId: string;
    branch: "true" | "false";
    handleClass: string;
}

/** One outcome of a condition: where it leads, and its connection point. */
export default function ConditionBranch({
    nodeId,
    branch,
    handleClass,
}: Props) {
    const connections = useNodeConnections({
        id: nodeId,
        handleType: "source",
        handleId: branch,
    });

    const targets = useNodesData<CanvasNode>(
        connections.map(({ target }) => target)
    )
        .map(({ type, data }) =>
            String(data.label || NODE_REGISTRY[type ?? "output"].label)
        )
        .join(", ");

    const met = branch === "true";

    return (
        // Reaches the card's edge, where the connection point belongs.
        <div className="relative -mr-[17px] flex gap-1.5 py-0.5 pr-[17px]">
            <span
                className={`shrink-0 font-semibold ${
                    met ? "text-brand-green-dark" : "text-[#8f241f] dark:text-brand-red-dark"
                }`}
            >
                {met ? "then" : "else"}
            </span>

            <span
                title={targets || undefined}
                className={`truncate ${targets ? "" : "text-gray-700"}`}
            >
                {targets || "not connected"}
            </span>

            <Handle
                className={handleClass}
                id={branch}
                type="source"
                position={Position.Right}
                style={{ background: met ? "var(--edge-true)" : "var(--edge-false)" }}
            />
        </div>
    );
}
