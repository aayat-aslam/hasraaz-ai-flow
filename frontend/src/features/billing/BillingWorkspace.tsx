import { useEffect, useRef, useState } from "react";

import { isAxiosError } from "axios";
import {
    Bot,
    CircleCheck,
    CircleDollarSign,
    Clock,
    ReceiptText,
    Workflow,
} from "lucide-react";
import { Link, useSearchParams } from "react-router-dom";

import { billingApi } from "../../api/billingApi";
import Loader from "../../components/Loader";
import Pagination from "../../components/Pagination";
import { PLAIN_BUTTON } from "../../utils/depth";
import CurrentPlan from "./components/CurrentPlan";
import InvoiceTable from "./components/InvoiceTable";
import PlanCard from "./components/PlanCard";
import UsageMeter from "./components/UsageMeter";
import type {
    BillingPlan,
    BillingProvider,
    BillingSubscription,
    BillingSummary,
    PaginatedInvoices,
} from "./types/billing";
import {
    formatBillingMonth,
    formatMicrodollars,
    isSafeProviderUrl,
} from "./utils";

const REFRESH_MS = 10_000;

interface Props {
    organizationId: string;
    canManage: boolean;
    mode: "billing" | "pricing";
}

interface BillingData {
    summary: BillingSummary;
    plans: BillingPlan[];
    invoices: PaginatedInvoices | null;
}

const answerTo = (error: unknown) =>
    isAxiosError<{ message?: string }>(error) ? error.response : undefined;

