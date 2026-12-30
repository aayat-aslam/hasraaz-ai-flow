import type { CSSProperties } from "react";

import { Link } from "react-router-dom";

import GlassCard from "../../../components/GlassCard";
import type { ExecutionListItem } from "../types/monitoring";
import { between, dateTime, triggers } from "../utils/format";
import { statuses } from "../utils/statuses";
import StatusBadge from "./StatusBadge";

export default function RecentRuns({ runs }: { runs: ExecutionListItem[] }) {
    return (
        <GlassCard colour="#94a3b8" reacts={false} className="p-px">
            <div
                role="region"
                aria-label="Recent runs"
                tabIndex={0}
                className="relative overflow-auto rounded-[calc(var(--radius-xl)-1px)]"
            >
                <table className="w-full text-left text-sm">
                    <thead className="bg-slate-100/90 whitespace-nowrap">
                        <tr>
                            <th className="p-4">Workflow</th>
                            <th className="p-4">Status</th>
                            <th className="p-4">Trigger</th>
                            <th className="p-4">Date</th>
                            <th className="p-4 text-right">Duration</th>
                            <th className="p-4">
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>

                    <tbody>
                        {runs.map((run) => (
                            <tr
                                key={run.id}
                                className="glass-row border-t border-slate-900/10"
                                style={
                                    {
                                        "--row": statuses[run.status].colour,
                                    } as CSSProperties
                                }
                            >
                                <td className="min-w-40 p-4 font-medium break-words">
                                    {run.workflow_name}
                                </td>
                                <td className="p-4">
                                    <StatusBadge status={run.status} />
                                </td>
                                <td className="p-4">
                                    {triggers[run.trigger_type]}
                                </td>
                                <td className="p-4 whitespace-nowrap">
                                    {dateTime(run.created_at)}
                                </td>
                                <td className="p-4 text-right whitespace-nowrap tabular-nums">
                                    {between(run.started_at, run.finished_at) ??
                                        "–"}
                                </td>
                                <td className="p-4 text-right whitespace-nowrap">
                                    <Link
                                        to={`/executions/${run.id}/monitor`}
                                        aria-label={`Live monitoring: ${run.workflow_name}, ${dateTime(run.created_at)}`}
                                        className="font-medium text-brand-blue hover:text-brand-blue-dark"
                                    >
                                        Live monitoring
                                    </Link>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </GlassCard>
    );
}
