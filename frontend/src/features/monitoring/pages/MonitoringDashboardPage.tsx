import { useState } from "react";

import { Activity, CircleCheck, Timer, Zap, type LucideIcon } from "lucide-react";
import { Link } from "react-router-dom";

import { monitoringApi } from "../../../api/monitoringApi";
import GlassCard from "../../../components/GlassCard";
import IconTile, { type Tone } from "../../../components/IconTile";
import Loader from "../../../components/Loader";
import Pagination from "../../../components/Pagination";
import { useAuthStore } from "../../auth/authStore";
import IncidentList from "../components/IncidentList";
import LiveIndicator from "../components/LiveIndicator";
import MonitoringProblem from "../components/MonitoringProblem";
import RecentRuns from "../components/RecentRuns";
import RunsChart from "../components/RunsChart";
import { useLiveMonitoring } from "../hooks/useLiveMonitoring";
import type { MonitoringDashboard } from "../types/monitoring";
import { duration } from "../utils/format";

const PERIODS = [7, 30, 90];

function Summary({ summary, active, period }: MonitoringDashboard) {
    const cards: {
        icon: LucideIcon;
        tone: Tone;
        label: string;
        value: string;
        detail: string;
    }[] = [
        {
            icon: Activity,
            tone: "blue",
            label: "Active now",
            value: (active.running + active.queued).toLocaleString(),
            detail: `${active.running.toLocaleString()} running · ${active.queued.toLocaleString()} queued`,
        },
        {
            icon: Zap,
            tone: "amber",
            label: "Runs",
            value: summary.total.toLocaleString(),
            detail: `In the last ${period.days} days`,
        },
        {
            icon: CircleCheck,
            tone: "green",
            label: "Success rate",
            value:
                summary.success_rate === null
                    ? "None yet"
                    : `${summary.success_rate}%`,
            detail: `${summary.succeeded.toLocaleString()} succeeded · ${summary.failed.toLocaleString()} failed`,
        },
        {
            icon: Timer,
            tone: "red",
            label: "Average duration",
            value:
                summary.average_seconds === null
                    ? "None yet"
                    : duration(summary.average_seconds),
            detail: "Of runs that succeeded",
        },
    ];

    return (
        <dl className="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
            {cards.map(({ icon, tone, label, value, detail }) => (
                <GlassCard
                    key={label}
                    colour={`var(--color-brand-${tone})`}
                    className="p-5"
                >
                    <dt className="flex items-center gap-3 text-sm text-gray-700">
                        <IconTile icon={icon} tone={tone} />
                        {label}
                    </dt>
                    <dd className="mt-3 text-2xl font-bold">{value}</dd>
                    <dd className="mt-1 text-sm text-gray-700">{detail}</dd>
                </GlassCard>
            ))}
        </dl>
    );
}

function Dashboard({ organizationId }: { organizationId: string }) {
    const [days, setDays] = useState(PERIODS[0]);
    const [page, setPage] = useState(1);

    const { data, problem, connection } = useLiveMonitoring({
        organizationId,
        channel: `organizations.${organizationId}.monitoring`,
        query: `${days}/${page}`,
        load: async (signal) => {
            const [dashboard, runs] = await Promise.all([
                monitoringApi.dashboard(organizationId, days, signal),
                monitoringApi.executions(organizationId, page, signal),
            ]);

            return { dashboard, runs };
        },
    });

    return (
        <main className="mx-auto max-w-7xl space-y-8 px-6 py-8">
            <header className="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold">Monitoring</h1>

                    <p className="mt-1 text-gray-600">
                        See how your workflows are running.
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-6">
                    <LiveIndicator connection={connection} />

                    <div
                        role="group"
                        aria-label="Period"
                        className="flex rounded-lg border border-slate-300 bg-white p-1 text-sm font-medium"
                    >
                        {PERIODS.map((period) => (
                            <button
                                key={period}
                                type="button"
                                aria-pressed={days === period}
                                onClick={() => setDays(period)}
                                className={`rounded-md px-3 py-1.5 ${
                                    days === period
                                        ? "bg-brand-blue text-white"
                                        : "text-slate-700 hover:bg-slate-100"
                                }`}
                            >
                                {period} days
                            </button>
                        ))}
                    </div>
                </div>
            </header>

            {problem && (
                <MonitoringProblem
                    denied={problem === "denied"}
                    subject="monitoring data"
                />
            )}

            {!data && !problem && <Loader label="Loading monitoring..." />}

            {data && (
                <>
                    <Summary {...data.dashboard} />

                    <GlassCard colour="#94a3b8" reacts={false} className="p-6">
                        <RunsChart daily={data.dashboard.daily} />
                    </GlassCard>

                    <section>
                        <h2 className="mb-4 text-lg font-semibold">
                            Open problems
                        </h2>

                        <IncidentList incidents={data.dashboard.incidents} />
                    </section>

                    {data.dashboard.failing_workflows.length > 0 && (
                        <section>
                            <h2 className="mb-4 text-lg font-semibold">
                                Most failed runs
                            </h2>

                            <GlassCard
                                colour="#94a3b8"
                                reacts={false}
                                className="px-5 py-2"
                            >
                                <ul className="divide-y divide-slate-900/10 text-sm">
                                    {data.dashboard.failing_workflows.map(
                                        (workflow) => (
                                            <li
                                                key={workflow.workflow_id}
                                                className="flex justify-between gap-4 py-3"
                                            >
                                                <span className="min-w-0 font-medium break-words">
                                                    {workflow.workflow_name}
                                                </span>
                                                <span className="shrink-0 text-gray-700 tabular-nums">
                                                    {workflow.failed.toLocaleString()}{" "}
                                                    failed
                                                </span>
                                            </li>
                                        )
                                    )}
                                </ul>
                            </GlassCard>
                        </section>
                    )}

                    <section>
                        <h2 className="mb-4 text-lg font-semibold">
                            Recent runs
                        </h2>

                        {data.runs.data.length ? (
                            <RecentRuns runs={data.runs.data} />
                        ) : (
                            <div className="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center">
                                <p className="font-semibold">No runs yet</p>

                                <p className="mt-1 text-sm text-gray-500">
                                    Runs of your{" "}
                                    <Link
                                        to="/workflows"
                                        className="font-medium text-brand-blue"
                                    >
                                        workflows
                                    </Link>{" "}
                                    appear here as soon as they start.
                                </p>
                            </div>
                        )}

                        <Pagination
                            page={page}
                            lastPage={data.runs.meta.last_page}
                            onChange={setPage}
                        />
                    </section>
                </>
            )}
        </main>
    );
}

export default function MonitoringDashboardPage() {
    const user = useAuthStore((state) => state.user);

    const organizationId =
        user?.current_organization_id ?? user?.organizations[0]?.id;

    const permissions =
        user?.organizations.find((item) => item.id === organizationId)
            ?.permissions ?? [];

    if (!organizationId || !permissions.includes("workflows.view")) {
        return <p className="p-6">Monitoring is unavailable.</p>;
    }

    return <Dashboard key={organizationId} organizationId={organizationId} />;
}
