import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import { AxiosError, type AxiosResponse } from "axios";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import { monitoringApi } from "../../../api/monitoringApi";
import { createMonitoringEcho } from "../../../services/monitoringEcho";
import { useAuthStore } from "../../auth/authStore";
import { POLL_MS, SAFETY_MS, SETTLE_MS } from "../hooks/useLiveMonitoring";
import type {
    ExecutionEvent,
    ExecutionSnapshot,
    MonitoringDashboard,
} from "../types/monitoring";
import ExecutionMonitorPage from "./ExecutionMonitorPage";
import MonitoringDashboardPage from "./MonitoringDashboardPage";

vi.mock("../../../api/monitoringApi", () => ({
    monitoringApi: {
        dashboard: vi.fn(),
        executions: vi.fn(),
        snapshot: vi.fn(),
        events: vi.fn(),
    },
}));

vi.mock("../../../services/monitoringEcho", () => ({
    createMonitoringEcho: vi.fn(),
}));

// Stands in for Echo, so a test decides when something happens.
function socket() {
    const on: Record<string, (value?: unknown) => void> = {};
    const channel = {
        subscribed: (callback: () => void) => ((on.joined = callback), channel),
        error: (callback: () => void) => ((on.refused = callback), channel),
        listen: (name: string, callback: () => void) => (
            (on[name] = callback), channel
        ),
    };
    const join = vi.fn(() => channel);
    const disconnect = vi.fn();

    vi.mocked(createMonitoringEcho).mockReturnValue({
        echo: { private: join, disconnect },
        client: {
            connection: {
                bind: (_: string, callback: () => void) => (on.state = callback),
                unbind: vi.fn(),
            },
        },
    } as unknown as ReturnType<typeof createMonitoringEcho>);

    const emit = (name: string, value?: unknown) =>
        act(async () => on[name](value));

    return { join, disconnect, emit };
}

const later = (ms: number) =>
    act(async () => {
        await vi.advanceTimersByTimeAsync(ms);
    });

const refused = (status: number) =>
    new AxiosError("no", undefined, undefined, undefined, {
        status,
        data: {},
    } as AxiosResponse);

const execution = (
    changes: Partial<ExecutionSnapshot> = {}
): ExecutionSnapshot => ({
    id: "run",
    workflow_id: "w",
    workflow_name: "Orders",
    version_number: 3,
    trigger_type: "manual",
    status: "running",
    error_message: null,
    created_at: "2026-12-28T10:00:00Z",
    started_at: "2026-12-28T10:00:00Z",
    finished_at: null,
    progress: { total: 2, finished: 1 },
    nodes: [
        {
            id: "n1", name: "Start", node_key: "a", node_type: "trigger",
            status: "succeeded", attempts: 1, max_attempts: 3,
            error_message: null, available_at: null,
            started_at: "2026-12-28T10:00:00Z",
            finished_at: "2026-12-28T10:00:02Z",
        },
        {
            id: "n2", name: "Answer", node_key: "b", node_type: "ai",
            status: "retry_wait", attempts: 2, max_attempts: 3,
            error_message: "Too busy.", available_at: "2026-12-28T10:01:00Z",
            started_at: "2026-12-28T10:00:02Z", finished_at: null,
        },
    ],
    last_event_id: 1,
    ...changes,
});

const event = (
    id: number,
    changes: Partial<ExecutionEvent> = {}
): ExecutionEvent => ({
    id,
    type: "execution.queued",
    node_execution_id: null,
    node_key: null,
    from_status: null,
    to_status: "queued",
    attempt: null,
    error_message: null,
    occurred_at: "2026-12-28T10:00:00Z",
    ...changes,
});

const dashboard = (
    changes: Partial<MonitoringDashboard> = {}
): MonitoringDashboard => ({
    period: { days: 7, from: "", to: "" },
    summary: {
        total: 10, succeeded: 6, failed: 2, cancelled: 1,
        success_rate: 75, average_seconds: 95,
    },
    active: { queued: 0, running: 1 },
    daily: [
        { date: "2026-12-27", total: 0, succeeded: 0, failed: 0, cancelled: 0 },
        { date: "2026-12-28", total: 10, succeeded: 6, failed: 2, cancelled: 1 },
    ],
    failing_workflows: [],
    incidents: { open: 0, latest: [] },
    ...changes,
});

const signIn = (...permissions: string[]) =>
    useAuthStore.setState({
        user: {
            id: 1, name: "Ann", email: "ann@example.com", theme: "light",
            current_organization_id: "org",
            organizations: [
                { id: "org", name: "Org", slug: "org", role: "", permissions },
            ],
        },
    });

const open = async (path: string) => {
    const page = render(
        <MemoryRouter initialEntries={[path]}>
            <Routes>
                <Route path="/monitoring" element={<MonitoringDashboardPage />} />
                <Route
                    path="/executions/:id/monitor"
                    element={<ExecutionMonitorPage />}
                />
            </Routes>
        </MemoryRouter>
    );
    await later(0);

    return page;
};

