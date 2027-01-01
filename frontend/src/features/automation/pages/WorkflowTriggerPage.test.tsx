import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import { AxiosError, type AxiosResponse } from "axios";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import { triggerApi } from "../../../api/triggerApi";
import { workflowApi } from "../../../api/workflowApi";
import { askUser } from "../../../utils/dialog";
import { useAuthStore } from "../../auth/authStore";
import type { Workflow, WorkflowDefinition } from "../../workflows/types/workflow";
import type { WorkflowTrigger } from "../types/trigger";
import WorkflowTriggerPage from "./WorkflowTriggerPage";

vi.mock("../../../utils/dialog", () => ({ askUser: vi.fn() }));

vi.mock("../../../api/triggerApi", () => ({
    triggerApi: { get: vi.fn(), configure: vi.fn(), disable: vi.fn() },
}));

vi.mock("../../../api/workflowApi", () => ({
    workflowApi: { get: vi.fn() },
}));

const definition = (data: Record<string, unknown>): WorkflowDefinition => ({
    nodes: [{ id: "t", type: "trigger", position: { x: 0, y: 0 }, data }],
    edges: [],
    settings: {},
});

const workflow = (
    published: Record<string, unknown> | null,
    draft = published ?? {}
) =>
    ({
        id: "wf",
        name: "Orders",
        status: published ? "published" : "draft",
        draft_definition: definition(draft),
        published_version: published && {
            version: 2,
            definition: definition(published),
        },
    }) as Workflow;

const trigger = (changes: Partial<WorkflowTrigger> = {}): WorkflowTrigger => ({
    id: "tr",
    kind: "webhook",
    enabled: true,
    version_id: "v",
    requires_reconfiguration: false,
    cron_expression: null,
    next_run_at: null,
    last_run_at: null,
    last_error: null,
    webhook_path: "/api/v1/webhooks/workflows/tr",
    ...changes,
});

const signIn = (...permissions: string[]) =>
    useAuthStore.setState({
        user: {
            id: 1,
            name: "Ann",
            email: "ann@example.com",
            theme: "light",
            current_organization_id: "org",
            organizations: [
                { id: "org", name: "Org", slug: "org", role: "", permissions },
            ],
        },
    });

function show(loaded: Workflow, current: WorkflowTrigger | null = null) {
    vi.mocked(workflowApi.get).mockResolvedValue(loaded);
    vi.mocked(triggerApi.get).mockResolvedValue(current);

    render(
        <MemoryRouter initialEntries={["/workflows/wf/triggers"]}>
            <Routes>
                <Route
                    path="/workflows/:id/triggers"
                    element={<WorkflowTriggerPage />}
                />
            </Routes>
        </MemoryRouter>
    );
}

const button = (name: string) => screen.findByRole("button", { name });

beforeEach(() => {
    vi.resetAllMocks();
    vi.mocked(askUser).mockResolvedValue(true);
    signIn("workflows.view", "workflows.update", "workflows.execute");
});

afterEach(cleanup);

describe("WorkflowTriggerPage", () => {
    it("sends the schedule of the published trigger node", async () => {
        vi.mocked(triggerApi.configure).mockResolvedValue({
            data: trigger({ kind: "schedule", cron_expression: "0 9 * * 1" }),
            secret: null,
        });

        show(workflow({ mode: "schedule", cron: " 0 9 * * 1 " }));

        fireEvent.click(await button("Enable schedule"));

        await screen.findByText("Enabled");

        expect(triggerApi.configure).toHaveBeenCalledWith("wf", "org", {
            kind: "schedule",
            cron_expression: "0 9 * * 1",
        });
    });

    it("asks to check again when the trigger was published differently meanwhile", async () => {
        show(workflow({ mode: "schedule", cron: "0 9 * * 1" }));

        const enable = await button("Enable schedule");

        vi.mocked(workflowApi.get).mockResolvedValue(
            workflow({ mode: "schedule", cron: "0 1 * * *" })
        );

        fireEvent.click(enable);

        expect((await screen.findByRole("alert")).textContent).toContain(
            "has changed"
        );
        expect(screen.getByText("0 1 * * *")).toBeTruthy();
        expect(triggerApi.configure).not.toHaveBeenCalled();
    });

    it("shows the full address and the secret of a new webhook", async () => {
        vi.mocked(triggerApi.configure).mockResolvedValue({
            data: trigger(),
            secret: "s3cret",
        });

        show(workflow({ mode: "webhook" }));

        fireEvent.click(await button("Enable webhook"));

        await screen.findByText("s3cret");
        expect(
            screen.getByText(/^https?:\/\/\S+\/api\/v1\/webhooks\/workflows\/tr$/)
        ).toBeTruthy();

        fireEvent.click(await button("Hide secret"));
        expect(screen.queryByText("s3cret")).toBeNull();
    });

    it("keeps the secret when a new one is not confirmed", async () => {
        vi.mocked(askUser).mockResolvedValue(false);
        show(workflow({ mode: "webhook" }), trigger());

        fireEvent.click(await button("Create new secret"));
        await act(async () => {});

        expect(askUser).toHaveBeenCalledOnce();
        expect(triggerApi.configure).not.toHaveBeenCalled();
    });

    it("shows the reason the API gives", async () => {
        vi.mocked(triggerApi.configure).mockRejectedValue(
            new AxiosError("failed", undefined, undefined, undefined, {
                status: 422,
                data: { message: "A valid five-field UTC cron expression is required." },
            } as AxiosResponse)
        );

        show(workflow({ mode: "schedule", cron: "soon" }));

        fireEvent.click(await button("Enable schedule"));

        expect((await screen.findByRole("alert")).textContent).toBe(
            "A valid five-field UTC cron expression is required."
        );
    });

    it.each([
        ["a manual trigger", workflow({}), /started by hand/],
        ["no published version", workflow(null), /then publish the workflow/],
    ])("can't be enabled with %s", async (_, loaded, text) => {
        show(loaded);

        await screen.findByText(text);
        expect(screen.queryByRole("button")).toBeNull();
    });

    it("tells when the draft has another trigger", async () => {
        show(
            workflow(
                { mode: "schedule", cron: "0 9 * * 1" },
                { mode: "schedule", cron: "0 1 * * *" }
            )
        );

        await screen.findByText(/node in your draft is different/);
    });

    it.each([
        ["published again", { requires_reconfiguration: true }],
        ["on another schedule", { cron_expression: "0 1 * * *" }],
    ])("asks for an update when %s", async (_, changes) => {
        show(
            workflow({ mode: "schedule", cron: "0 9 * * 1" }),
            trigger({
                kind: "schedule",
                cron_expression: "0 9 * * 1",
                ...changes,
            })
        );

        await screen.findByText("Needs update");
        await button("Update trigger");
    });

    it("tells why the last run was skipped", async () => {
        show(
            workflow({ mode: "schedule", cron: "0 9 * * 1" }),
            trigger({
                kind: "schedule",
                cron_expression: "0 9 * * 1",
                last_error: "execution_limit_reached",
            })
        );

        await screen.findByText(/skipped.*used all runs of this month/);
        expect(screen.queryByText(/switched off/)).toBeNull();
    });

    it("offers no changes without permission", async () => {
        signIn("workflows.view");
        show(workflow({ mode: "webhook" }), trigger());

        await screen.findByText(/need permission/);
        expect(screen.queryByRole("button", { name: "Disable" })).toBeNull();
        expect(
            screen.queryByRole("button", { name: "Create new secret" })
        ).toBeNull();
    });
});
