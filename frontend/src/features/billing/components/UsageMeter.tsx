import type { LucideIcon } from "lucide-react";

import GlassCard from "../../../components/GlassCard";
import IconTile, { type Tone } from "../../../components/IconTile";
import { usagePercentage } from "../utils/billingFormat";

interface Props {
    icon: LucideIcon;
    tone: Tone;
    title: string;
    used: number;
    limit: number;
    // Held for AI calls, and counted on top of `used`.
    reserved?: number;
    format?: (value: number) => string;
}

export default function UsageMeter({
    icon,
    tone,
    title,
    used,
    limit,
    reserved = 0,
    format = (value) => value.toLocaleString(),
}: Props) {
    const total = used + reserved;
    const percentage = usagePercentage(total, limit);

    const colour =
        percentage >= 100
            ? "bg-brand-red"
            : percentage >= 80
              ? "bg-brand-amber"
              : "bg-brand-green";

    return (
        <GlassCard colour={`var(--color-brand-${tone})`} className="p-5">
            <div className="flex items-center gap-3">
                <IconTile icon={icon} tone={tone} />

                <h3 className="text-sm text-gray-700">{title}</h3>

                <span className="ml-auto text-sm font-semibold tabular-nums">
                    {Math.round(percentage)}%
                </span>
            </div>

            <p className="mt-3 text-2xl font-bold">
                {format(total)}{" "}
                <span className="text-sm font-normal text-gray-700">
                    of {format(limit)}
                </span>
            </p>

            <div
                className="mt-3 h-2 overflow-hidden rounded-full bg-slate-900/10"
                role="progressbar"
                aria-label={title}
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={Math.round(percentage)}
            >
                <div
                    className={`h-full rounded-full ${colour}`}
                    style={{ width: `${percentage}%` }}
                />
            </div>

            {reserved > 0 && (
                <p className="mt-2 text-sm text-gray-700">
                    {format(reserved)} held for calls without a result yet
                </p>
            )}
        </GlassCard>
    );
}
