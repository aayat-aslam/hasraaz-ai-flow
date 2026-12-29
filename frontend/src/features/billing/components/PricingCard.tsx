import {
    Bot,
    Building2,
    CircleCheck,
    CircleDollarSign,
    Gift,
    Rocket,
    Workflow,
    Zap,
    type LucideIcon,
} from "lucide-react";

import GlassCard from "../../../components/GlassCard";
import IconTile, { type Tone } from "../../../components/IconTile";
import { PRIMARY_BUTTON } from "../../../utils/depth";
import type { BillingPlan, PaymentProvider } from "../types";
import {
    formatMicros,
    formatMoney,
    providerNames,
} from "../utils/billingFormat";

const looks: Record<string, { icon: LucideIcon; tone: Tone }> = {
    trial: { icon: Gift, tone: "green" },
    starter: { icon: Rocket, tone: "blue" },
    professional: { icon: Zap, tone: "amber" },
    business: { icon: Building2, tone: "red" },
};

interface Props {
    plan: BillingPlan;
    current: boolean;
    disabled: boolean;
    onCheckout: (plan: string, provider: PaymentProvider) => void;
}

export default function PricingCard({
    plan,
    current,
    disabled,
    onCheckout,
}: Props) {
    const { icon, tone } = looks[plan.code] ?? looks.starter;
    const prices = plan.prices ?? [];

    // The provider only matters while there is a choice.
    const label = (provider: PaymentProvider) =>
        prices.length > 1
            ? `Start Subscription with ${providerNames[provider]}`
            : "Start Subscription";

    const features: [LucideIcon, string][] = [
        [Workflow, `${plan.execution_limit.toLocaleString()} workflow runs`],
        [Bot, `${plan.ai_token_limit.toLocaleString()} AI tokens`],
        [
            CircleDollarSign,
            `${formatMicros(plan.ai_cost_limit_micros)} of AI use`,
        ],
    ];

    return (
        <GlassCard
            as="article"
            colour={`var(--color-brand-${tone})`}
            className="flex flex-col p-6"
        >
            <h2 className="flex items-center gap-3 text-lg font-semibold">
                <IconTile icon={icon} tone={tone} size="lg" />
                {plan.name}
            </h2>

            <p className="mt-5">
                <span className="text-3xl font-bold">
                    {plan.code === "trial"
                        ? "Free"
                        : prices[0]
                          ? formatMoney(
                                prices[0].amount_minor,
                                prices[0].currency,
                                0
                            )
                          : "—"}
                </span>{" "}
                <span className="text-sm text-gray-700">
                    {plan.code === "trial" ? "for 14 days" : "a month"}
                </span>
            </p>

            <p className="mt-5 text-sm text-gray-700">Each month:</p>

            <ul className="mt-3 mb-6 flex-1 space-y-3 text-sm">
                {features.map(([Icon, text]) => (
                    <li key={text} className="flex items-center gap-2.5">
                        <Icon
                            aria-hidden="true"
                            className="size-4 shrink-0 text-gray-500"
                        />
                        {text}
                    </li>
                ))}
            </ul>

            {current ? (
                <p className="flex items-center justify-center gap-2 rounded-lg bg-brand-green-light p-3 text-sm font-medium text-brand-green-dark">
                    <CircleCheck aria-hidden="true" className="size-4" />
                    Current plan
                </p>
            ) : plan.code === "trial" ? (
                <p className="text-sm text-gray-700">
                    Only for your first organization
                </p>
            ) : prices.length === 0 ? (
                <p className="text-sm text-gray-700">Not available yet</p>
            ) : (
                <div className="space-y-3">
                    {prices.map(({ provider }) => (
                        <button
                            key={provider}
                            type="button"
                            aria-label={`${label(provider)}: ${plan.name}`}
                            disabled={disabled}
                            onClick={() => onCheckout(plan.code, provider)}
                            className={`w-full rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-medium text-white hover:bg-brand-blue-dark disabled:cursor-not-allowed disabled:opacity-50 ${PRIMARY_BUTTON}`}
                        >
                            {label(provider)}
                        </button>
                    ))}
                </div>
            )}
        </GlassCard>
    );
}
