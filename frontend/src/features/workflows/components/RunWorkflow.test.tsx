import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { AxiosError, type AxiosResponse } from "axios";
import { MemoryRouter, useLocation } from "react-router-dom";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

import { workflowApi } from "../../../api/workflowApi";
import type {
    Workflow,
    WorkflowDefinition,
    WorkflowNode,
    WorkflowNodeType,
} from "../types/workflow";
import type { InputField } from "../utils/inputFields";
import RunWorkflow from "./RunWorkflow";

vi.mock("../../../api/workflowApi", () => ({
    workflowApi: { run: vi.fn(), get: vi.fn(), uploadImage: vi.fn() },
}));
vi.mock("../../../utils/shrinkImage", () => ({
    shrinkImage: vi.fn(async (file: File) => file),
}));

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

const publish = (definition: Partial<WorkflowDefinition>) =>
    vi.mocked(workflowApi.get).mockResolvedValue({
        ...workflow(),
        published_version: {
            id: "v1", workflow_id: "wf", version: 1, checksum: "",
            published_at: "",
            definition: { nodes: [], edges: [], settings: {}, ...definition },
        },
    });

const node = (
    id: string,
    type: WorkflowNodeType,
    data: Record<string, unknown> = {}
): WorkflowNode => ({ id, type, position: { x: 0, y: 0 }, data });

const withFields = (...fields: InputField[]) =>
    publish({
        nodes: [node("t", "trigger", { input_fields: JSON.stringify(fields) })],
    });

const openDialog = async () => {
    fireEvent.click(screen.getByRole("button", { name: "Run" }));
    await waitFor(() => expect(screen.queryByText("Loading the form...")).toBeNull());
};

const type = (label: string, value: string) =>
    fireEvent.change(screen.getByLabelText(label), { target: { value } });

const choose = (label: string, file: File) =>
    fireEvent.change(screen.getByLabelText(label), { target: { files: [file] } });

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
    // jsdom can't read files.
    File.prototype.text ??= function () {
        return new Promise((resolve) => {
            const reader = new FileReader();
            reader.onload = () => resolve(String(reader.result));
            reader.readAsText(this);
        });
    };
    URL.createObjectURL = () => "blob:photo";
    URL.revokeObjectURL = () => {};
    publish({});
});

afterEach(() => {
    cleanup();
    vi.resetAllMocks();
});

