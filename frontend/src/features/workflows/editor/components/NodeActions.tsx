import { useState } from "react";
import { Copy, Plus, Trash2, X } from "lucide-react";

import type { WorkflowNodeType } from "../../types/workflow";
import { NODE_REGISTRY } from "../utils/graph";
import { nodeIcons } from "./nodeIcons";

const nextTypes = (Object.keys(NODE_REGISTRY) as WorkflowNodeType[]).filter(
    (type) => type !== "trigger"
);

const iconButton = "rounded-md p-2 hover:bg-slate-100";

interface Props {
    type: WorkflowNodeType;
    onAddNext: (type: WorkflowNodeType) => void;
    onDuplicate: () => void;
    onDelete: () => void;
}

/** Quick actions shown above the selected node. */
export default function NodeActions({
    type,
    onAddNext,
    onDuplicate,
    onDelete,
}: Props) {
    const [choosing, setChoosing] = useState(false);

    return (
        <div
            role="toolbar"
            aria-label="Node actions"
            className={`surface ${
                // Rows, as all node types next to each other are too wide.
                choosing ? "grid grid-cols-3 sm:grid-cols-5" : "flex"
            } items-center gap-1 rounded-lg border border-slate-200 bg-white p-1 text-xs font-medium text-slate-700 shadow-lg`}
        >
            {choosing ? (
                <>
                    {nextTypes.map((next) => {
                        const Icon = nodeIcons[next];

                        return (
                            <button
                                key={next}
                                type="button"
                                aria-label={`Add ${NODE_REGISTRY[next].label} next`}
                                onClick={() => onAddNext(next)}
                                className="flex flex-col items-center gap-1 rounded-md px-2 py-1.5 whitespace-nowrap hover:bg-slate-100"
                            >
                                <Icon size={16} />
                                {NODE_REGISTRY[next].label}
                            </button>
                        );
                    })}

                    <button
                        type="button"
                        aria-label="Cancel adding"
                        title="Cancel"
                        onClick={() => setChoosing(false)}
                        className={`${iconButton} justify-self-center`}
                    >
                        <X size={16} />
                    </button>
                </>
            ) : (
                <>
                    {type !== "output" && (
                        <button
                            type="button"
                            onClick={() => setChoosing(true)}
                            className="flex items-center gap-1 rounded-md px-2 py-2 text-brand-blue hover:bg-slate-100"
                        >
                            <Plus size={16} />
                            Add next
                        </button>
                    )}

                    {/* A workflow can only have one trigger. */}
                    {type !== "trigger" && (
                        <button
                            type="button"
                            aria-label="Duplicate node"
                            title="Duplicate"
                            onClick={onDuplicate}
                            className={iconButton}
                        >
                            <Copy size={16} />
                        </button>
                    )}

                    <button
                        type="button"
                        aria-label="Delete node"
                        title="Delete"
                        onClick={onDelete}
                        className={`${iconButton} text-brand-red-dark`}
                    >
                        <Trash2 size={16} />
                    </button>
                </>
            )}
        </div>
    );
}
