import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";

import type { WorkflowNodeType } from "../../types/workflow";
import NodeActions from "./NodeActions";

afterEach(cleanup);

const show = (type: WorkflowNodeType) => {
    const actions = {
        onAddNext: vi.fn(),
        onDuplicate: vi.fn(),
        onDelete: vi.fn(),
    };
    render(<NodeActions type={type} {...actions} />);

    return actions;
};

it("adds the chosen node next", () => {
    const { onAddNext } = show("ai");

    fireEvent.click(screen.getByText("Add next"));
    expect(screen.queryByLabelText("Add Trigger next")).toBeNull();
    fireEvent.click(screen.getByLabelText("Add Condition next"));

    expect(onAddNext).toHaveBeenCalledWith("condition");
});

it("can go back without adding", () => {
    const { onAddNext } = show("ai");

    fireEvent.click(screen.getByText("Add next"));
    fireEvent.click(screen.getByLabelText("Cancel adding"));

    expect(screen.getByText("Add next")).toBeTruthy();
    expect(onAddNext).not.toHaveBeenCalled();
});

it("offers only what fits the node", () => {
    show("trigger");
    expect(screen.queryByLabelText("Duplicate node")).toBeNull();
    cleanup();

    const { onDuplicate, onDelete } = show("output");
    expect(screen.queryByText("Add next")).toBeNull();
    fireEvent.click(screen.getByLabelText("Duplicate node"));
    fireEvent.click(screen.getByLabelText("Delete node"));
    expect(onDuplicate).toHaveBeenCalledOnce();
    expect(onDelete).toHaveBeenCalledOnce();
});
