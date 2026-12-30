import type { Edge } from "@xyflow/react";

// React Flow styles its built-in "output" type, which would draw a second box
// around our card.
export const resetNodeStyle = {
    width: "auto",
    padding: 0,
    border: "none",
    background: "transparent",
    boxShadow: "none",
    textAlign: "left",
} as const;

/** How a connection looks, in the editor and in a preview. */
export function edgeLook(edge: Edge, active = false): Edge {
    const branch = edge.sourceHandle;

    return {
        ...edge,
        type: "smoothstep",

        label:
            branch === "true"
                ? "True"
                : branch === "false"
                    ? "False"
                    : undefined,

        style: {
            stroke:
                branch === "true"
                    ? "var(--edge-true)"
                    : branch === "false"
                        ? "var(--edge-false)"
                        : "var(--edge)",

            strokeWidth: active ? 3 : 2,
        },
    };
}
