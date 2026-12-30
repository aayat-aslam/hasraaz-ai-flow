import { useRef } from "react";

import { ArrowLeft } from "lucide-react";
import { Link, useParams } from "react-router-dom";

import { monitoringApi } from "../../../api/monitoringApi";
import GlassCard from "../../../components/GlassCard";
import Loader from "../../../components/Loader";
import { useAuthStore } from "../../auth/authStore";
import ExecutionTimeline from "../components/ExecutionTimeline";
import LiveIndicator from "../components/LiveIndicator";
import MonitoringProblem from "../components/MonitoringProblem";
import NodeList from "../components/NodeList";
import RunAgain from "../components/RunAgain";
import RunResult from "../components/RunResult";
import StatusBadge from "../components/StatusBadge";
import { useLiveMonitoring } from "../hooks/useLiveMonitoring";
import { useNow } from "../hooks/useNow";
import type { ExecutionEvent, ExecutionSnapshot } from "../types/monitoring";
import { between, dateTime, triggers } from "../utils/format";
import { statuses } from "../utils/statuses";

function Monitor({
    organizationId,
    executionId,
}: {
    organizationId: string;
    executionId: string;
}) {
    // Only new events are loaded each time.
    const history = useRef<ExecutionEvent[]>([]);

    async function load(signal: AbortSignal) {
        const execution = await monitoringApi.snapshot(
            organizationId,
            executionId,
            signal
        );

        for (let more = true; more; ) {
            const result = await monitoringApi.events(
                organizationId,
                executionId,
                history.current.at(-1)?.id ?? 0,
                signal
            );

            // A stopped request must not add its events a second time.
            signal.throwIfAborted();
            history.current = [...history.current, ...result.data];
            more = result.has_more;
        }

        return { execution, events: history.current };
    }

    const { data, problem, connection } = useLiveMonitoring<{
        execution: ExecutionSnapshot;
        events: ExecutionEvent[];
    }>({
        organizationId,
        channel: `organizations.${organizationId}.executions.${executionId}`,
        load,
        isFinished: ({ execution }) => execution.finished_at !== null,
    });

    const execution = data?.execution;
    const now = useNow(execution?.status === "running");
    const { finished, total } = execution?.progress ?? { finished: 0, total: 0 };

    return (
        <main className="mx-auto max-w-6xl space-y-8 px-6 py-8">
            <Link
                to="/monitoring"
                className="inline-flex items-center gap-2 text-sm font-medium text-brand-blue hover:text-brand-blue-dark"
            >
                <ArrowLeft aria-hidden="true" size={16} />
                Monitoring
            </Link>

            {problem && (
                <MonitoringProblem denied={problem === "denied"} subject="run" />
            )}

            {!data && !problem && <Loader label="Loading run..." />}

            {execution && (
                <>
                    <GlassCard
                        colour={statuses[execution.status].colour}
                        className="p-6"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-4">
                            <h1 className="min-w-0 text-2xl font-bold break-words">
                                {execution.workflow_name}
                            </h1>

                            <div className="flex flex-wrap items-center gap-4">
                                <LiveIndicator connection={connection} />

                                <span role="status">
                                    <StatusBadge status={execution.status} />
                                </span>

                                {execution.trigger_type === "manual" &&
                                    execution.finished_at && (
                                        <RunAgain
                                            organizationId={organizationId}
                                            execution={execution}
                                        />
                                    )}
                            </div>
                        </div>

                        {execution.error_message && (
                            <p className="mt-4 text-sm break-words text-brand-red-dark">
                                {execution.error_message}
                            </p>
                        )}

                        <div className="mt-5">
                            <div className="flex justify-between text-sm">
                                <span id="progress">Nodes finished</span>
                                <span className="tabular-nums">
                                    {finished} of {total}
                                </span>
                            </div>

                            <progress
                                aria-labelledby="progress"
                                value={finished}
                                max={total || 1}
                                className="sr-only"
                            />

                            <div
                                aria-hidden="true"
                                className="mt-2 h-2 overflow-hidden rounded-full bg-slate-900/10"
                            >
                                <div
                                    className="h-full rounded-full transition-[width]"
                                    style={{
                                        width: `${(finished / (total || 1)) * 100}%`,
                                        background:
                                            statuses[execution.status].colour,
                                    }}
                                />
                            </div>
                        </div>

                        <dl className="mt-5 grid grid-cols-2 gap-4 border-t border-slate-900/10 pt-4 text-sm sm:grid-cols-4">
                            {[
                                ["Trigger", triggers[execution.trigger_type]],
                                ["Version", execution.version_number],
                                [
                                    execution.started_at ? "Started" : "Queued",
                                    dateTime(
                                        execution.started_at ??
                                            execution.created_at
                                    ),
                                ],
                                [
                                    "Duration",
                                    between(
                                        execution.started_at,
                                        execution.finished_at ??
                                            (execution.status === "running"
                                                ? now
                                                : null)
                                    ) ?? "–",
                                ],
                            ].map(([label, value]) => (
                                <div key={label}>
                                    <dt className="text-gray-700">{label}</dt>
                                    <dd className="mt-1 font-medium">{value}</dd>
                                </div>
                            ))}
                        </dl>
                    </GlassCard>

                    <RunResult
                        organizationId={organizationId}
                        execution={execution}
                    />

                    <div className="grid items-start gap-8 lg:grid-cols-2">
                        <section>
                            <h2 className="mb-4 text-lg font-semibold">Nodes</h2>

                            <NodeList
                                organizationId={organizationId}
                                executionId={executionId}
                                nodes={execution.nodes}
                            />
                        </section>

                        <section>
                            <h2 className="mb-4 text-lg font-semibold">
                                Timeline
                            </h2>

                            <GlassCard
                                colour="#94a3b8"
                                reacts={false}
                                className="p-px"
                            >
                                <div
                                    role="region"
                                    aria-label="Timeline"
                                    tabIndex={0}
                                    className="max-h-[44rem] overflow-auto rounded-[calc(var(--radius-xl)-1px)] p-5"
                                >
                                    <ExecutionTimeline
                                        events={data.events}
                                        names={Object.fromEntries(
                                            execution.nodes.map((node) => [
                                                node.node_key,
                                                node.name,
                                            ])
                                        )}
                                    />
                                </div>
                            </GlassCard>
                        </section>
                    </div>
                </>
            )}
        </main>
    );
}

export default function ExecutionMonitorPage() {
    const { id = "" } = useParams();
    const user = useAuthStore((state) => state.user);

    const organizationId =
        user?.current_organization_id ?? user?.organizations[0]?.id;

    if (!organizationId) {
        return <p className="p-6">Select an organization.</p>;
    }

    return (
        <Monitor
            key={`${organizationId}/${id}`}
            organizationId={organizationId}
            executionId={id}
        />
    );
}
