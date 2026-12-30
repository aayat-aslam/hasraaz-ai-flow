import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import { AxiosError, type AxiosResponse } from "axios";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import { monitoringApi } from "../../../api/monitoringApi";
import { workflowApi } from "../../../api/workflowApi";
import { createMonitoringEcho } from "../../../services/monitoringEcho";
import { useAuthStore } from "../../auth/authStore";
import { POLL_MS, SAFETY_MS, SETTLE_MS } from "../hooks/useLiveMonitoring";
import type { Workflow } from "../../workflows/types/workflow";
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
        nodeData: vi.fn(),
        audio: vi.fn(),
    },
}));

vi.mock("../../../api/workflowApi", () => ({
    workflowApi: { get: vi.fn(), run: vi.fn(), uploadImage: vi.fn() },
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
    vi.mocked(workflowApi.get).mockRejectedValue(refused(404));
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

        expect(screen.getByText("Run finished")).toBeTruthy();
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

describe("node data", () => {
    const { nodeData } = monitoringApi;
    const [start, answer] = execution().nodes;
    const output = {
        ...start, id: "n3", name: "Done", node_key: "c", node_type: "output",
    };
    const finished = (nodes = [start, output]) =>
        vi.mocked(snapshot).mockResolvedValue(
            execution({
                status: "succeeded", finished_at: "2026-12-28T10:01:05Z", nodes,
            })
        );
    const click = async (name: string) => {
        fireEvent.click(screen.getByRole("button", { name }));
        await later(0);
    };

    it("shows the result of a run that succeeded", async () => {
        finished();
        vi.mocked(nodeData).mockResolvedValue({
            input: null, output: { summary: "Short." },
        });
        await open("/executions/run/monitor");

        expect(nodeData).toHaveBeenCalledTimes(1);
        expect(vi.mocked(nodeData).mock.calls[0].slice(0, 3)).toEqual([
            "org", "run", "n3",
        ]);
        expect(
            screen.getByRole("region", { name: "Result of Done" }).textContent
        ).toBe("Short.");
    });

    it("plays an audio result, and says when it is gone", async () => {
        URL.createObjectURL = vi.fn(() => "blob:audio");
        URL.revokeObjectURL = vi.fn();
        finished();
        vi.mocked(nodeData).mockResolvedValue({
            input: null,
            output: { file: "a.mp3", name: "speech.mp3", type: "audio/mpeg" },
        });
        vi.mocked(monitoringApi.audio).mockResolvedValue(new Blob(["x"]));
        await open("/executions/run/monitor");
        await later(0);

        expect(vi.mocked(monitoringApi.audio).mock.calls[0].slice(0, 3)).toEqual([
            "org", "run", "a.mp3",
        ]);
        expect(
            screen.getByLabelText("Result of Done").getAttribute("src")
        ).toBe("blob:audio");
        expect(
            screen.getByRole("link", { name: "Download" }).getAttribute("download")
        ).toBe("speech.mp3");

        cleanup();
        expect(URL.revokeObjectURL).toHaveBeenCalledWith("blob:audio");

        vi.mocked(monitoringApi.audio).mockRejectedValue(new Error("404"));
        await open("/executions/run/monitor");
        await later(0);
        expect(screen.getByText(/kept for 7 days/)).toBeTruthy();
    });

    it("closes the result and opens it again without loading it again", async () => {
        finished();
        vi.mocked(nodeData).mockResolvedValue({ input: null, output: { summary: "Sunny." } });
        await open("/executions/run/monitor");

        const button = screen.getByRole("button", { name: "Result" });
        const result = () => screen.queryByRole("region", { name: "Result of Done" });

        expect(button.getAttribute("aria-expanded")).toBe("true");
        expect(result()).toBeTruthy();

        await click("Result");
        expect(button.getAttribute("aria-expanded")).toBe("false");
        expect(result()).toBeNull();

        await click("Result");
        expect(result()).toBeTruthy();
        expect(nodeData).toHaveBeenCalledTimes(1);
    });

    it("shows what a node passed on once, as text", async () => {
        finished([start, answer]);
        vi.mocked(nodeData).mockResolvedValue({
            input: { text: "Weather?" }, output: { text: "Weather?" },
        });
        await open("/executions/run/monitor");
        await click("Show data of Start");

        expect(
            screen.getByRole("region", { name: "Input of Start" }).textContent
        ).toBe("Weather?");
        expect(screen.queryByRole("region", { name: "Result of Start" })).toBeNull();
    });

    it("shows both when the result differs from the input", async () => {
        finished([start, { ...answer, status: "succeeded" }]);
        vi.mocked(nodeData).mockResolvedValue({
            input: { text: "Weather?" }, output: { summary: "Sunny." },
        });
        await open("/executions/run/monitor");
        await click("Show data of Answer");

        expect(
            screen.getByRole("region", { name: "Input of Answer" }).textContent
        ).toBe("Weather?");
        expect(
            screen.getByRole("region", { name: "Result of Answer" }).textContent
        ).toBe("Sunny.");
    });

    it("says whether a condition was met, and why", async () => {
        const check = {
            ...answer, name: "Has my email?", node_type: "condition",
            status: "succeeded" as const,
        };
        const rule = {
            field: "text", operator: "contains", value: "sara", found: true,
            met: false,
        };
        const text = { text: "Weather?" };
        finished([check]);
        vi.mocked(nodeData).mockResolvedValue({
            input: text, output: text,
            condition: {
                met: false, mode: "all", rules: [rule],
                next: ["Summarize"], skipped: ["Send email"],
            },
        });
        await open("/executions/run/monitor");
        await click("Show data of Has my email?");

        expect(screen.getByText("Weather?")).toBeTruthy();
        expect(screen.getByText("Condition not met")).toBeTruthy();
        expect(screen.getByText('Doesn\'t contain "sara"')).toBeTruthy();
        expect(screen.getByText(/^So, I will/).textContent).toBe(
            "So, I will not run Send email. Instead, I will run Summarize."
        );
        expect(screen.getByText("Summarize").tagName).toBe("STRONG");

        // With more fields, each rule names its own.
        const order = { ...text, total: 7 };
        await click("Hide data of Has my email?");
        vi.mocked(nodeData).mockResolvedValue({
            input: order, output: order,
            condition: {
                met: true, mode: "any", next: ["Merge", "Log"], skipped: [],
                rules: [
                    rule,
                    { ...rule, field: "total", operator: "gt", value: 5, met: true },
                    { ...rule, field: "name", found: false },
                ],
            },
        });
        await click("Show data of Has my email?");

        expect(screen.getByText("Condition met (any rule is enough)")).toBeTruthy();
        expect(screen.getByText('text doesn\'t contain "sara"')).toBeTruthy();
        expect(screen.getByText("total is more than 5")).toBeTruthy();
        expect(screen.getByText(/^So, I will/).textContent).toBe(
            "So, I will run Merge and Log."
        );
        expect(screen.getByText("name is not in the input")).toBeTruthy();
    });

    it("shows what an output node returned as the final result", async () => {
        finished();
        const passedOn = { summary: "Sunny." };
        vi.mocked(nodeData).mockResolvedValue({ input: passedOn, output: passedOn });
        await open("/executions/run/monitor");
        await click("Show data of Done");

        expect(
            screen.getByRole("region", { name: "Final result of Done" }).textContent
        ).toBe("Sunny.");
        expect(screen.queryByText("Input")).toBeNull();
        // The card at the top.
        expect(screen.getByRole("region", { name: "Result of Done" })).toBeTruthy();
    });

    it("keeps the input of an output node that returned a part of it", async () => {
        finished();
        vi.mocked(nodeData).mockResolvedValue({
            input: { summary: "Sunny.", language: "en" }, output: "Sunny.",
        });
        await open("/executions/run/monitor");
        await click("Show data of Done");

        expect(screen.getByRole("region", { name: "Input of Done" })).toBeTruthy();
        expect(
            screen.getByRole("region", { name: "Final result of Done" }).textContent
        ).toBe("Sunny.");
    });

    it.each([
        ["several fields", { summary: "Short.", language: "en" }],
        ["a number", { total: 5 }],
        ["a list", ["Short."]],
    ])("keeps the fields of a result with %s", async (_, result) => {
        finished();
        vi.mocked(nodeData).mockResolvedValue({ input: null, output: result });
        await open("/executions/run/monitor");

        expect(
            screen.getByRole("region", { name: "Result of Done" }).textContent
        ).toBe(JSON.stringify(result, null, 2));
    });

    it("shows code in an answer as code", async () => {
        finished();
        vi.mocked(nodeData).mockResolvedValue({
            input: null,
            output: { summary: "Here it is:\n```php\n<?php\necho 1;\n```\nDone." },
        });
        await open("/executions/run/monitor");

        expect(screen.getByText("Here it is:")).toBeTruthy();
        expect(screen.getByText("Done.")).toBeTruthy();
        expect(
            screen.getByRole("region", { name: "Code in PHP" }).textContent
        ).toBe("<?php\necho 1;\n");
        expect(screen.queryByText(/```/)).toBeNull();
    });

    it("shows no result before the run succeeded", async () => {
        await open("/executions/run/monitor");

        expect(screen.queryByText("Result")).toBeNull();
        expect(nodeData).not.toHaveBeenCalled();
    });

    it("loads the data of a node when asked, and hides it again", async () => {
        const skipped = {
            ...answer, id: "n4", name: "Other", status: "skipped" as const,
            started_at: null,
        };
        finished([start, skipped]);
        vi.mocked(nodeData).mockResolvedValue({ input: [], output: "Line 1\nLine 2" });
        await open("/executions/run/monitor");

        expect(nodeData).not.toHaveBeenCalled();
        expect(screen.queryByRole("button", { name: "Show data of Other" })).toBeNull();

        await click("Show data of Start");
        expect(screen.getByText("Empty")).toBeTruthy();
        expect(
            screen.getByRole("region", { name: "Result of Start" }).textContent
        ).toBe("Line 1\nLine 2");

        await click("Hide data of Start");
        expect(screen.queryByText("Empty")).toBeNull();
    });

    it("loads again once an open node has finished", async () => {
        vi.mocked(nodeData).mockResolvedValue({ input: "Question", output: null });
        await open("/executions/run/monitor");
        await click("Show data of Answer");

        expect(screen.getByText("Question")).toBeTruthy();
        expect(screen.queryByText("Result")).toBeNull();

        vi.mocked(nodeData).mockResolvedValue({ input: "Question", output: "Reply" });
        vi.mocked(snapshot).mockResolvedValue(
            execution({ nodes: [start, { ...answer, status: "succeeded" }] })
        );
        await later(POLL_MS);
        expect(screen.getByText("Reply")).toBeTruthy();

        // Not with every poll.
        await later(POLL_MS * 2);
        expect(nodeData).toHaveBeenCalledTimes(2);
    });

    it("can be tried again after an error", async () => {
        finished();
        vi.mocked(nodeData)
            .mockRejectedValueOnce(refused(500))
            .mockResolvedValue({ input: null, output: false });
        await open("/executions/run/monitor");

        expect(screen.getByRole("alert").textContent).toContain("Unable to load");
        await click("Try again");
        expect(screen.queryByRole("alert")).toBeNull();
        expect(screen.getByText("false")).toBeTruthy();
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

describe("run again", () => {
    const fields = [
        { name: "text", type: "text", required: true },
        { name: "photo", type: "image", required: true },
        { name: "urgent", type: "yes_no" },
    ];
    const input = {
        text: "Hello", photo: { file: "a.jpg", name: "cat.png" }, urgent: true,
    };
    const workflow = (execute = true) =>
        vi.mocked(workflowApi.get).mockResolvedValue({
            id: "wf", organization_id: "org", status: "published",
            published_version_id: "v2", can: { execute },
            published_version: {
                definition: {
                    nodes: [{
                        id: "a", type: "trigger", position: { x: 0, y: 0 },
                        data: { input_fields: JSON.stringify(fields) },
                    }],
                    edges: [], settings: {},
                },
            },
        } as unknown as Workflow);
    const finished = (changes: Partial<ExecutionSnapshot> = {}) =>
        vi.mocked(snapshot).mockResolvedValue(
            execution({
                trigger_type: "manual", status: "failed",
                finished_at: "2026-12-28T10:01:05Z", ...changes,
            })
        );
    const button = () => screen.queryByRole("button", { name: "Run again" });

    beforeEach(() => {
        HTMLDialogElement.prototype.showModal = function () {
            this.open = true;
        };
    });

    it("starts a new run with the same input, and opens it", async () => {
        finished();
        workflow();
        vi.mocked(monitoringApi.nodeData).mockResolvedValue({ input, output: input });
        vi.mocked(workflowApi.run).mockResolvedValue({ id: "run-2" });
        await open("/executions/run/monitor");

        fireEvent.click(button()!);
        await later(0);
        expect(screen.getByLabelText<HTMLInputElement>("Text").value).toBe("Hello");
        expect(screen.getByLabelText<HTMLInputElement>("Urgent").checked).toBe(true);
        expect(screen.getByText(/The file of the last run is used/)).toBeTruthy();

        fireEvent.click(screen.getByText("Start run"));
        await later(0);
        expect(vi.mocked(workflowApi.run).mock.calls[0].slice(0, 2)).toEqual([
            "wf", input,
        ]);
        expect(vi.mocked(snapshot).mock.lastCall![1]).toBe("run-2");
    });

    it("keeps what was changed when the dialog is opened again", async () => {
        finished();
        workflow();
        vi.mocked(monitoringApi.nodeData).mockResolvedValue({ input, output: input });
        await open("/executions/run/monitor");
        fireEvent.click(button()!);
        await later(0);
        fireEvent.change(screen.getByLabelText("Text"), { target: { value: "New" } });
        fireEvent.click(button()!);
        await later(0);

        expect(screen.getByLabelText<HTMLInputElement>("Text").value).toBe("New");
    });

    it.each<[string, Partial<ExecutionSnapshot>, boolean]>([
        ["a scheduled run", { trigger_type: "schedule" }, true],
        ["a run that goes on", { status: "running", finished_at: null }, true],
        ["someone who may not run it", {}, false],
    ])("is not there for %s", async (_, changes, execute) => {
        finished(changes);
        workflow(execute);
        await open("/executions/run/monitor");

        expect(screen.getByText("Nodes finished")).toBeTruthy();
        expect(button()).toBeNull();
    });
});
