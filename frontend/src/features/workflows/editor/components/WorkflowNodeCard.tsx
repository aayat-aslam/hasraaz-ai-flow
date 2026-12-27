import {
    Handle,
    Position,
    type Node,
    type NodeProps,
} from "@xyflow/react";

import {
    Zap,
    BrainCircuit,
    GitBranch,
    Globe,
    Braces,
    ArrowDownToLine,
} from "lucide-react";

import { NODE_REGISTRY } from "../utils/graph";

import type {
    WorkflowNodeType,
} from "../../types/workflow";

export type CanvasNode = Node<
    Record<string, unknown>,
    WorkflowNodeType
>;

const icons = {
    trigger: Zap,
    ai: BrainCircuit,
    condition: GitBranch,
    http: Globe,
    transform: Braces,
    output: ArrowDownToLine,
};

export default function WorkflowNodeCard({
                                             data,
                                             type,
                                             selected,
                                         }: NodeProps<CanvasNode>) {
    const nodeType = type ?? "output";

    const definition = NODE_REGISTRY[nodeType];

    const Icon = icons[nodeType];

    // React Flow has its own style for the "output" type, with light text in dark
    // mode, so the card sets its text colour itself.
    return (
        <div
            className={`
        w-[210px]
        rounded-xl
        border
        border-slate-200
        border-l-4
        bg-white
        p-4
        text-black
        shadow-sm
        ${selected ? "ring-2 ring-brand-blue" : ""}
      `}
            style={{
                borderLeftColor: definition.color,
            }}
        >
            {nodeType !== "trigger" && (
                <Handle
                    id="in"
                    type="target"
                    position={Position.Left}
                />
            )}

            <div className="flex items-center gap-3">

                <div
                    className="rounded-lg p-2"
                    style={{
                        backgroundColor: definition.color,
                        // Amber is light, so it takes a dark icon.
                        color:
                            nodeType === "condition"
                                ? "#0f172a"
                                : "#ffffff",
                    }}
                >
                    <Icon size={22} />
                </div>

                <div className="min-w-0">
                    <h3 className="truncate text-sm font-semibold">
                        {String(data.label || definition.label)}
                    </h3>

                    <p className="truncate text-xs text-gray-500">
                        {definition.description}
                    </p>
                </div>

            </div>

            {nodeType === "condition" ? (
                <>
                    <Handle
                        id="true"
                        type="source"
                        position={Position.Right}
                        style={{
                            top: "30%",
                            background: "#27690f",
                        }}
                    />

                    <Handle
                        id="false"
                        type="source"
                        position={Position.Right}
                        style={{
                            top: "70%",
                            background: "#b3322c",
                        }}
                    />
                </>
            ) : nodeType !== "output" ? (
                <Handle
                    id="out"
                    type="source"
                    position={Position.Right}
                />
            ) : null}

        </div>
    );
}
