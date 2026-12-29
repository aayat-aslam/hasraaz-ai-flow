import { useEffect, useRef, useState } from "react";

import {
    createBillingCheckout,
    getBillingPlans,
} from "../../../api/billingApi";
import Loader from "../../../components/Loader";
import BillingHeader from "../components/BillingHeader";
import BillingMessage from "../components/BillingMessage";
import CurrentPlan from "../components/CurrentPlan";
import PricingCard from "../components/PricingCard";
import { answerTo, useBilling } from "../hooks/useBilling";
import { useBillingAccess } from "../hooks/useBillingAccess";
import type { BillingPlan, PaymentProvider } from "../types";
import { linkOrNull, trustedCheckoutUrl } from "../utils/billingFormat";
import { uuid } from "../../../utils/network";

const RETRY_MS = 5_000;

interface Props {
    organizationId: string;
    canManage: boolean;
}

function PricingContent({ organizationId, canManage }: Props) {
    const { billing, error, denied, refresh, showSubscription } =
        useBilling(organizationId);

    const [plans, setPlans] = useState<BillingPlan[] | null>(null);
    const [plansFailed, setPlansFailed] = useState(false);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<{
        text: string;
        failed: boolean;
    } | null>(null);

    const busyRef = useRef(false);
    const keys = useRef<Record<string, string>>({});

    useEffect(() => {
        let active = true;
        let timer: ReturnType<typeof setTimeout>;

        const load = async () => {
            try {
                const data = await getBillingPlans(organizationId);

                if (!active) return;

                setPlans(data);
                setPlansFailed(false);
            } catch {
                if (!active) return;

                setPlansFailed(true);
                timer = setTimeout(() => void load(), RETRY_MS);
            }
        };

        void load();

        return () => {
            active = false;
            clearTimeout(timer);
        };
    }, [organizationId]);

    async function checkout(plan: string, provider: PaymentProvider) {
        if (busyRef.current || !canManage) {
            return;
        }

        busyRef.current = true;
        setBusy(true);
        setMessage(null);

        const operation = `${plan}:${provider}`;

        keys.current[operation] ??= uuid();

        try {
            const result = await createBillingCheckout(
                organizationId,
                plan,
                provider,
                keys.current[operation]
            );

            delete keys.current[operation];

            showSubscription({
                id: result.id,
                plan_code: plan,
                provider: result.provider,
                status: result.status,
                checkout_url: result.checkout_url,
            });

            const url = linkOrNull(
                trustedCheckoutUrl,
                result.checkout_url,
                provider
            );

            if (url) {
                window.location.assign(url);

                return;
            }

            // An unknown one is explained next to the subscription.
            if (result.status !== "unknown") {
                setMessage({
                    text: "Your checkout is being prepared.",
                    failed: false,
                });
            }
        } catch (failure) {
            const answer = answerTo(failure);

            // The server repeats its answer to a used key, so the next try
            // needs a new one. Without an answer the checkout may exist, and
            // the same key finds it.
            if (answer) {
                delete keys.current[operation];
            }

            setMessage({
                text:
                    answer?.data?.message ??
                    "The checkout could not be confirmed. Please try again.",
                failed: true,
            });
        } finally {
            busyRef.current = false;
            setBusy(false);
            void refresh();
        }
    }

    const problem =
        error ??
        (plansFailed ? "Unable to load the plans. Trying again..." : null);

    // Why the plans below can't be chosen.
    const blocked = !canManage
        ? "Only members who manage billing can choose a plan."
        : billing?.subscription
          ? "You can choose another plan once your current subscription or checkout has ended."
          : null;

    return (
        <main className="mx-auto max-w-7xl space-y-8 px-6 py-8">
            <BillingHeader
                title="Pricing Plans"
                text="Choose the plan that fits your organization."
                to="/billing"
                link="Back to Billing"
            />

            {problem && <BillingMessage tone="error">{problem}</BillingMessage>}

            {message && (
                <BillingMessage tone={message.failed ? "error" : "success"}>
                    {message.text}
                </BillingMessage>
            )}

            {(!billing || !plans) && !problem && (
                <Loader label="Loading plans..." />
            )}

            {billing?.subscription && (
                <CurrentPlan billing={billing} canManage={canManage} />
            )}

            {billing && plans && !denied && (
                <section aria-label="Plans" className="space-y-6">
                    {blocked && (
                        <p className="text-sm text-gray-700">{blocked}</p>
                    )}

                    <div className="grid gap-6 sm:grid-cols-2 xl:grid-cols-4">
                        {plans.map((plan) => (
                            <PricingCard
                                key={plan.code}
                                plan={plan}
                                current={billing.plan?.code === plan.code}
                                disabled={busy || blocked !== null}
                                onCheckout={(code, provider) =>
                                    void checkout(code, provider)
                                }
                            />
                        ))}
                    </div>
                </section>
            )}
        </main>
    );
}

export default function PricingPage() {
    const access = useBillingAccess();

    if (!access) {
        return <div className="p-6">Billing access denied.</div>;
    }

    return <PricingContent key={access.organizationId} {...access} />;
}
