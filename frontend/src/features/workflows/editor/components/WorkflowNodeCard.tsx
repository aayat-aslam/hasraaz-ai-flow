import {
    Handle,
    Position,
    type Node,
    type NodeProps,
} from "@xyflow/react";

import ProviderLogo from "../../../ai/components/ProviderLogo";
import { providers } from "../../../ai/types/ai";
import { NODE_REGISTRY } from "../utils/graph";
import { describeNode } from "../utils/nodeLogic";
import ConditionBranch from "./ConditionBranch";
import { nodeIcons } from "./nodeIcons";

import type {
    WorkflowNodeType,
} from "../../types/workflow";

export type CanvasNode = Node<
    Record<string, unknown>,
    WorkflowNodeType
>;

// The card is a solid block seen from its lower left. Copies of its shape,
// each a pixel further out, build one side that runs around the corner. The
// depth matches half a connection point, so lines end where the block starts.
const DEPTH = [6, 5, 4, 3, 2, 1];

// Cast by the furthest copy, away from the light at the upper right.
const RESTING =
    "shadow-[-4px_8px_14px_rgb(0_0_0/0.35)] group-hover:shadow-[-7px_14px_22px_rgb(0_0_0/0.42)]";

const DRAGGED = "shadow-[-12px_24px_30px_rgb(0_0_0/0.45)]";

// The left side is lit and the underside is in shade, turning at the corner.
// On a dark canvas the shade is lighter, or the underside would disappear.
const SHADE = "[--shade:58%] dark:[--shade:82%]";

const sideColour = (colour: string) =>
    `linear-gradient(to top, color-mix(in srgb, ${colour} var(--shade), black) 3px, ${colour} 14px)`;

// Large enough to grab, and grows when pointed at or ready to be connected.
const HANDLE =
    "size-3! border-2! border-white! transition-[scale] hover:scale-150 [&.connectingto.valid]:scale-150 [&.connectingto.valid]:bg-brand-blue!";

// Light from above: a bright upper rim and a darker lower one.
const TILE_SHADOW =
    "inset 0 1px 0 rgb(255 255 255 / 0.45), inset 0 -3px 0 rgb(0 0 0 / 0.18), 0 2px 4px rgb(0 0 0 / 0.3)";

export default function WorkflowNodeCard({
                                             id,
                                             data,
                                             type,
                                             selected,
                                             dragging,
                                         }: NodeProps<CanvasNode>) {
    const nodeType = type ?? "output";

    const definition = NODE_REGISTRY[nodeType];

    const Icon = nodeIcons[nodeType];

    const logic = describeNode(nodeType, data);

    // An AI node shows its provider's logo. A draft may have none yet.
    const provider =
        nodeType === "ai"
            ? providers.find((item) => item === data.provider)
            : undefined;

    // React Flow has its own style for the "output" type, with light text in dark
    // mode, so the card sets its text colour itself.
    return (
        <div
            className={`
        group
        relative
        w-[210px]
        rounded-xl
        border
        border-slate-200
        bg-linear-to-b
        from-white
        to-slate-100
        p-4
        text-black
        ${SHADE}
        ${selected ? "ring-2 ring-brand-blue" : ""}
      `}
        >
            {DEPTH.map((offset, index) => (
                <span
                    key={offset}
                    aria-hidden="true"
                    className={`pointer-events-none absolute -inset-px -z-10 rounded-xl transition-shadow ${
                        index > 0 ? "" : dragging ? DRAGGED : RESTING
                    }`}
                    style={{
                        background: sideColour(definition.color),
                        translate: `${-offset}px ${offset}px`,
                    }}
                />
            ))}

            {nodeType !== "trigger" && (
                <Handle
                    className={HANDLE}
                    id="in"
                    type="target"
                    position={Position.Left}
                />
            )}

            <div className="flex items-center gap-3">

                {provider ? (
                    <div
                        className="shrink-0 rounded-lg border border-slate-200 bg-white p-[7px]"
                        style={{ boxShadow: TILE_SHADOW }}
                    >
                        <ProviderLogo
                            provider={provider}
                            className="size-[22px]"
                        />
                    </div>
                ) : (
                    <div
                        className="rounded-lg p-2"
                        style={{
                            backgroundColor: definition.color,
                            boxShadow: TILE_SHADOW,
                            // Amber is light, so it takes a dark icon.
                            color:
                                nodeType === "condition"
                                    ? "#0f172a"
                                    : "#ffffff",
                        }}
                    >
                        <Icon size={22} />
                    </div>
                )}

                <div className="min-w-0">
                    <h3 className="truncate text-sm font-semibold">
                        {String(data.label || definition.label)}
                    </h3>

                    <p className="truncate text-xs text-gray-500">
                        {definition.description}
                    </p>
                </div>

            </div>

            <div className="mt-3 border-t border-slate-200 pt-2 text-xs">
                <p
                    title={logic.text}
                    className={`line-clamp-2 break-words ${
                        logic.incomplete
                            ? "rounded bg-brand-amber/20 px-1.5 py-0.5"
                            : ""
                    }`}
                >
                    {logic.text}
                </p>

                {nodeType === "condition" && (
                    <div className="mt-1">
                        <ConditionBranch
                            nodeId={id}
                            branch="true"
                            handleClass={HANDLE}
                        />
                        <ConditionBranch
                            nodeId={id}
                            branch="false"
                            handleClass={HANDLE}
                        />
                    </div>
                )}
            </div>

            {nodeType !== "condition" && nodeType !== "output" && (
                <Handle
                    className={HANDLE}
                    id="out"
                    type="source"
                    position={Position.Right}
                />
            )}

        </div>
    );
}
