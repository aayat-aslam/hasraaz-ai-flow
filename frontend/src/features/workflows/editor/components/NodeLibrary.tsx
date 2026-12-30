import { useState } from "react";

import { Plus } from "lucide-react";

import { NODE_REGISTRY } from "../utils/graph";

import type {
    WorkflowNodeType,
} from "../../types/workflow";

interface Props {
    // Only matters on small screens. Large ones always show the panel.
    open: boolean;
    readOnly: boolean;
    onAdd: (type: WorkflowNodeType) => void;
}

export default function NodeLibrary({
                                        open,
                                        readOnly,
                                        onAdd,
                                    }: Props) {
    const [search, setSearch] = useState("");

    const nodes = Object.entries(NODE_REGISTRY)
        .filter(([, node]) =>
            node.label
                .toLowerCase()
                .includes(search.toLowerCase())
        );

    return (
        <aside
            className={`${
                open ? "absolute inset-y-0 left-0 z-20 shadow-lg" : "hidden"
            } surface w-60 shrink-0 overflow-y-auto border-r border-slate-200 bg-white p-4 lg:static lg:block lg:shadow-none`}
        >

            <h2 className="mb-4 font-semibold">
                Node Library
            </h2>

            <input
                value={search}
                onChange={(event) =>
                    setSearch(event.target.value)
                }
                placeholder="Search nodes..."
                className="mb-5 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"
            />

            <div className="space-y-3">

                {nodes.map(([type, node]) => (
                    <button
                        key={type}
                        disabled={readOnly}
                        draggable={!readOnly}
                        onClick={() =>
                            onAdd(type as WorkflowNodeType)
                        }
                        onDragStart={(event) => {
                            event.dataTransfer.setData(
                                "application/hasraaz-node",
                                type
                            );

                            event.dataTransfer.effectAllowed = "copy";
                        }}
                        className="flex w-full cursor-grab items-center gap-3 rounded-lg border border-slate-200 bg-white p-3 text-left hover:bg-gray-50 disabled:opacity-50"
                    >

                        <div
                            className="h-9 w-1 rounded-full"
                            style={{
                                backgroundColor: node.color,
                            }}
                        />

                        <div className="flex-1">
                            <h3 className="text-sm font-semibold">
                                {node.label}
                            </h3>

                            <p className="text-xs text-gray-500">
                                {node.description}
                            </p>
                        </div>

                        <Plus size={16} />

                    </button>
                ))}

            </div>

        </aside>
    );
}
