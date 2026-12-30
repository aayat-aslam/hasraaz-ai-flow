import {
    cleanup,
    fireEvent,
    render,
    screen,
} from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";

import { getSubworkflows } from "../../../../api/templateApi";

import type { WorkflowNodeType } from "../../types/workflow";
import NodeConfiguration from "./NodeConfiguration";

vi.mock("../../../../api/templateApi", () => ({
    getSubworkflows: vi.fn(async () => ({
        data: [
            {
                workflow_id: "w", version_id: "v2", name: "Clean text",
                version: 2, published_at: "",
            },
        ],
        current_page: 1, last_page: 1, total: 1,
    })),
}));

afterEach(cleanup);

const show = (type: WorkflowNodeType, data: Record<string, unknown>) => {
    const onChange = vi.fn();

    render(
        <NodeConfiguration
            organizationId="org"
            workflowId="workflow"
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

it("edits the fields of the run form on a manual trigger", () => {
    const fields = [{ name: "text", type: "text", required: true }];
    const onChange = show("trigger", { input_fields: JSON.stringify(fields) });
    const saved = () => JSON.parse(String(onChange.mock.lastCall![0].input_fields));

    fireEvent.click(screen.getByText("Add field"));
    expect(saved()).toEqual([...fields, { name: "", type: "text", required: true }]);

    fireEvent.change(screen.getByLabelText("Name of field 1"), {
        target: { value: "customer name!" },
    });
    expect(saved()[0].name).toBe("customer_name");

    fireEvent.change(screen.getByLabelText("Type of field 1"), {
        target: { value: "image" },
    });
    expect(saved()[0].type).toBe("image");

    fireEvent.click(screen.getByLabelText("Remove field 1"));
    expect(onChange.mock.lastCall![0].input_fields).toBe("");
    cleanup();

    show("trigger", { mode: "webhook" });
    expect(screen.queryByText("Add field")).toBeNull();
});

it("chooses the version that a sub-workflow node runs", async () => {
    const onChange = show("subworkflow", { workflow_version_id: "" });

    await screen.findByText("Clean text — v2");
    // Without the workflow that is being edited, which can't contain itself.
    expect(getSubworkflows).toHaveBeenCalledWith("org", "workflow", 1);

    fireEvent.change(screen.getByLabelText("Published workflow version"), {
        target: { value: "v2" },
    });
    expect(onChange).toHaveBeenCalledWith(
        { workflow_version_id: "v2" },
        "workflow_version_id"
    );
});

it("shows the assistant's tip until the node is configured", () => {
    const data = {
        label: "Http",
        url: "https://a.test",
        method: "GET",
        needs_configuration: true,
        configuration_hint: "Use the price API.",
    };
    const onChange = show("http", data);

    expect(screen.getByText("Use the price API.")).toBeTruthy();

    // Typing keeps the tip, confirming removes it.
    fireEvent.change(screen.getByLabelText("Node Label"), {
        target: { value: "Prices" },
    });
    expect(onChange).toHaveBeenLastCalledWith(
        { ...data, label: "Prices" },
        "label"
    );

    fireEvent.click(screen.getByRole("button", { name: "Mark as configured" }));
    const saved = onChange.mock.lastCall![0];
    expect(saved.needs_configuration).toBe(false);
    expect(saved).not.toHaveProperty("configuration_hint");
});

it("keeps an AI-generated or imported node marked until it is configured", () => {
    const imported = { label: "Http", needs_configuration: true };
    const onChange = show("http", imported);
    const button = () =>
        screen.getByRole<HTMLButtonElement>("button", { name: "Mark as configured" });

    expect(screen.getByText(/must be configured before/)).toBeTruthy();
    expect(button().disabled).toBe(true);

    // What the form shows as chosen is saved along, but the mark stays.
    fireEvent.change(screen.getByLabelText("HTTPS destination"), {
        target: { value: "https://a.test" },
    });
    const typed = { ...imported, method: "GET", url: "https://a.test" };
    expect(onChange).toHaveBeenLastCalledWith(typed, "url");
    cleanup();

    const confirm = show("http", typed);
    fireEvent.click(button());
    expect(confirm).toHaveBeenCalledWith(
        { ...typed, needs_configuration: false },
        "needs_configuration"
    );
    cleanup();

    show("http", { ...typed, needs_configuration: false });
    expect(screen.queryByText(/must be configured before/)).toBeNull();
});

it("fills in the input mapping that is advised", () => {
    const onChange = vi.fn();
    const props = {
        organizationId: "org",
        workflowId: "workflow",
        // Any type shows the advice. This one loads nothing.
        node: { id: "n", type: "delay" as const, position: { x: 0, y: 0 }, data: { label: "Mail" } },
        open: true,
        advice: { short: "", problem: "It has no name.", fix: "Name it.", mapping: '{"text":"$"}' },
        onChange,
        onDelete: vi.fn(),
    };

    const { rerender } = render(<NodeConfiguration {...props} readOnly={false} />);
    fireEvent.click(screen.getByText("Fill in the input mapping"));

    expect(onChange).toHaveBeenCalledExactlyOnceWith(
        { label: "Mail", input_mapping: '{"text":"$"}' },
        "input_mapping"
    );

    rerender(<NodeConfiguration {...props} readOnly />);
    expect(screen.getByText("It has no name.")).toBeTruthy();
    expect(screen.queryByText("Fill in the input mapping")).toBeNull();
});
