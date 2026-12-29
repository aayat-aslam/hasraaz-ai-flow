import { useState } from "react";

import { Box, ChevronDown } from "lucide-react";

import GlassCard from "../../../components/GlassCard";
import { nodeIcons } from "../../workflows/editor/components/nodeIcons";
import { useNow } from "../hooks/useNow";
import type { MonitoredNode } from "../types/monitoring";
import { between, time } from "../utils/format";
import { statuses } from "../utils/statuses";
import NodeData from "./NodeData";
import StatusBadge from "./StatusBadge";

function detail(node: MonitoredNode, now: string) {
    const { status, attempts, max_attempts, available_at } = node;
    const parts: string[] = [];

    if (available_at && status === "retry_wait") {
        parts.push(`Next try at ${time(available_at)}`);
    }

    if (available_at && status === "ready" && node.node_type === "delay") {
        parts.push(`Continues at ${time(available_at)}`);
    }

    const took = between(
        node.started_at,
        status === "running" ? now : node.finished_at
    );

    if (took) parts.push(took);

    if (attempts > 1) parts.push(`Attempt ${attempts} of ${max_attempts}`);

    return parts.join(" · ");
}

interface Props {
    organizationId: string;
    executionId: string;
    nodes: MonitoredNode[];
}

export default function NodeList({
    organizationId,
    executionId,
    nodes,
}: Props) {
    const [shown, setShown] = useState<string[]>([]);

    const toggle = (id: string) =>
        setShown((before) =>
            before.includes(id)
                ? before.filter((item) => item !== id)
                : [...before, id]
        );

    const now = useNow(nodes.some(({ status }) => status === "running"));

    return (
        <ul className="space-y-4">
            {nodes.map((node) => {
                const Icon =
                    nodeIcons[node.node_type as keyof typeof nodeIcons] ?? Box;
                const text = detail(node, now);
                const open = shown.includes(node.id);

                return (
                    <li key={node.id}>
                        <GlassCard
                            colour={statuses[node.status].colour}
                            className="p-4"
                        >
                            <div className="flex items-center gap-3">
                                <Icon
                                    aria-hidden="true"
                                    className="size-5 shrink-0 text-gray-700"
                                />

                                <div className="min-w-0 flex-1">
                                    <h3 className="font-medium break-words">
                                        {node.name}
                                    </h3>

                                    {text && (
                                        <p className="text-sm text-gray-700">
                                            {text}
                                        </p>
                                    )}
                                </div>

                                <StatusBadge status={node.status} />
                            </div>

                            {node.error_message && (
                                <p className="mt-3 text-sm break-words text-gray-700">
                                    {node.error_message}
                                </p>
                            )}

                            {/* Others, such as skipped ones, have no data. */}
                            {node.started_at && (
                                <button
                                    type="button"
                                    aria-expanded={open}
                                    aria-label={`${open ? "Hide" : "Show"} data of ${node.name}`}
                                    onClick={() => toggle(node.id)}
                                    className="mt-3 flex items-center gap-1 text-sm font-medium text-brand-blue hover:text-brand-blue-dark"
                                >
                                    {open ? "Hide data" : "Show data"}
                                    <ChevronDown
                                        aria-hidden="true"
                                        size={16}
                                        className={open ? "rotate-180" : ""}
                                    />
                                </button>
                            )}

                            {node.started_at && open && (
                                <div className="mt-3 border-t border-slate-900/10 pt-3">
                                    <NodeData
                                        key={`${node.status}/${node.attempts}`}
                                        organizationId={organizationId}
                                        executionId={executionId}
                                        nodeId={node.id}
                                        name={node.name}
                                        showInput
                                        showResult={node.status === "succeeded"}
                                        isFinal={node.node_type === "output"}
                                    />
                                </div>
                            )}
                        </GlassCard>
                    </li>
                );
            })}
        </ul>
    );
}
