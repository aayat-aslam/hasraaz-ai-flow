import { CreditCard } from "lucide-react";

import GlassCard from "../../../components/GlassCard";
import IconTile from "../../../components/IconTile";
import { PLAIN_BUTTON, PRIMARY_BUTTON } from "../../../utils/depth";
import type { BillingSubscription, BillingSummary } from "../types";
import {
    formatBillingDate,
    linkOrNull,
    providerNames,
    trustedCheckoutUrl,
} from "../utils/billingFormat";
import Badge, { type BadgeTone } from "./Badge";

const entitlements: Record<
    BillingSummary["entitlement_status"],
    [BadgeTone, string]
> = {
    trialing: ["amber", "Trial"],
    active: ["green", "Active"],
    restricted: ["red", "Inactive"],
};

const statuses: Record<BillingSubscription["status"], [BadgeTone, string]> = {
    creating: ["slate", "Being prepared"],
    unknown: ["amber", "Not confirmed"],
    pending: ["amber", "Waiting for payment"],
    active: ["green", "Active"],
    past_due: ["red", "Payment overdue"],
    ended: ["slate", "Ended"],
};

const cancellations: Record<BillingSubscription["cancel_state"], string> = {
    none: "",
    requested: "Requested",
    sending: "Requested",
    sent: "Ends with the paid period",
    unknown: "Not confirmed. Contact support.",
    completed: "Ended",
};

interface Props {
    billing: BillingSummary;
    canManage: boolean;
    busy?: boolean;
    // Paid, but the payment provider hasn't confirmed it yet.
    confirming?: boolean;
    // Without it, the plan is only shown.
    onCancel?: () => void;
}

export default function CurrentPlan({
    billing: { entitlement_status, trial_ends_at, plan, subscription },
    canManage,
    busy = false,
    confirming = false,
    onCancel,
}: Props) {
    const expiresAt = {
        active: subscription?.paid_until ?? null,
        trialing: trial_ends_at,
        restricted: null,
    }[entitlement_status];

    const checkoutUrl =
        canManage && !confirming && subscription
            ? linkOrNull(
                  trustedCheckoutUrl,
                  subscription.checkout_url,
                  subscription.provider
              )
            : null;

    const canCancel =
        onCancel &&
        canManage &&
        subscription?.cancel_state === "none" &&
        ["active", "past_due"].includes(subscription.status);

    return (
        <GlassCard
            colour="var(--color-brand-blue)"
            reacts={false}
            className="flex flex-wrap items-start justify-between gap-6 p-6"
        >
            <div className="flex items-start gap-4">
                <IconTile icon={CreditCard} tone="blue" size="lg" />

                <div>
                    <p className="text-sm text-gray-700">Current plan</p>

                    <h2 className="mt-1 flex flex-wrap items-center gap-3 text-2xl font-bold">
                        {plan?.name ?? "No active plan"}
                        <Badge
                            tone={entitlements[entitlement_status][0]}
                            label={entitlements[entitlement_status][1]}
                        />
                    </h2>

                    <p className="mt-2 text-sm text-gray-700">
                        {expiresAt
                            ? `Access until ${formatBillingDate(expiresAt)}`
                            : "Workflows can't run without a plan."}
                    </p>
                </div>
            </div>

            {subscription && (
                <div className="space-y-4 text-sm">
                    <dl className="grid grid-cols-[auto_1fr] items-center gap-x-4 gap-y-2">
                        <dt className="text-gray-700">Paid with</dt>
                        <dd className="font-medium">
                            {providerNames[subscription.provider]}
                        </dd>

                        <dt className="text-gray-700">Subscription</dt>
                        <dd>
                            <Badge
                                tone={statuses[subscription.status][0]}
                                label={
                                    confirming
                                        ? "Confirming payment"
                                        : statuses[subscription.status][1]
                                }
                            />
                        </dd>

                        {subscription.cancel_state !== "none" && (
                            <>
                                <dt className="text-gray-700">Cancellation</dt>
                                <dd className="font-medium">
                                    {cancellations[subscription.cancel_state]}
                                </dd>
                            </>
                        )}
                    </dl>

                    {subscription.status === "unknown" && (
                        <p className="max-w-sm rounded-lg bg-amber-100 p-3 text-amber-900">
                            This checkout could not be confirmed. Contact
                            support before you pay again.
                        </p>
                    )}

                    {checkoutUrl && (
                        <a
                            href={checkoutUrl}
                            className={`inline-block rounded-lg bg-brand-blue px-4 py-2.5 font-medium text-white hover:bg-brand-blue-dark ${PRIMARY_BUTTON}`}
                        >
                            Continue checkout
                        </a>
                    )}

                    {canCancel && (
                        <button
                            type="button"
                            disabled={busy}
                            onClick={onCancel}
                            className={`rounded-lg border border-slate-300 bg-white px-4 py-2 font-medium text-brand-red-dark hover:bg-brand-red-light disabled:opacity-50 ${PLAIN_BUTTON}`}
                        >
                            Cancel renewal
                        </button>
                    )}
                </div>
            )}
        </GlassCard>
    );
}
