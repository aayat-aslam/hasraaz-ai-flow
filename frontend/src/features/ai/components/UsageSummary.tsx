import {
    ArrowLeftRight,
    CircleCheck,
    CircleDollarSign,
    Zap,
    type LucideIcon,
} from "lucide-react";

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
        label: string;
        value: string;
        detail: string;
    }[] = [
        {
            icon: CircleDollarSign,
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
            label: "AI calls",
            value: calls.toLocaleString(),
            detail: "All calls so far",
        },
        {
            icon: CircleCheck,
            label: "Completed",
            value: calls
                ? `${Math.floor((completed / calls) * 100)}%`
                : "None yet",
            detail: `${completed.toLocaleString()} of ${calls.toLocaleString()} calls`,
        },
        {
            icon: ArrowLeftRight,
            label: "Tokens",
            value: (input_tokens + output_tokens).toLocaleString(),
            detail: `${input_tokens.toLocaleString()} in · ${output_tokens.toLocaleString()} out`,
        },
    ];

    return (
        <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            {cards.map(({ icon: Icon, label, value, detail }) => (
                <div
                    key={label}
                    className="rounded-xl border border-slate-200 bg-white p-5"
                >
                    <dt className="flex items-center gap-2 text-sm text-gray-500">
                        <Icon
                            aria-hidden="true"
                            size={18}
                            className="text-brand-blue"
                        />
                        {label}
                    </dt>

                    <dd className="mt-2 text-2xl font-bold break-words">
                        {value}
                    </dd>

                    <dd className="mt-1 text-sm text-gray-500">{detail}</dd>
                </div>
            ))}
        </dl>
    );
}
