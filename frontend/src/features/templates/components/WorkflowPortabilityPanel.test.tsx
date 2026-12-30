import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { AxiosError } from "axios";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

import { importWorkflow } from "../../../api/templateApi";
import WorkflowPortabilityPanel from "./WorkflowPortabilityPanel";

vi.mock("../../../api/templateApi", () => ({
    exportWorkflow: vi.fn(),
    importWorkflow: vi.fn(),
}));

const send = vi.mocked(importWorkflow);

const file = (content: unknown) => {
    const text = JSON.stringify(content);

    return Object.assign(new File([text], "a.json"), { text: async () => text });
};

const valid = {
    format: "hasraaz.workflow",
    format_version: 1,
    checksum: "a".repeat(64),
    definition: { nodes: [], edges: [] },
};

const show = (rights = { canImport: true, canExport: true }) => {
    const onImported = vi.fn();
    const { container } = render(
        <WorkflowPortabilityPanel
            organizationId="org"
            workflowId="w"
            onImported={onImported}
            {...rights}
        />
    );

    return {
        onImported,
        container,
        choose: (content: unknown) =>
            fireEvent.change(container.querySelector("input[type=file]")!, {
                target: { files: [file(content)] },
            }),
    };
};

beforeEach(() => send.mockReset());
afterEach(cleanup);

it("shows only what the role may do", () => {
    show({ canImport: false, canExport: true });
    expect(screen.queryByText("Import JSON")).toBeNull();
    expect(screen.getByText("Export JSON")).toBeTruthy();
    cleanup();

    expect(
        show({ canImport: false, canExport: false }).container.innerHTML
    ).toBe("");
});

it("refuses another file", async () => {
    show().choose({ nodes: [], edges: [] });

    expect((await screen.findByRole("alert")).textContent).toContain("Invalid");
    expect(screen.queryByText("Create draft")).toBeNull();
});

it("says that a name is taken and imports under another one", async () => {
    const taken = "The name has already been taken.";
    send.mockRejectedValueOnce(
        new AxiosError("", "", undefined, undefined, {
            status: 422,
            data: { message: taken },
        } as never)
    );
    send.mockResolvedValueOnce({ workflow_id: "new", replayed: false });

    const { choose, onImported } = show();
    choose(valid);
    fireEvent.click(await screen.findByText("Create draft"));
    expect((await screen.findByRole("alert")).textContent).toBe(taken);

    fireEvent.change(screen.getByLabelText("Name of the new workflow"), {
        target: { value: "Other" },
    });
    fireEvent.click(screen.getByText("Create draft"));
    await waitFor(() => expect(onImported).toHaveBeenCalledWith("new"));

    // Another name is another request.
    expect(send.mock.calls[1][1]).toBe("Other");
    expect(send.mock.calls[1][3]).not.toBe(send.mock.calls[0][3]);
});
