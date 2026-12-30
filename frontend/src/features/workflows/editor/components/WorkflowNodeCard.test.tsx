import { cleanup, render } from "@testing-library/react";
import { ReactFlowProvider, type NodeProps } from "@xyflow/react";
import { afterEach, expect, it } from "vitest";

import type { WorkflowNodeType } from "../../types/workflow";
import { NODE_REGISTRY } from "../utils/graph";
import WorkflowNodeCard, { type CanvasNode } from "./WorkflowNodeCard";

afterEach(cleanup);

const card = (type: WorkflowNodeType, data: Record<string, unknown>) => (
    <ReactFlowProvider>
        <WorkflowNodeCard
            {...({ id: "n", type, data } as unknown as NodeProps<CanvasNode>)}
        />
    </ReactFlowProvider>
);

const logo = (container: HTMLElement) =>
    container.querySelector("img")?.getAttribute("src");

it("changes the logo of an AI node with its provider", () => {
    const { container, rerender } = render(card("ai", { provider: "openai" }));
    const seen = new Set([logo(container)]);

    for (const provider of ["anthropic", "gemini"]) {
        rerender(card("ai", { provider }));
        seen.add(logo(container));
    }

    expect(seen.size).toBe(3);
    expect(seen.has(undefined)).toBe(false);
});

it("keeps the standard icon without a known provider", () => {
    for (const node of [
        card("ai", {}),
        card("ai", { provider: "other" }),
        card("transform", { provider: "openai" }),
    ]) {
        const { container } = render(node);
        expect(logo(container)).toBeUndefined();
        expect(container.querySelector("svg")).toBeTruthy();
    }
});

it("shows the logic of a condition before it is connected", () => {
    const { container } = render(
        card("condition", { field: "message", operator: "contains", value: "xyz" })
    );

    expect(container.textContent).toContain('If message contains "xyz"');
    expect(container.textContent).toContain("thennot connected");
    expect(container.textContent).toContain("elsenot connected");
});

const outputs = (container: HTMLElement) =>
    [...container.querySelectorAll(".react-flow__handle.source")].map(
        (handle) => handle.getAttribute("data-handleid")
    );

it.each(Object.keys(NODE_REGISTRY) as WorkflowNodeType[])(
    "shows an icon and the right connection points for a new %s node",
    (type) => {
        const { container } = render(card(type, NODE_REGISTRY[type].defaults));

        expect(container.querySelector("svg, img")).toBeTruthy();
        expect(outputs(container)).toEqual(
            {
                condition: ["true", "false"],
                switch: ["case-first", "case-second", "default"],
                output: [] as string[],
            }[type as string] ?? ["out"]
        );
    }
);

it("updates the switch branches with its cases", () => {
    const cases = (...ids: string[]) => ({
        switch_field: "kind",
        cases_json: JSON.stringify(ids.map((id) => ({ id, value: `V-${id}` }))),
    });
    const { container, rerender } = render(card("switch", cases("a")));

    rerender(card("switch", cases("a", "b")));

    expect(outputs(container)).toEqual(["case-a", "case-b", "default"]);
    expect(container.textContent).toContain("V-b");
});

it("shows a warning about its input once its settings are complete", () => {
    const warned = (data: Record<string, unknown>) =>
        render(card("transform", { ...data, input_warning: "Map it" })).container
            .textContent;

    expect(warned({ expression: "$" })).toContain("Map it");
    expect(warned({})).not.toContain("Map it");
});
