import {
    Handle,
    Position,
    type Node,
    type NodeProps,
} from "@xyflow/react";

import GlassCard from "../../../../components/GlassCard";
import { TILE_SHADOW } from "../../../../utils/depth";
import ProviderLogo from "../../../ai/components/ProviderLogo";
import { providers } from "../../../ai/types/ai";
import { NODE_REGISTRY } from "../utils/graph";
import { describeNode } from "../utils/nodeLogic";
import ConditionBranch from "./ConditionBranch";
import { nodeIcons } from "./nodeIcons";
import SwitchHandles from "./SwitchHandles";

import type {
    WorkflowNodeType,
} from "../../types/workflow";

export type CanvasNode = Node<
    Record<string, unknown>,
    WorkflowNodeType
>;

// The block's depth matches half a connection point, so lines end where the
// block starts. Its shadow grows when pointed at or dragged.
const RESTING =
    "shadow-[-4px_8px_14px_rgb(0_0_0/0.35)] group-hover:shadow-[-7px_14px_22px_rgb(0_0_0/0.42)]";

const DRAGGED = "shadow-[-12px_24px_30px_rgb(0_0_0/0.45)]";

// Large enough to grab, and grows when pointed at or ready to be connected.
const HANDLE =
    "size-3! border-2! border-white! transition-[scale] hover:scale-150 [&.connectingto.valid]:scale-150 [&.connectingto.valid]:bg-brand-blue!";

// These have a light colour, so they take a dark icon.
const DARK_ICON: WorkflowNodeType[] = ["condition", "switch", "filter", "http"];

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

    const settings = describeNode(nodeType, data);

    // Added by the editor, as it depends on the nodes before this one.
    const failing = Boolean(data.input_warning) && !settings.incomplete;
    const logic = failing ? { text: String(data.input_warning) } : settings;

    // An AI node shows its provider's logo. A draft may have none yet.
    const provider =
        nodeType === "ai"
            ? providers.find((item) => item === data.provider)
            : undefined;

    // React Flow has its own style for the "output" type, with light text in dark
    // mode, so the card sets its text colour itself.
    return (
        <GlassCard
            colour={definition.color}
            shadow={dragging ? DRAGGED : RESTING}
            className={`w-[210px] rounded-xl p-[17px] text-black ${
                // An outline, as the sides would cover a ring.
                selected ? "outline-2 outline-brand-blue" : ""
            }`}
        >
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
                            color: DARK_ICON.includes(nodeType)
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

                    <p className="truncate text-xs text-gray-700">
                        {definition.description}
                    </p>
                </div>

            </div>

            <div className="mt-3 border-t border-slate-900/10 pt-2 text-xs">
                <p
                    title={logic.text}
                    className={`line-clamp-2 break-words ${
                        failing
                            ? "rounded bg-brand-red-light px-1.5 py-0.5 font-medium text-brand-red-dark"
                            : settings.incomplete
                              ? "rounded bg-amber-100 px-1.5 py-0.5"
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

                {nodeType === "switch" && (
                    <SwitchHandles
                        id={id}
                        casesJson={data.cases_json}
                        handleClass={HANDLE}
                    />
                )}
            </div>

            {!["condition", "switch", "output"].includes(nodeType) && (
                <Handle
                    className={HANDLE}
                    id="out"
                    type="source"
                    position={Position.Right}
                />
            )}
        </GlassCard>
    );
}