export default function BillingWorkspace({
    organizationId,
    canManage,
    mode,
}: Props) {
    const [data, setData] = useState<BillingData | null>(null);
    const [problem, setProblem] = useState<"failed" | "denied" | null>(null);
    const [page, setPage] = useState(1);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<{
        text: string;
        failed?: boolean;

        // Shown only as long as this subscription is the current one.
        subscriptionId?: string;
    } | null>(null);

    // Raised to load at once instead of with the next refresh.
    const [reloads, setReloads] = useState(0);

    // Stripe sends customers back here once they have paid. The address alone
    // proves nothing, so the subscription decides what is shown.
    const [params, setParams] = useSearchParams();
    const [returned] = useState(params.get("checkout") === "returned");

    const checkoutKeys = useRef<Record<string, string>>({});

    useEffect(() => {
        let active = true;
        let timer: ReturnType<typeof setTimeout>;

        const load = async () => {
            try {
                const [summary, plans, invoices] = await Promise.all([
                    billingApi.summary(organizationId),
                    mode === "pricing" ? billingApi.plans(organizationId) : [],
                    mode === "billing"
                        ? billingApi.invoices(organizationId, page)
                        : null,
                ]);

                if (!active) return;

                setData({ summary, plans, invoices });
                setProblem(null);
            } catch (error) {
                if (!active) return;

                if (answerTo(error)?.status === 403) {
                    // What was loaded before may no longer be shown either.
                    setData(null);
                    setProblem("denied");

                    return;
                }

                // The last data stays while it is tried again.
                setProblem("failed");
            }

            timer = setTimeout(() => void load(), REFRESH_MS);
        };

        void load();

        return () => {
            active = false;
            clearTimeout(timer);
        };
    }, [organizationId, page, mode, reloads]);

    // Shown at once, so nothing can be sent twice until it is loaded again.
    const showSubscription = (subscription: BillingSubscription) =>
        setData(
            (before) =>
                before && {
                    ...before,
                    summary: { ...before.summary, subscription },
                }
        );

    const checkout = async (plan: BillingPlan, provider: BillingProvider) => {
        if (busy || !canManage) return;

        setBusy(true);
        setMessage(null);

        const operation = `${plan.code}:${provider}`;

        checkoutKeys.current[operation] ??= crypto.randomUUID();

        try {
            const subscription = await billingApi.checkout(
                organizationId,
                plan.code,
                provider,
                checkoutKeys.current[operation]
            );

            delete checkoutKeys.current[operation];
            showSubscription(subscription);

            if (
                subscription.checkout_url &&
                isSafeProviderUrl(subscription.checkout_url)
            ) {
                window.location.assign(subscription.checkout_url);

                return;
            }

            // An unknown one is explained next to the subscription.
            if (subscription.status !== "unknown") {
                setMessage({ text: "Your checkout is being prepared." });
            }
        } catch (error) {
            const answer = answerTo(error);

            // The server repeats its answer to a used key, so the next try
            // needs a new one. Without an answer the checkout may exist, and
            // the same key finds it.
            if (answer) {
                delete checkoutKeys.current[operation];
            }

            setMessage({
                text:
                    answer?.data?.message ??
                    "The checkout could not be confirmed. Please try again.",
                failed: true,
            });
        } finally {
            setBusy(false);
            setReloads((count) => count + 1);
        }
    };

    const cancel = async (subscription: BillingSubscription) => {
        if (
            busy ||
            !canManage ||
            !window.confirm(
                "Cancel the renewal? You keep your plan until the end of the period you paid for."
            )
        ) {
            return;
        }

        setBusy(true);
        setMessage(null);

        try {
            await billingApi.cancel(organizationId);

            showSubscription({ ...subscription, cancel_state: "requested" });
            setMessage({
                text: "Your cancellation was requested.",
                subscriptionId: subscription.id,
            });
        } catch (error) {
            setMessage({
                text:
                    answerTo(error)?.data?.message ??
                    "The cancellation could not be confirmed. Please try again.",
                failed: true,
            });
        } finally {
            setBusy(false);
            setReloads((count) => count + 1);
        }
    };

    const summary = data?.summary;
    const subscription = summary?.subscription ?? null;
    const currentPlan = summary?.entitlement.plan;
    const usage = summary?.usage;
    const invoices = data?.invoices;

    const messageApplies =
        !message?.subscriptionId || message.subscriptionId === subscription?.id;

    const confirming =
        returned &&
        ["creating", "pending"].includes(subscription?.status ?? "");
    const received =
        returned &&
        subscription?.status === "active" &&
        subscription.cancel_state === "none";

    // Or the message would come back each time the page is reloaded.
    const outdated = received && params.has("checkout");

    useEffect(() => {
        if (outdated) setParams({}, { replace: true });
    }, [outdated, setParams]);

    // Why the plans below can't be chosen.
    const blocked = !canManage
        ? "Only members who manage billing can choose a plan."
        : subscription
          ? "You can choose another plan once your current subscription or checkout has ended."
          : null;

    return (
        <main className="mx-auto max-w-7xl space-y-8 px-6 py-8">
            <header className="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold">
                        {mode === "billing"
                            ? "Billing & Subscription"
                            : "Pricing Plans"}
                    </h1>

                    <p className="mt-1 text-gray-600">
                        {mode === "billing"
                            ? "See your plan, what you have used and your invoices."
                            : "Choose the plan that fits your organization."}
                    </p>
                </div>

                <Link
                    to={mode === "billing" ? "/pricing" : "/billing"}
                    className={`rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium ${PLAIN_BUTTON}`}
                >
                    {mode === "billing" ? "View Plans" : "Back to Billing"}
                </Link>
            </header>

            {problem && (
                <p
                    role="alert"
                    className="rounded-lg bg-brand-red-light p-4 text-sm text-brand-red-dark"
                >
                    {problem === "denied"
                        ? "You don't have access to this organization's billing."
                        : "Unable to load the latest billing information. Trying again..."}
                </p>
            )}

            {(confirming || received) && (
                <p
                    role="status"
                    className={`flex items-center gap-3 rounded-lg p-4 text-sm ${
                        received
                            ? "bg-brand-green-light text-brand-green-dark"
                            : "bg-amber-100 text-amber-900"
                    }`}
                >
                    {received ? (
                        <CircleCheck
                            aria-hidden="true"
                            className="size-5 shrink-0"
                        />
                    ) : (
                        <Clock aria-hidden="true" className="size-5 shrink-0" />
                    )}
                    {received
                        ? `Payment received. Your ${currentPlan?.name ?? "new"} plan is active.`
                        : "Thank you! We are confirming your payment. This page updates by itself, so please don't pay again."}
                </p>
            )}

            {message && messageApplies && (
                <p
                    role={message.failed ? "alert" : "status"}
                    className={`rounded-lg p-4 text-sm ${
                        message.failed
                            ? "bg-brand-red-light text-brand-red-dark"
                            : "bg-brand-green-light text-brand-green-dark"
                    }`}
                >
                    {message.text}
                </p>
            )}

            {!data && !problem && <Loader label="Loading billing..." />}

            {summary && (mode === "billing" || subscription) && (
                <CurrentPlan
                    summary={summary}
                    canManage={canManage}
                    busy={busy}
                    confirming={confirming}
                    onCancel={() => subscription && void cancel(subscription)}
                />
            )}

            {mode === "billing" && currentPlan && usage && (
                <section>
                    <h2 className="text-lg font-semibold">Monthly usage</h2>

                    <p className="mt-1 mb-4 text-sm text-gray-600">
                        {formatBillingMonth(usage.period)}. Starts again with
                        each month, in UTC.
                    </p>

                    <div className="grid gap-6 lg:grid-cols-3">
                        <UsageMeter
                            icon={Workflow}
                            tone="blue"
                            label="Workflow runs"
                            used={usage.execution_count}
                            limit={currentPlan.execution_limit}
                        />

                        <UsageMeter
                            icon={Bot}
                            tone="amber"
                            label="AI tokens"
                            used={
                                usage.ai_used_tokens + usage.ai_reserved_tokens
                            }
                            reserved={usage.ai_reserved_tokens}
                            limit={currentPlan.ai_token_limit}
                        />

                        <UsageMeter
                            icon={CircleDollarSign}
                            tone="green"
                            label="Estimated AI cost"
                            used={
                                usage.ai_used_cost_micros +
                                usage.ai_reserved_cost_micros
                            }
                            reserved={usage.ai_reserved_cost_micros}
                            limit={currentPlan.ai_cost_limit_micros}
                            format={formatMicrodollars}
                        />
                    </div>
                </section>
            )}

            {mode === "pricing" && data && (
                <section aria-label="Plans" className="space-y-6">
                    {blocked && (
                        <p className="text-sm text-gray-700">{blocked}</p>
                    )}

                    <div className="grid gap-6 sm:grid-cols-2 xl:grid-cols-4">
                        {data.plans.map((plan) => (
                            <PlanCard
                                key={plan.code}
                                plan={plan}
                                current={currentPlan?.code === plan.code}
                                disabled={busy || blocked !== null}
                                onSubscribe={(provider) =>
                                    void checkout(plan, provider)
                                }
                            />
                        ))}
                    </div>
                </section>
            )}

            {invoices && (
                <section>
                    <h2 className="mb-4 text-lg font-semibold">Invoices</h2>

                    {invoices.data.length > 0 ? (
                        <InvoiceTable invoices={invoices.data} />
                    ) : (
                        <div className="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center">
                            <ReceiptText
                                aria-hidden="true"
                                className="mx-auto mb-3 size-8 text-gray-400"
                            />

                            <p className="font-semibold">No invoices yet</p>

                            <p className="mt-1 text-sm text-gray-500">
                                They appear here after your first payment.
                            </p>
                        </div>
                    )}

                    <Pagination
                        page={invoices.current_page}
                        lastPage={invoices.last_page}
                        onChange={setPage}
                    />
                </section>
            )}
        </main>
    );
}
