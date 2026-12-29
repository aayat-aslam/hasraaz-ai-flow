import { useState } from "react";

import { ChevronDown, Flag } from "lucide-react";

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
    const [open, setOpen] = useState(true);

    const outputs = execution.nodes.filter(
        ({ node_type, status }) =>
            node_type === "output" && status === "succeeded"
    );

    if (execution.status !== "succeeded" || !outputs.length) return null;

    return (
        <GlassCard
            colour="#94a3b8"
            reacts={false}
            className="p-6"
        >
            <h2 className="text-lg font-semibold">
                <button
                    type="button"
                    aria-expanded={open}
                    aria-controls="run-result"
                    onClick={() => setOpen(!open)}
                    className="flex w-full items-center gap-3 text-left"
                >
                    <IconTile icon={Flag} tone="green" />
                    Result
                    <ChevronDown
                        aria-hidden="true"
                        size={20}
                        className={`ml-auto text-gray-700 transition-transform motion-reduce:transition-none ${
                            open ? "rotate-180" : ""
                        }`}
                    />
                </button>
            </h2>

            {/* Only hidden, so it isn't loaded again when it is opened. */}
            <div id="run-result" hidden={!open} className="mt-4 space-y-4">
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
            </div>
        </GlassCard>
    );
}