const { snapshot, events } = monitoringApi;

beforeEach(() => {
    vi.useFakeTimers();
    vi.resetAllMocks();
    signIn("workflows.view");
    vi.mocked(createMonitoringEcho).mockReturnValue(null);
    vi.mocked(snapshot).mockResolvedValue(execution());
    vi.mocked(events).mockResolvedValue({
        data: [], last_event_id: 0, has_more: false,
    });
    vi.mocked(monitoringApi.dashboard).mockResolvedValue(dashboard());
    vi.mocked(monitoringApi.executions).mockResolvedValue({
        data: [], meta: { last_page: 1, total: 0 },
    });
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
});

describe("live updates", () => {
    it("loads again when the server says something changed", async () => {
        const { join, emit } = socket();
        await open("/executions/run/monitor");

        expect(join).toHaveBeenCalledWith("organizations.org.executions.run");
        await emit("joined");
        await later(SETTLE_MS);
        expect(screen.getByText("Live")).toBeTruthy();
        expect(snapshot).toHaveBeenCalledTimes(2);

        // Not polled while live, and several messages need one request.
        await later(POLL_MS * 2);
        expect(snapshot).toHaveBeenCalledTimes(2);
        await emit(".execution.changed");
        await emit(".execution.changed");
        await later(SETTLE_MS);
        expect(snapshot).toHaveBeenCalledTimes(3);

        await later(SAFETY_MS);
        expect(snapshot).toHaveBeenCalledTimes(4);
    });

    it("polls while the connection is gone and catches up afterwards", async () => {
        const { emit } = socket();
        await open("/executions/run/monitor");
        await emit("joined");
        await later(SETTLE_MS);

        await emit("state", { current: "connecting" });
        await later(SETTLE_MS);
        expect(screen.getByText("Updates every 5 seconds")).toBeTruthy();
        expect(snapshot).toHaveBeenCalledTimes(3);
        await later(POLL_MS);
        expect(snapshot).toHaveBeenCalledTimes(4);

        await emit("joined");
        await later(SETTLE_MS);
        expect(screen.getByText("Live")).toBeTruthy();
        expect(snapshot).toHaveBeenCalledTimes(5);
    });

    it("polls when the channel is refused or turned off", async () => {
        const { emit } = socket();
        await open("/executions/run/monitor");
        await emit("refused");
        await later(SETTLE_MS + POLL_MS);
        expect(snapshot).toHaveBeenCalledTimes(3);

        cleanup();
        vi.mocked(createMonitoringEcho).mockReturnValue(null);
        vi.mocked(snapshot).mockClear();
        await open("/executions/run/monitor");
        await later(POLL_MS);
        expect(snapshot).toHaveBeenCalledTimes(2);
    });

    it("stops when the run is finished", async () => {
        const { disconnect } = socket();
        vi.mocked(snapshot).mockResolvedValue(
            execution({
                status: "succeeded", finished_at: "2026-12-28T10:01:05Z",
            })
        );
        await open("/executions/run/monitor");

        expect(screen.getByText("Final result")).toBeTruthy();
        expect(screen.getByText("1 min 5 s")).toBeTruthy();
        expect(disconnect).toHaveBeenCalled();
        await later(SAFETY_MS * 2);
        expect(snapshot).toHaveBeenCalledTimes(1);
    });

    it("hides everything and stops without access", async () => {
        const { disconnect } = socket();
        await open("/executions/run/monitor");
        vi.mocked(snapshot).mockRejectedValue(refused(403));
        await later(POLL_MS);

        expect(screen.getByRole("alert").textContent).toContain("have access");
        expect(screen.queryByText("Orders")).toBeNull();
        expect(disconnect).toHaveBeenCalled();
        await later(SAFETY_MS);
        expect(snapshot).toHaveBeenCalledTimes(2);
    });

    it("keeps the last data and tries again after other errors", async () => {
        await open("/executions/run/monitor");
        vi.mocked(snapshot).mockRejectedValueOnce(refused(500));
        await later(POLL_MS);

        expect(screen.getByRole("alert").textContent).toContain("Trying again");
        expect(screen.getByText("Orders")).toBeTruthy();

        await later(POLL_MS);
        expect(screen.queryByRole("alert")).toBeNull();
    });

    it("cancels requests and disconnects when the page is left", async () => {
        const { disconnect } = socket();
        vi.mocked(snapshot).mockReturnValue(new Promise(() => {}));
        const { unmount } = await open("/executions/run/monitor");
        const signal = vi.mocked(snapshot).mock.calls[0][2];

        expect(signal.aborted).toBe(false);
        unmount();
        expect(signal.aborted).toBe(true);
        expect(disconnect).toHaveBeenCalled();
        await later(SAFETY_MS);
        expect(snapshot).toHaveBeenCalledTimes(1);
    });
});

