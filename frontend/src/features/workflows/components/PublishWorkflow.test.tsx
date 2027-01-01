import { act, cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

import AppDialog from "../../../components/AppDialog";
import type { Workflow } from "../types/workflow";
import PublishWorkflow from "./PublishWorkflow";

const onPublish = vi.fn();

function open(changes: Partial<Workflow> = {}, mode = "manual") {
    const workflow = {
        id: "wf",
        name: "Order mails",
        published_version_id: null,
        draft_definition: {
            nodes: [{ id: "t", type: "trigger", position: { x: 0, y: 0 }, data: { mode } }],
            edges: [],
            settings: {},
        },
        ...changes,
    } as unknown as Workflow;

    render(
        <MemoryRouter>
            <PublishWorkflow
                workflow={workflow}
                publishing={false}
                className=""
                onPublish={onPublish}
            />
            <AppDialog />
        </MemoryRouter>
    );
    fireEvent.click(screen.getByText("Publish"));
}

beforeEach(() => {
    // Missing in jsdom.
    HTMLDialogElement.prototype.showModal = function () {
        this.open = true;
    };
    HTMLDialogElement.prototype.close = function () {
        this.open = false;
    };
});

afterEach(() => {
    cleanup();
    vi.resetAllMocks();
});

it("publishes only after it is confirmed", async () => {
    open();

    expect(screen.getByRole("dialog", { name: "Publish this workflow?" })).toBeTruthy();
    expect(screen.getByText("Order mails")).toBeTruthy();
    expect(onPublish).not.toHaveBeenCalled();

    fireEvent.click(screen.getByText("Publish now"));

    await waitFor(() => expect(onPublish).toHaveBeenCalledOnce());
    expect(screen.queryByRole("dialog")).toBeNull();
});

it("closes without publishing", async () => {
    open();
    fireEvent.click(screen.getByText("Cancel"));
    expect(screen.queryByRole("dialog")).toBeNull();

    await act(async () => {});
    expect(onPublish).not.toHaveBeenCalled();
});

it("names the version that is replaced", () => {
    open({
        published_version_id: "v5",
        published_version: { version: 5 } as Workflow["published_version"],
    });

    expect(screen.getByText(/instead of version 5/)).toBeTruthy();
    expect(screen.queryByText(/Triggers page/)).toBeNull();
});

it.each(["webhook", "schedule"])("reminds of the %s trigger", (mode) => {
    open({ published_version_id: "v5" }, mode);

    expect(screen.getByText(/instead of the published version/)).toBeTruthy();
    expect(screen.getByText(/Triggers page/)).toBeTruthy();
});
