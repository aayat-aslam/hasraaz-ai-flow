import { act, cleanup, renderHook } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import { createNode } from "../utils/graph";
import { useGraphHistory } from "./useGraphHistory";

const trigger = { ...createNode("trigger", { x: 0, y: 0 }), id: "t" };

const start = () =>
    renderHook(() =>
        useGraphHistory({ nodes: [trigger], edges: [], settings: {} })
    ).result;

type Hook = ReturnType<typeof start>;

const label = (hook: Hook) => hook.current.graph.nodes[0].data.label;
const x = (hook: Hook) => hook.current.graph.nodes[0].position.x;

const setLabel = (hook: Hook, value: string, key?: string) =>
    act(() =>
        hook.current.commit(
            (graph) => ({
                ...graph,
                nodes: [{ ...graph.nodes[0], data: { label: value } }],
            }),
            key
        )
    );

const moveTo = (hook: Hook, value: number) =>
    act(() => hook.current.move(new Map([["t", { x: value, y: 0 }]])));

describe("useGraphHistory", () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        cleanup();
        vi.useRealTimers();
    });

    it("undoes and redoes a change", () => {
        const hook = start();

        setLabel(hook, "New");
        act(() => hook.current.undo());
        expect(label(hook)).toBe("Trigger");
        expect(hook.current.canUndo).toBe(false);

        act(() => hook.current.redo());
        expect(label(hook)).toBe("New");
        expect(hook.current.canRedo).toBe(false);
    });

    it("treats quick typing in one field as one step", () => {
        const hook = start();

        for (const text of ["H", "He", "Hel"]) {
            setLabel(hook, text, "t:label");
            vi.advanceTimersByTime(300);
        }

        act(() => hook.current.undo());
        expect(label(hook)).toBe("Trigger");
    });

    it("starts a new step after a pause or in another field", () => {
        const hook = start();

        setLabel(hook, "A", "t:label");
        vi.advanceTimersByTime(1000);
        setLabel(hook, "B", "t:label");
        setLabel(hook, "C", "t:model");

        act(() => hook.current.undo());
        expect(label(hook)).toBe("B");
        act(() => hook.current.undo());
        expect(label(hook)).toBe("A");
    });

    it("does not merge typing into the step before an undo", () => {
        const hook = start();

        setLabel(hook, "A", "t:label");
        act(() => hook.current.undo());
        setLabel(hook, "B", "t:label");

        act(() => hook.current.undo());
        expect(label(hook)).toBe("Trigger");
    });

    it("makes a whole drag one step", () => {
        const hook = start();

        act(() => hook.current.startDrag());
        moveTo(hook, 16);
        moveTo(hook, 32);
        expect(hook.current.dragging).toBe(true);
        expect(hook.current.canUndo).toBe(false);

        act(() => hook.current.endDrag());
        expect(x(hook)).toBe(32);

        act(() => hook.current.undo());
        expect(x(hook)).toBe(0);
        expect(hook.current.canUndo).toBe(false);
    });

    it("adds no step and keeps redo when dropped at the start", () => {
        const hook = start();

        setLabel(hook, "New");
        act(() => hook.current.undo());

        act(() => hook.current.startDrag());
        moveTo(hook, 16);
        moveTo(hook, 0);
        act(() => hook.current.endDrag());

        expect(hook.current.canUndo).toBe(false);
        expect(hook.current.canRedo).toBe(true);
    });

    it("makes a burst of arrow keys one step", () => {
        const hook = start();

        [16, 32, 48].forEach((value) => moveTo(hook, value));

        act(() => hook.current.undo());
        expect(x(hook)).toBe(0);
    });

    it("keeps the last 50 steps", () => {
        const hook = start();

        for (let i = 1; i <= 60; i++) setLabel(hook, String(i));
        for (let i = 1; i <= 60; i++) act(() => hook.current.undo());

        expect(label(hook)).toBe("10");
    });
});
