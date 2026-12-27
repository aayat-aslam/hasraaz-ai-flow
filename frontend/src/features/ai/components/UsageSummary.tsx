import {
    ArrowLeftRight,
    CircleCheck,
    CircleDollarSign,
    Zap,
    type LucideIcon,
} from "lucide-react";

import BlockSide from "../../../components/BlockSide";
import IconTile, { type Tone } from "../../../components/IconTile";
import type { AiUsageSummary } from "../types/ai";
import { usd } from "../utils/format";

export default function UsageSummary({ summary }: { summary: AiUsageSummary }) {
    const {
        calls,
        completed,
        input_tokens,
        output_tokens,
        estimated_cost_micros,
        without_cost,
    } = summary;

    const cards: {
        icon: LucideIcon;
        tone: Tone;
        colour: string;
        label: string;
        value: string;
        detail: string;
    }[] = [
        {
            icon: CircleDollarSign,
            tone: "blue",
            colour: "var(--color-brand-blue)",
            label: "Estimated cost",
            value: usd(estimated_cost_micros),
            detail: without_cost
                ? `Not counting ${without_cost.toLocaleString()} ${
                      without_cost === 1 ? "call" : "calls"
                  } with an unknown cost`
                : "All calls so far",
        },
        {
            icon: Zap,
            tone: "amber",
            colour: "var(--color-brand-amber)",
            label: "AI calls",
            value: calls.toLocaleString(),
            detail: "All calls so far",
        },
        {
            icon: CircleCheck,
            tone: "green",
            colour: "var(--color-brand-green)",
            label: "Completed",
            value: calls
                ? `${Math.floor((completed / calls) * 100)}%`
                : "None yet",
            detail: `${completed.toLocaleString()} of ${calls.toLocaleString()} calls`,
        },
        {
            icon: ArrowLeftRight,
            tone: "red",
            colour: "var(--color-brand-red)",
            label: "Tokens",
            value: (input_tokens + output_tokens).toLocaleString(),
            detail: `${input_tokens.toLocaleString()} in · ${output_tokens.toLocaleString()} out`,
        },
    ];

    return (
        <dl className="isolate grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
            {cards.map(({ icon, tone, colour, label, value, detail }) => (
                <div
                    key={label}
                    className="group relative rounded-xl border border-slate-200 bg-linear-to-b from-white to-slate-100 p-5"
                >
                    <dt className="flex items-center gap-3 text-sm text-gray-500">
                        <BlockSide colour={colour} />
                        <IconTile icon={icon} tone={tone} raised />
                        {label}
                    </dt>

                    <dd className="mt-3 text-2xl font-bold break-words">
                        {value}
                    </dd>

                    <dd className="mt-1 text-sm text-gray-500">{detail}</dd>
                </div>
            ))}
        </dl>
    );
}
