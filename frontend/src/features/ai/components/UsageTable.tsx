import type { CSSProperties } from "react";

import GlassCard from "../../../components/GlassCard";
import {
    providerColours,
    providerNames,
    type AiCallStatus,
    type AiUsage,
} from "../types/ai";
import { usd } from "../utils/format";
import ProviderLogo from "./ProviderLogo";

const statuses: Record<AiCallStatus, { label: string; className: string }> = {
    started: { label: "In progress", className: "bg-slate-100 text-slate-700" },
    completed: {
        label: "Completed",
        className: "bg-brand-green-light text-brand-green-dark",
    },
    failed: {
        label: "Failed",
        className: "bg-brand-red-light text-brand-red-dark",
    },
    rejected: {
        label: "Rejected",
        className: "bg-brand-red-light text-brand-red-dark",
    },
    unknown: {
        label: "Unconfirmed",
        className: "bg-brand-amber/20 text-slate-900",
    },
};

// Short versions of the messages shown on a failed run.
const reasons: Record<string, string> = {
    provider_http_400: "The provider rejected the request.",
    provider_http_401: "The provider rejected the API key.",
    provider_http_402: "Your provider account has no credit left, or its plan doesn't include this.",
    provider_location_missing: "The connection has no valid Azure resource name or AWS region.",
    provider_voice_not_found: "ElevenLabs doesn't have this voice for your account.",
    provider_http_403: "The provider rejected the API key.",
    provider_http_404: "Your account doesn't have this model.",
    provider_http_422: "The provider rejected the request.",
    provider_http_429: "The provider's rate limit or quota was reached.",
    output_limit_reached: "The answer was cut off at the token limit.",
    refused: "The model declined to answer.",
    invalid_or_incomplete_output: "The answer was empty or in the wrong format.",
};

function reason({ status, error_code }: AiUsage) {
    if (status === "unknown") {
        return "No usable answer. The provider may still charge for it.";
    }

    return error_code
        ? (reasons[error_code] ?? "The call didn't succeed.")
        : null;
}

const number = (value: number | null) => value?.toLocaleString() ?? "Unknown";

const duration = (ms: number | null) => {
    if (ms === null) return "Unknown";

    return ms < 1000 ? `${ms} ms` : `${(ms / 1000).toFixed(1)} s`;
};

// A rejected call was never processed, so it used nothing.
const amount = (row: AiUsage, value: string) =>
    row.status === "started" || row.status === "rejected" ? "–" : value;

export default function UsageTable({ rows }: { rows: AiUsage[] }) {
    return (
        <GlassCard colour="#94a3b8" reacts={false} className="p-px">
            {/* About ten rows high. It can be focused, so the arrow keys
                scroll it. */}
            <div
                role="region"
                aria-label="AI calls"
                tabIndex={0}
                className="max-h-[49rem] overflow-auto rounded-[calc(var(--radius-xl)-1px)]"
            >
                <table className="w-full text-left text-sm">
                    <thead className="sticky top-0 z-10 bg-slate-100/90 whitespace-nowrap shadow-[0_1px_0_rgb(15_23_42/0.1)] backdrop-blur-md">
                        <tr>
                            <th className="p-4">Model</th>
                            <th className="p-4">Workflow</th>
                            <th className="p-4">Status</th>
                            <th className="p-4 text-right">Input tokens</th>
                            <th className="p-4 text-right">Output tokens</th>
                            <th className="p-4 text-right">Estimated cost</th>
                            <th className="p-4 text-right">Duration</th>
                            <th className="p-4">Date</th>
                        </tr>
                    </thead>

                    <tbody>
                        {rows.map((row) => {
                            const status = statuses[row.status];
                            const why = reason(row);

                            return (
                                <tr
                                    key={row.id}
                                    className="glass-row border-b border-slate-900/10 align-top last:border-0"
                                    style={
                                        {
                                            "--row": providerColours[row.provider],
                                        } as CSSProperties
                                    }
                                >
                                    <td className="p-4 whitespace-nowrap">
                                        <div className="flex gap-3">
                                            <ProviderLogo provider={row.provider} />

                                            <div>
                                                <p className="font-medium">
                                                    {row.model}
                                                </p>
                                                <p className="text-gray-700">
                                                    {providerNames[row.provider]}
                                                </p>
                                            </div>
                                        </div>
                                    </td>

                                    <td className="min-w-36 p-4 break-words">
                                        {row.workflow_name}
                                    </td>

                                    <td className="p-4">
                                        <span
                                            className={`inline-block rounded-full px-3 py-1 text-xs font-medium whitespace-nowrap ${status.className}`}
                                        >
                                            {status.label}
                                        </span>

                                        {why && (
                                            <p className="mt-1 min-w-44 text-xs text-gray-700">
                                                {why}
                                            </p>
                                        )}
                                    </td>

                                    <td className="p-4 text-right tabular-nums">
                                        {amount(row, number(row.input_tokens))}
                                    </td>

                                    <td className="p-4 text-right tabular-nums">
                                        {amount(row, number(row.output_tokens))}
                                    </td>

                                    <td className="p-4 text-right tabular-nums">
                                        {amount(
                                            row,
                                            row.estimated_cost_micros === null
                                                ? "Unknown"
                                                : usd(row.estimated_cost_micros)
                                        )}
                                    </td>

                                    <td className="p-4 text-right whitespace-nowrap tabular-nums">
                                        {row.status === "started"
                                            ? "–"
                                            : duration(row.latency_ms)}
                                    </td>

                                    <td className="p-4 whitespace-nowrap">
                                        {new Date(row.created_at).toLocaleString(
                                            undefined,
                                            {
                                                dateStyle: "medium",
                                                timeStyle: "short",
                                            }
                                        )}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </GlassCard>
    );
}