it("starts a run with the input and opens its monitor", async () => {
    run.mockResolvedValue({ id: "run-1" });
    show();
    await openDialog();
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

it.each(["[1]", "null", "5", "{oops"])("refuses the input %s", async (input) => {
    show();
    await openDialog();
    start(input);

    expect((await screen.findByRole("alert")).textContent).toContain(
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
    await openDialog();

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
    await openDialog();
    start();

    await screen.findByText(/started by its webhook or schedule/);
});

it("shows a field of the right kind for everything the trigger asks for", async () => {
    run.mockResolvedValue({ id: "run-1" });
    withFields(
        { name: "customer_name", type: "text", required: true },
        { name: "message", type: "long_text" },
        { name: "total", type: "number" },
        { name: "urgent", type: "yes_no" },
        { name: "team", type: "choice", options: "sales, support" },
        { name: "day", type: "date" },
        { name: "empty_number", type: "number" },
        { name: "list", type: "text_file" }
    );
    show();
    await openDialog();

    expect(screen.queryByLabelText("Input data (JSON)")).toBeNull();
    expect(screen.getByLabelText<HTMLInputElement>("Customer name").required).toBe(true);
    expect(screen.getByLabelText<HTMLInputElement>("Day").type).toBe("date");

    type("Customer name", "Sara");
    type("Total", "12.5");
    fireEvent.click(screen.getByLabelText("Urgent"));
    type("Team", "support");
    choose("List", new File(["a,b"], "list.csv", { type: "text/csv" }));
    start();

    await screen.findByText("/executions/run-1/monitor");
    expect(run.mock.calls[0][1]).toEqual({
        customer_name: "Sara", message: "", total: 12.5, urgent: true,
        team: "support", day: "", empty_number: null, list: "a,b",
    });
});

it("uploads an image once, and keeps the key when trying again", async () => {
    const image = { file: "x.jpg", name: "cat.png", type: "image/jpeg" };
    vi.mocked(workflowApi.uploadImage).mockResolvedValue(image);
    run.mockRejectedValueOnce(new AxiosError("Network Error"))
        .mockResolvedValue({ id: "run-1" });
    // Not required, as jsdom doesn't count a file set by a test as chosen.
    withFields({ name: "photo", type: "image" });
    show();
    await openDialog();

    choose("Photo", new File(["x"], "cat.png", { type: "image/png" }));
    expect(screen.getByAltText("Preview of cat.png")).toBeTruthy();

    start();
    await screen.findByText(/Unable to start the workflow/);
    start();
    await screen.findByText("/executions/run-1/monitor");

    expect(workflowApi.uploadImage).toHaveBeenCalledOnce();
    expect(run.mock.calls[1]).toEqual(run.mock.calls[0]);
    expect(run.mock.calls[0][1]).toEqual({ photo: image });
});

it("does not start with a file that can't be used", async () => {
    vi.mocked(workflowApi.uploadImage).mockRejectedValue(
        refused(422, "The image must not be larger than 2 MB.")
    );
    withFields({ name: "photo", type: "image" }, { name: "list", type: "text_file" });
    show();
    await openDialog();

    choose("Photo", new File(["x"], "cat.png"));
    start();
    await screen.findByText("The image must not be larger than 2 MB.");

    vi.mocked(workflowApi.uploadImage).mockResolvedValue({});
    choose("List", new File(["x".repeat(51 * 1024)], "list.txt"));
    start();
    await screen.findByText("The file for List must not be larger than 50 KB.");
    expect(run).not.toHaveBeenCalled();
});

it("finds the fields of a workflow that has no form yet", async () => {
    run.mockResolvedValue({ id: "run-1" });
    publish({
        nodes: [
            node("t", "trigger", { mode: "manual" }),
            node("c", "condition", { field: "text", operator: "contains", value: "sara", rules_json: null }),
            node("a", "ai", { input_mapping: '{"text":"text"}', output_mapping: '{"summary":"$"}' }),
            node("o", "output", { field: "summary" }),
        ],
        edges: [
            { id: "1", source: "t", target: "c" },
            { id: "2", source: "c", target: "a", sourceHandle: "true" },
            { id: "3", source: "a", target: "o" },
        ],
    });
    show();
    await openDialog();

    expect(screen.getAllByRole("textbox")).toHaveLength(1);
    type("Text", "Hello");
    start();
    await screen.findByText("/executions/run-1/monitor");
    expect(run.mock.calls[0][1]).toEqual({ text: "Hello" });
});

it("still takes JSON, also when the form can't be loaded", async () => {
    withFields({ name: "text", type: "text" });
    show();
    await openDialog();
    fireEvent.click(screen.getByText("Enter JSON instead"));
    expect(screen.getByLabelText("Input data (JSON)")).toBeTruthy();
    fireEvent.click(screen.getByText("Use the form"));
    expect(screen.getByLabelText("Text")).toBeTruthy();
    cleanup();

    vi.mocked(workflowApi.get).mockRejectedValue(new AxiosError("Network Error"));
    show();
    await openDialog();
    expect(screen.getByLabelText("Input data (JSON)")).toBeTruthy();
});

it("forgets a chosen file when the dialog is opened again", async () => {
    run.mockResolvedValue({ id: "run-1" });
    withFields({ name: "list", type: "text_file" }, { name: "text", type: "text" });
    show();
    await openDialog();
    choose("List", new File(["old"], "list.txt"));
    type("Text", "Hi");

    await openDialog();
    start();
    await screen.findByText("/executions/run-1/monitor");
    expect(run.mock.calls[0][1]).toEqual({ list: "", text: "Hi" });
});

it("marks every field and sends lists and nested values", async () => {
    run.mockResolvedValue({ id: "run-1" });
    publish({
        nodes: [
            node("t", "trigger"),
            node("a", "connector", {
                label: "Contact",
                connector_action: "hubspot.create_contact",
                input_mapping: '{"email":"customer.mail","phone":"customer.phone"}',
            }),
            node("l", "loop", { collection_field: "orders", item_field: "id" }),
        ],
        edges: [
            { id: "1", source: "t", target: "a" },
            { id: "2", source: "t", target: "l" },
        ],
    });
    show();
    await openDialog();

    expect(screen.getAllByText("Required")).toHaveLength(2);
    expect(screen.getAllByText("Optional")).toHaveLength(1);
    expect(screen.getAllByText("Used by “Contact”.")).toHaveLength(2);

    type("Customer mail", "ann@example.com");
    type("Orders", "5");
    start();
    expect((await screen.findByRole("alert")).textContent).toContain(
        'Orders must be a JSON list, such as [{"id":"..."}].'
    );
    expect(run).not.toHaveBeenCalled();

    type("Orders", '[{"id":1}]');
    start();
    await screen.findByText("/executions/run-1/monitor");
    expect(run.mock.calls[0][1]).toEqual({
        customer: { mail: "ann@example.com", phone: "" },
        orders: [{ id: 1 }],
    });
});

it("says when a workflow needs no input, and still takes JSON", async () => {
    run.mockResolvedValue({ id: "run-1" });
    publish({
        nodes: [
            node("t", "trigger"),
            node("a", "connector", { connector_action: "airtable.list_records" }),
        ],
        edges: [{ id: "1", source: "t", target: "a" }],
    });
    show();
    await openDialog();

    expect(screen.getByText(/needs no input/)).toBeTruthy();
    fireEvent.click(screen.getByText("Enter JSON instead"));
    expect(screen.getByLabelText("Input data (JSON)")).toBeTruthy();
    fireEvent.click(screen.getByText("Use the form"));
    start();
    await screen.findByText("/executions/run-1/monitor");
    expect(run.mock.calls[0][1]).toEqual({});
});
