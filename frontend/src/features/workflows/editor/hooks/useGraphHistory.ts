import { useCallback, useState } from "react";

import type { WorkflowDefinition } from "../../types/workflow";

const MAX_STEPS = 50;

// Edits with the same key within this time become one undo step.
const MERGE_WINDOW = 1000;

type Position = { x: number; y: number };
type Update = (current: WorkflowDefinition) => WorkflowDefinition;

interface History {
    past: WorkflowDefinition[];
    present: WorkflowDefinition;
    future: WorkflowDefinition[];

    // The graph from before the current drag.
    dragFrom: WorkflowDefinition | null;
    lastEdit: { key: string; at: number } | null;
}

function isSame(a: WorkflowDefinition, b: WorkflowDefinition): boolean {
    return a === b || JSON.stringify(a) === JSON.stringify(b);
}

function applyEdit(
    current: History,
    update: Update,
    at: number,
    mergeKey?: string
): History {
    const present = update(current.present);

    if (isSame(present, current.present)) {
        return current;
    }

    const merge =
        mergeKey !== undefined &&
        current.lastEdit?.key === mergeKey &&
        at - current.lastEdit.at < MERGE_WINDOW;

    return {
        ...current,
        past: merge
            ? current.past
            : [...current.past, current.present].slice(-MAX_STEPS),
        present,
        future: [],
        lastEdit: mergeKey ? { key: mergeKey, at } : null,
    };
}

export function useGraphHistory(initial: WorkflowDefinition) {
    const [state, setState] = useState<History>({
        past: [],
        present: initial,
        future: [],
        dragFrom: null,
        lastEdit: null,
    });

    /**
     * Change the graph. Pass a mergeKey for edits that come in quick bursts,
     * such as typing in one field.
     */
    const commit = useCallback((update: Update, mergeKey?: string) => {
        const at = Date.now();

        setState((current) => applyEdit(current, update, at, mergeKey));
    }, []);

    const startDrag = useCallback(() => {
        setState((current) => ({
            ...current,
            dragFrom: current.present,
        }));
    }, []);

    /** Move nodes. A whole drag, or a burst of arrow keys, is one step. */
    const move = useCallback(
        (positions: Map<string, Position>) => {
            const update: Update = (current) => ({
                ...current,
                nodes: current.nodes.map((node) => {
                    const position = positions.get(node.id);

                    return position ? { ...node, position } : node;
                }),
            });

            const at = Date.now();

            setState((current) =>
                current.dragFrom
                    ? { ...current, present: update(current.present) }
                    : applyEdit(current, update, at, "move")
            );
        },
        []
    );

    const endDrag = useCallback(() => {
        setState((current) => {
            const { dragFrom } = current;

            if (!dragFrom) return current;

            // Dropped where it started, so there is nothing to undo.
            if (isSame(dragFrom, current.present)) {
                return { ...current, present: dragFrom, dragFrom: null };
            }

            return {
                past: [...current.past, dragFrom].slice(-MAX_STEPS),
                present: current.present,
                future: [],
                dragFrom: null,
                lastEdit: null,
            };
        });
    }, []);

    const undo = useCallback(() => {
        setState((current) => {
            const previous = current.past.at(-1);

            if (!previous || current.dragFrom) return current;

            return {
                past: current.past.slice(0, -1),
                present: previous,
                future: [current.present, ...current.future],
                dragFrom: null,
                lastEdit: null,
            };
        });
    }, []);

    const redo = useCallback(() => {
        setState((current) => {
            const [next, ...future] = current.future;

            if (!next || current.dragFrom) return current;

            return {
                past: [...current.past, current.present],
                present: next,
                future,
                dragFrom: null,
                lastEdit: null,
            };
        });
    }, []);

    const dragging = state.dragFrom !== null;

    return {
        graph: state.present,
        dragging,
        canUndo: state.past.length > 0 && !dragging,
        canRedo: state.future.length > 0 && !dragging,
        commit,
        startDrag,
        move,
        endDrag,
        undo,
        redo,
    };
}