describe("run page", () => {
    it("counts the duration while the run is going", async () => {
        const { nodes } = execution();

        vi.setSystemTime("2026-12-28T10:00:06Z");
        vi.mocked(monitoringApi.snapshot).mockResolvedValue(
            execution({
                nodes: [
                    nodes[0],
                    { ...nodes[1], status: "running", attempts: 1 },
                ],
            })
        );
        await open("/executions/run/monitor");

        const duration = () =>
            screen.getByText("Duration").nextElementSibling?.textContent;

        expect(duration()).toBe("6 s");

        await later(3_000);
        expect(duration()).toBe("9 s");
        // The node started two seconds after the run.
        expect(screen.getByText("7 s")).toBeTruthy();
    });

    it("shows nodes and only loads new events", async () => {
        vi.mocked(events)
            .mockResolvedValueOnce({
                data: [event(1)], last_event_id: 1, has_more: true,
            })
            .mockResolvedValueOnce({
                data: [
                    event(2, {
                        node_key: "b", to_status: "running", attempt: 2,
                    }),
                ],
                last_event_id: 2,
                has_more: false,
            });
        await open("/executions/run/monitor");

        expect(screen.getByText("1 of 2")).toBeTruthy();
        expect(screen.getByText("2 s")).toBeTruthy();
        expect(screen.getByText(/^Next try at .* Attempt 2 of 3$/)).toBeTruthy();
        expect(screen.getByText("Too busy.")).toBeTruthy();
        expect(screen.getByText("Run was queued")).toBeTruthy();
        expect(
            screen.getByText("Answer started again (attempt 2)")
        ).toBeTruthy();

        await later(POLL_MS);
        expect(vi.mocked(events).mock.calls.map((call) => call[2])).toEqual([
            0, 1, 2,
        ]);
        expect(screen.getAllByText("Run was queued")).toHaveLength(1);
    });
});

describe("monitoring page", () => {
    it("shows totals, problems and links to each run", async () => {
        vi.mocked(monitoringApi.dashboard).mockResolvedValue(
            dashboard({
                incidents: {
                    open: 1,
                    latest: [
                        {
                            id: "i", type: "execution_failed", severity: "error",
                            message: "Key rejected.", workflow_id: "w",
                            workflow_name: "Mailer", last_execution_id: "bad",
                            occurrences: 2,
                            first_seen_at: "2026-12-28T10:00:00Z",
                            last_seen_at: "2026-12-28T10:00:00Z",
                        },
                    ],
                },
            })
        );
        vi.mocked(monitoringApi.executions).mockResolvedValue({
            data: [
                {
                    id: "run", workflow_name: "Orders", trigger_type: "schedule",
                    status: "running", started_at: null, finished_at: null,
                    created_at: "2026-12-28T10:00:00Z",
                },
            ],
            meta: { last_page: 1, total: 1 },
        });
        await open("/monitoring");

        expect(screen.getByText("75%")).toBeTruthy();
        expect(screen.getByText("1 min 35 s")).toBeTruthy();
        expect(screen.getByText(/^Failed 2 times/)).toBeTruthy();
        const target = (name: RegExp) =>
            screen.getByRole("link", { name }).getAttribute("href");
        expect(target(/Live monitoring: Orders/)).toBe("/executions/run/monitor");
        expect(target(/last failed run: Mailer/)).toBe("/executions/bad/monitor");
    });

    it("loads another period and page without reconnecting", async () => {
        socket();
        vi.mocked(monitoringApi.executions).mockResolvedValue({
            data: [], meta: { last_page: 2, total: 21 },
        });
        await open("/monitoring");

        fireEvent.click(screen.getByRole("button", { name: "30 days" }));
        await later(0);
        fireEvent.click(screen.getByRole("button", { name: "Next" }));
        await later(0);

        expect(vi.mocked(monitoringApi.dashboard).mock.lastCall?.[1]).toBe(30);
        expect(vi.mocked(monitoringApi.executions).mock.lastCall?.[1]).toBe(2);
        expect(createMonitoringEcho).toHaveBeenCalledTimes(1);
    });

    it("works without any runs", async () => {
        vi.mocked(monitoringApi.dashboard).mockResolvedValue(
            dashboard({
                summary: {
                    total: 0, succeeded: 0, failed: 0, cancelled: 0,
                    success_rate: null, average_seconds: null,
                },
                daily: [dashboard().daily[0]],
            })
        );
        await open("/monitoring");

        expect(screen.getAllByText("None yet")).toHaveLength(2);
        expect(screen.getByText("No runs yet")).toBeTruthy();
    });

    it("needs the permission to view workflows", async () => {
        signIn();
        await open("/monitoring");

        expect(screen.getByText("Monitoring is unavailable.")).toBeTruthy();
        expect(monitoringApi.dashboard).not.toHaveBeenCalled();
    });
});
