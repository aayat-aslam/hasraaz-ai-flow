import { cleanup, render } from "@testing-library/react";
import { ReactFlowProvider, type NodeProps } from "@xyflow/react";
import { afterEach, expect, it } from "vitest";

import type { WorkflowNodeType } from "../../types/workflow";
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
