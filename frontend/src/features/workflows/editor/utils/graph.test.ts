import { describe, expect, it } from "vitest";

import {
    canConnect,
    createNextNode,
    createNode,
    duplicateNode,
    freePosition,
    hasCycle,
    removeNode,
} from "./graph";

import type {
    WorkflowDefinition,
    WorkflowNodeType,
} from "../../types/workflow";

function graph(
    nodes: Record<string, WorkflowNodeType>,
    edges: Array<[string, string, string?]> = []
): WorkflowDefinition {
    return {
        nodes: Object.entries(nodes).map(([id, type]) => ({
            id,
            type,
            position: { x: 0, y: 0 },
            data: {},
        })),
        edges: edges.map(([source, target, sourceHandle], index) => ({
            id: `edge-${index}`,
            source,
            target,
            sourceHandle: sourceHandle ?? "out",
            targetHandle: "in",
        })),
        settings: {},
    };
}

const edge = (source: string, target: string, sourceHandle = "out") => ({
    source,
    target,
    sourceHandle,
    targetHandle: "in",
});

const flow = {
    t: "trigger",
    a: "transform",
    b: "transform",
    o: "output",
} as const;

describe("canConnect", () => {
    it("allows a normal connection", () => {
        expect(canConnect(graph(flow), edge("t", "a"))).toBe(true);
    });

    it.each([
        ["to itself", edge("a", "a")],
        ["into a trigger", edge("a", "t")],
        ["out of an output", edge("o", "a")],
        ["to an unknown node", edge("a", "missing")],
    ])("rejects a connection %s", (_, connection) => {
        expect(canConnect(graph(flow), connection)).toBe(false);
    });

    it("rejects a duplicate", () => {
        expect(
            canConnect(graph(flow, [["t", "a"]]), edge("t", "a"))
        ).toBe(false);
    });

    it("rejects a loop", () => {
        expect(
            canConnect(graph(flow, [["a", "b"]]), edge("b", "a"))
        ).toBe(false);
    });

    it("needs a branch on a condition and allows both to one node", () => {
        const nodes = { c: "condition", o: "output" } as const;

        expect(canConnect(graph(nodes), edge("c", "o"))).toBe(false);
        expect(canConnect(graph(nodes), edge("c", "o", "true"))).toBe(true);
        expect(
            canConnect(
                graph(nodes, [["c", "o", "true"]]),
                edge("c", "o", "false")
            )
        ).toBe(true);
    });
});

describe("graph changes", () => {
    it("finds cycles", () => {
        expect(hasCycle(graph(flow, [["t", "a"], ["a", "b"]]))).toBe(false);
        expect(hasCycle(graph(flow, [["a", "b"], ["b", "a"]]))).toBe(true);
    });

    it("removes a node together with its connections", () => {
        const result = removeNode(
            graph(flow, [["t", "a"], ["a", "o"], ["t", "b"]]),
            "a"
        );

        expect(result.nodes.map((node) => node.id)).toEqual(["t", "b", "o"]);
        expect(result.edges.map((item) => item.target)).toEqual(["b"]);
    });

    it("creates nodes with their own ID and defaults", () => {
        const first = createNode("ai", { x: 1, y: 2 });
        const second = createNode("ai", { x: 1, y: 2 });

        expect(first.id).not.toBe(second.id);
        expect(first.data).toMatchObject({
            label: "AI Model",
            provider: "openai",
        });
    });

    it("places new nodes near the centre without stacking them", () => {
        const center = { x: 1000, y: 500 };
        let current = graph({});

        for (let i = 0; i < 40; i++) {
            current = {
                ...current,
                nodes: [
                    ...current.nodes,
                    createNode("ai", freePosition(current, center)),
                ],
            };
        }

        const places = current.nodes.map((node) => node.position);

        expect(new Set(places.map(({ x, y }) => `${x},${y}`)).size).toBe(40);

        for (const { x, y } of places) {
            expect(Math.abs(x - center.x)).toBeLessThan(350);
            expect(Math.abs(y - center.y)).toBeLessThan(200);
        }
    });
});

describe("createNextNode", () => {
    it("adds a connected node to the right", () => {
        const before = graph({ a: "trigger" });
        const { node, edge } = createNextNode(before, before.nodes[0], "ai");

        expect(node.position).toEqual({ x: 288, y: 0 });
        expect(edge).toMatchObject({
            source: "a",
            sourceHandle: "out",
            target: node.id,
            targetHandle: "in",
        });
        expect(canConnect({ ...before, nodes: [...before.nodes, node] }, edge)).toBe(true);
    });

    it("uses the free branch of a condition and does not cover nodes", () => {
        const before = graph({ c: "condition" });
        const first = createNextNode(before, before.nodes[0], "ai");
        const second = createNextNode(
            {
                ...before,
                nodes: [...before.nodes, first.node],
                edges: [first.edge],
            },
            before.nodes[0],
            "output"
        );

        expect(first.edge.sourceHandle).toBe("true");
        expect(second.edge.sourceHandle).toBe("false");
        expect(second.node.position).toEqual({ x: 288, y: 112 });
    });
});

describe("duplicateNode", () => {
    it("copies the settings, not the ID, and fits the label limit", () => {
        const before = graph({ a: "transform" });
        before.nodes[0].data = { label: "L".repeat(120), expression: "name" };

        const copy = duplicateNode(before, before.nodes[0]);

        expect(copy.id).not.toBe("a");
        expect(copy.position).toEqual({ x: 0, y: 112 });
        expect(copy.data.expression).toBe("name");
        expect(String(copy.data.label)).toHaveLength(120);
        expect(String(copy.data.label).endsWith(" copy")).toBe(true);
    });
});
