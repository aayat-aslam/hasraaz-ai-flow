import { CircleCheck, TriangleAlert } from "lucide-react";
import { Link } from "react-router-dom";

import GlassCard from "../../../components/GlassCard";
import type { MonitoringDashboard } from "../types/monitoring";
import { dateTime } from "../utils/format";

export default function IncidentList({
    incidents: { open, latest },
}: {
    incidents: MonitoringDashboard["incidents"];
}) {
    if (!open) {
        return (
            <p className="flex items-center gap-2 text-sm text-gray-700">
                <CircleCheck
                    aria-hidden="true"
                    size={18}
                    className="text-brand-green-dark"
                />
                No open problems. A workflow that fails is shown here until it
                succeeds again.
            </p>
        );
    }

    return (
        <>
            <ul className="grid gap-6 md:grid-cols-2">
                {latest.map((incident) => (
                    <li key={incident.id}>
                        <GlassCard
                            colour="var(--color-brand-red)"
                            className="h-full p-5"
                        >
                            <div className="flex items-start gap-3">
                                <TriangleAlert
                                    aria-hidden="true"
                                    className="size-5 shrink-0 text-brand-red-dark"
                                />

                                <div className="min-w-0 text-sm">
                                    <h3 className="text-base font-semibold break-words">
                                        {incident.workflow_name ?? "Problem"}
                                    </h3>

                                    <p className="mt-1 break-words text-gray-700">
                                        {incident.message}
                                    </p>

                                    <p className="mt-2 text-gray-700">
                                        {incident.occurrences === 1
                                            ? "Failed once"
                                            : `Failed ${incident.occurrences.toLocaleString()} times`}
                                        , last on {dateTime(incident.last_seen_at)}
                                    </p>

                                    {incident.last_execution_id && (
                                        <Link
                                            to={`/executions/${incident.last_execution_id}/monitor`}
                                            aria-label={`Show last failed run: ${incident.workflow_name}`}
                                            className="mt-2 inline-block font-medium text-brand-blue hover:text-brand-blue-dark"
                                        >
                                            Show last failed run
                                        </Link>
                                    )}
                                </div>
                            </div>
                        </GlassCard>
                    </li>
                ))}
            </ul>

            {open > latest.length && (
                <p className="mt-4 text-sm text-gray-700">
                    Showing the latest {latest.length} of {open.toLocaleString()}.
                </p>
            )}
        </>
    );
}
