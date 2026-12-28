import { describe, expect, it } from "vitest";

import {
    canConnect,
    createNextNode,
    createNode,
    duplicateNode,
    freePosition,
    hasCycle,
    removeNode,
    updateNodeData,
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

    it("only allows the current branches of a switch", () => {
        const before = graph({ s: "switch", o: "output" });
        before.nodes[0].data = { cases_json: '[{"id":"new","value":1}]' };

        const allowed = (handle?: string) =>
            canConnect(before, edge("s", "o", handle));

        expect(allowed("case-new")).toBe(true);
        expect(allowed("default")).toBe(true);
        expect(allowed("case-old")).toBe(false);
        expect(allowed()).toBe(false);
    });

    it("rejects a branch on a node with one output", () => {
        expect(canConnect(graph(flow), edge("t", "a", "true"))).toBe(false);
    });

    it("rejects a loop through a switch", () => {
        const nodes = { s: "switch", a: "transform" } as const;

        expect(
            canConnect(graph(nodes, [["a", "s"]]), edge("s", "a", "default"))
        ).toBe(false);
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
        expect(second.node.position).toEqual({ x: 288, y: 160 });
    });
});

it("adds the next node to a switch's first free branch", () => {
    const before = graph({ s: "switch" });
    before.nodes[0].data = {
        cases_json: '[{"id":"a","value":1},{"id":"b","value":2}]',
    };

    const used: (string | null | undefined)[] = [];

    for (let index = 0; index < 4; index++) {
        const { node, edge } = createNextNode(before, before.nodes[0], "output");
        before.nodes.push(node);
        before.edges.push(edge);
        used.push(edge.sourceHandle);
    }

    expect(used).toEqual(["case-a", "case-b", "default", "case-a"]);
});

describe("duplicateNode", () => {
    it("copies the settings, not the ID, and fits the label limit", () => {
        const before = graph({ a: "transform" });
        before.nodes[0].data = { label: "L".repeat(120), expression: "name" };

        const copy = duplicateNode(before, before.nodes[0]);

        expect(copy.id).not.toBe("a");
        expect(copy.position).toEqual({ x: 0, y: 160 });
        expect(copy.data.expression).toBe("name");
        expect(String(copy.data.label)).toHaveLength(120);
        expect(String(copy.data.label).endsWith(" copy")).toBe(true);
    });
});

describe("updateNodeData on a switch", () => {
    const cases = (...ids: string[]) => ({
        cases_json: JSON.stringify(ids.map((id) => ({ id, value: id }))),
    });

    const before = graph(
        { s: "switch", x: "output", y: "output", z: "output" },
        [
            ["s", "x", "case-a"],
            ["s", "y", "case-b"],
            ["s", "z", "default"],
        ]
    );

    const handles = (data: Record<string, unknown>, previous?: string[]) =>
        updateNodeData(before, "s", data, previous).edges.map(
            (edge) => `${edge.target}:${edge.sourceHandle}`
        );

    it("moves the connection of a renamed case", () => {
        expect(handles(cases("paid", "b"), ["a", "b"])).toEqual([
            "x:case-paid",
            "y:case-b",
            "z:default",
        ]);
    });

    it.each([
        ["removed", cases("b")],
        ["replaced by a case at another place", cases("b", "c")],
    ])("removes the connection of a case that was %s", (_, data) => {
        expect(handles(data, ["a", "b"])).toEqual(["y:case-b", "z:default"]);
    });

    it("keeps connections when cases swap places or are added", () => {
        const all = ["x:case-a", "y:case-b", "z:default"];

        expect(handles(cases("b", "a"), ["a", "b"])).toEqual(all);
        expect(handles(cases("a", "b", "c"), ["a", "b"])).toEqual(all);
    });

    it.each(["", "[", "[]", '[{"id":"","value":1}]'])(
        "keeps everything while the cases read %j",
        (cases_json) => {
            const next = updateNodeData(before, "s", { cases_json }, [
                "a",
                "b",
            ]);

            expect(next.edges).toBe(before.edges);
            expect(next.nodes[0].data).toEqual({ cases_json });
        }
    );

    it("leaves other nodes and their connections alone", () => {
        const other = graph({ t: "trigger", o: "output" }, [["t", "o"]]);

        expect(updateNodeData(other, "t", { mode: "webhook" }).edges).toBe(
            other.edges
        );
    });
});
