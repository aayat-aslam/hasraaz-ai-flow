import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { AxiosError, type AxiosResponse } from "axios";
import { MemoryRouter, useLocation } from "react-router-dom";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

import { workflowApi } from "../../../api/workflowApi";
import type { Workflow } from "../types/workflow";
import RunWorkflow from "./RunWorkflow";

vi.mock("../../../api/workflowApi", () => ({ workflowApi: { run: vi.fn() } }));

const run = vi.mocked(workflowApi.run);

const workflow = (execute = true, version: string | null = "v1"): Workflow => ({
    id: "wf",
    organization_id: "org",
    name: "Test",
    description: null,
    status: "published",
    draft_definition: { nodes: [], edges: [], settings: {} },
    published_version_id: version,
    created_at: "",
    updated_at: "",
    revision: 1,
    can: { update: true, publish: true, delete: true, execute },
});

const refused = (status: number, message: string) =>
    new AxiosError(message, undefined, undefined, undefined, {
        status,
        data: { message },
    } as AxiosResponse);

function Address() {
    return <output>{useLocation().pathname}</output>;
}

const show = (item = workflow()) =>
    render(
        <MemoryRouter>
            <RunWorkflow workflow={item} className="" />
            <Address />
        </MemoryRouter>
    );

const start = (input?: string) => {
    if (input !== undefined) {
        fireEvent.change(screen.getByLabelText("Input data (JSON)"), {
            target: { value: input },
        });
    }

    fireEvent.click(screen.getByText("Start run"));
};

beforeEach(() => {
    // Missing in jsdom.
    HTMLDialogElement.prototype.showModal = function () {
        this.open = true;
    };
});

afterEach(() => {
    cleanup();
    vi.resetAllMocks();
});

it("starts a run with the input and opens its monitor", async () => {
    run.mockResolvedValue({ id: "run-1" });
    show();

    fireEvent.click(screen.getByRole("button", { name: "Run" }));
    start('{"question":"Hi"}');

    await screen.findByText("/executions/run-1/monitor");
    expect(run).toHaveBeenCalledExactlyOnceWith(
        "wf",
        { question: "Hi" },
        expect.stringMatching(/^[0-9a-f-]{36}$/),
        "org"
    );
});

it("is only for roles that may run, and needs a published version", () => {
    show(workflow(false));
    expect(screen.queryByText("Run")).toBeNull();
    cleanup();

    show(workflow(true, null));
    expect(screen.getByText("Run").closest("button")!.disabled).toBe(true);
});

it.each(["[1]", "null", "5", "{oops"])("refuses the input %s", (input) => {
    show();
    start(input);

    expect(screen.getByRole("alert", { hidden: true }).textContent).toContain(
        "must be a JSON object"
    );
    expect(run).not.toHaveBeenCalled();
});

it("repeats the key only while there was no answer", async () => {
    run.mockRejectedValueOnce(new AxiosError("Network Error"))
        .mockRejectedValueOnce(
            refused(402, "An active subscription is required.")
        )
        .mockResolvedValue({ id: "run-1" });
    show();

    start();
    await screen.findByText(/Unable to start the workflow/);
    start();
    await screen.findByText(/An active subscription is required/);
    expect(screen.getByText("View plans").getAttribute("href")).toBe(
        "/pricing"
    );
    start();
    await screen.findByText("/executions/run-1/monitor");

    const keys = run.mock.calls.map((call) => call[2]);
    expect(keys[1]).toBe(keys[0]);
    expect(keys[2]).not.toBe(keys[0]);
});

it("explains a workflow that has another trigger", async () => {
    run.mockRejectedValue(refused(409, "Workflow trigger type"));
    show();
    start();

    await screen.findByText(/started by its webhook or schedule/);
});
