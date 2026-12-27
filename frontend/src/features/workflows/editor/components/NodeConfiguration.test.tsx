import {
    cleanup,
    fireEvent,
    render,
    screen,
} from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";

import type { WorkflowNodeType } from "../../types/workflow";
import NodeConfiguration from "./NodeConfiguration";

afterEach(cleanup);

const show = (type: WorkflowNodeType, data: Record<string, unknown>) => {
    const onChange = vi.fn();

    render(
        <NodeConfiguration
            organizationId="org"
            node={{ id: "n", type, position: { x: 0, y: 0 }, data }}
            open
            readOnly={false}
            onChange={onChange}
            onDelete={vi.fn()}
        />
    );

    return onChange;
};

const boxes: [WorkflowNodeType, string, string, RegExp][] = [
    ["condition", "field", "Input Field", /^Required\./],
    ["transform", "expression", "Transformation Expression", /^Required\./],
    ["output", "field", "Output Field", /^Optional\./],
];

it.each(boxes)("shows an invalid path on a %s node", (type, key, label) => {
    show(type, { [key]: "test contains" });

    const box = screen.getByLabelText(label);
    const error = screen.getByRole("alert");

    expect(error.textContent).toContain("Enter a field path");
    expect(box.getAttribute("aria-invalid")).toBe("true");
    expect(box.getAttribute("aria-describedby")).toContain(error.id);
});

it.each(boxes)(
    "explains the box without an error on a %s node",
    (type, key, label, hint) => {
        show(type, { [key]: "" });

        expect(screen.queryByRole("alert")).toBeNull();
        expect(screen.getByText(hint)).toBeTruthy();

        cleanup();
        show(type, { [key]: "customer.name" });

        expect(screen.queryByRole("alert")).toBeNull();
        expect(
            screen.getByLabelText(label).getAttribute("aria-invalid")
        ).toBe("false");
    }
);

it("still passes on what was typed, naming the field for undo", () => {
    const onChange = show("transform", { label: "T", expression: "" });

    fireEvent.change(screen.getByLabelText("Transformation Expression"), {
        target: { value: "bad path" },
    });

    expect(onChange).toHaveBeenCalledWith(
        { label: "T", expression: "bad path" },
        "expression"
    );
});
