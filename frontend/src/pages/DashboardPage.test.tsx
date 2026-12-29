import { act, cleanup, render, screen } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import { getBillingSummary } from "../api/billingApi";
import { monitoringApi } from "../api/monitoringApi";
import { useAuthStore } from "../features/auth/authStore";
import type { BillingSummary } from "../features/billing/types";
import type {
    ExecutionListItem,
    Incident,
    MonitoringDashboard,
} from "../features/monitoring/types/monitoring";
import DashboardPage from "./DashboardPage";

vi.mock("../api/monitoringApi", () => ({
    monitoringApi: { dashboard: vi.fn(), executions: vi.fn() },
}));

vi.mock("../api/billingApi", () => ({ getBillingSummary: vi.fn() }));

vi.mock("../services/monitoringEcho", () => ({
    createMonitoringEcho: () => null,
}));

const dashboard = (
    changes: Partial<MonitoringDashboard> = {}
): MonitoringDashboard => ({
    period: { days: 7, from: "", to: "" },
    summary: {
        total: 10, succeeded: 6, failed: 2, cancelled: 2,
        success_rate: 75, average_seconds: 95,
    },
    active: { queued: 0, running: 1 },
    daily: [
        { date: "2026-12-28", total: 10, succeeded: 6, failed: 2, cancelled: 2 },
    ],
    failing_workflows: [],
    incidents: { open: 0, latest: [] },
    ...changes,
});

const run = (id: number): ExecutionListItem => ({
    id: `run-${id}`, workflow_name: `Flow ${id}`, trigger_type: "manual",
    status: "succeeded", started_at: null, finished_at: null,
    created_at: "2026-12-28T10:00:00Z",
});

const incident = (id: number): Incident => ({
    id: `i-${id}`, type: "workflow_failed", severity: "error",
    message: "Failed.", workflow_id: "w", workflow_name: `Broken ${id}`,
    last_execution_id: null, occurrences: 1,
    first_seen_at: "2026-12-28T10:00:00Z", last_seen_at: "2026-12-28T10:00:00Z",
});

const billing: BillingSummary = {
    entitlement_status: "active",
    trial_ends_at: "2027-01-01T00:00:00Z",
    plan: {
        code: "starter", name: "Starter", execution_limit: 2000,
        ai_token_limit: 2_000_000, ai_cost_limit_micros: 15_000_000,
    },
    subscription: {
        id: "s", plan_code: "starter", provider: "razorpay", status: "active",
        paid_until: "2027-01-28T00:00:00Z", cancel_state: "none",
        checkout_url: null,
    },
    usage: {
        period_start: "2026-12-01", period_end: "2027-01-01",
        execution_count: 500, ai_tokens_used: 0, ai_tokens_reserved: 0,
        ai_cost_used_micros: 0, ai_cost_reserved_micros: 0,
    },
};

const signIn = (current: string | null, ...permissions: string[]) =>
    useAuthStore.setState({
        user: {
            id: 1, name: "Ann", email: "ann@example.com", theme: "light",
            current_organization_id: current,
            organizations: [
                { id: "org", name: "Acme", slug: "acme", role: "owner", permissions },
                { id: "two", name: "Second", slug: "second", role: "owner", permissions },
            ],
        },
    });

const open = async () => {
    render(
        <MemoryRouter>
            <DashboardPage />
        </MemoryRouter>
    );
    await act(async () => {});
};

beforeEach(() => {
    vi.resetAllMocks();
    vi.mocked(monitoringApi.dashboard).mockResolvedValue(dashboard());
    vi.mocked(monitoringApi.executions).mockResolvedValue({
        data: [], meta: { last_page: 1, total: 0 },
    });
    vi.mocked(getBillingSummary).mockResolvedValue(billing);
});

afterEach(cleanup);

describe("dashboard", () => {
    it("shows activity, plan and usage", async () => {
        signIn("org", "workflows.view", "workflows.create", "billing.view");
        vi.mocked(monitoringApi.executions).mockResolvedValue({
            data: [1, 2, 3, 4, 5, 6].map(run), meta: { last_page: 1, total: 6 },
        });
        await open();

        expect(screen.getByText("75%")).toBeTruthy();
        expect(screen.getByText("Runs per day")).toBeTruthy();
        expect(screen.getByText("Flow 5")).toBeTruthy();
        expect(screen.queryByText("Flow 6")).toBeNull();
        expect(screen.queryByText("Open problems")).toBeNull();
        expect(screen.getByText("Starter")).toBeTruthy();
        expect(
            screen
                .getByRole("progressbar", { name: "Workflow runs" })
                .getAttribute("aria-valuenow")
        ).toBe("25");
        expect(screen.getByRole("link", { name: "New workflow" })).toBeTruthy();
    });

    it("shows the latest open problems and how many there are", async () => {
        signIn("org", "workflows.view");
        vi.mocked(monitoringApi.dashboard).mockResolvedValue(
            dashboard({
                incidents: { open: 3, latest: [1, 2, 3].map(incident) },
            })
        );
        await open();

        expect(screen.getByText("Broken 2")).toBeTruthy();
        expect(screen.queryByText("Broken 3")).toBeNull();
        expect(screen.getByText("Showing the latest 2 of 3.")).toBeTruthy();
    });

    it("loads and shows only what the role may see", async () => {
        signIn("org");
        await open();

        expect(screen.getByText("Acme")).toBeTruthy();
        expect(screen.queryByRole("link")).toBeNull();
        expect(monitoringApi.dashboard).not.toHaveBeenCalled();
        expect(getBillingSummary).not.toHaveBeenCalled();
    });

    it("explains an organization without runs", async () => {
        signIn("org", "workflows.view");
        vi.mocked(monitoringApi.dashboard).mockResolvedValue(
            dashboard({
                summary: {
                    total: 0, succeeded: 0, failed: 0, cancelled: 0,
                    success_rate: null, average_seconds: null,
                },
            })
        );
        await open();

        expect(screen.getByText("No runs yet")).toBeTruthy();
        expect(screen.queryByText("Runs per day")).toBeNull();
    });

    it("keeps the plan when the activity can't be loaded", async () => {
        signIn("org", "workflows.view", "billing.view");
        vi.mocked(monitoringApi.dashboard).mockRejectedValue(new Error());
        await open();

        expect(screen.getByRole("alert").textContent).toContain("Trying again");
        expect(screen.getByText("Starter")).toBeTruthy();
    });

    it("uses the first organization when none is selected, and loads another after a switch", async () => {
        signIn(null, "workflows.view", "billing.view");
        await open();

        expect(getBillingSummary).toHaveBeenLastCalledWith("org");

        await act(async () => signIn("two", "workflows.view", "billing.view"));

        expect(screen.getByText("Second")).toBeTruthy();
        expect(getBillingSummary).toHaveBeenLastCalledWith("two");
        expect(monitoringApi.dashboard).toHaveBeenLastCalledWith(
            "two", 7, expect.anything()
        );
    });
});
