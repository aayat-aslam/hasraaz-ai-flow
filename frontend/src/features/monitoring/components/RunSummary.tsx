import { Activity, CircleCheck, Timer, Zap, type LucideIcon } from "lucide-react";

import GlassCard from "../../../components/GlassCard";
import IconTile, { type Tone } from "../../../components/IconTile";
import type { MonitoringDashboard } from "../types/monitoring";
import { duration } from "../utils/format";

type Props = Pick<MonitoringDashboard, "summary" | "active" | "period">;

export default function RunSummary({ summary, active, period }: Props) {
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
