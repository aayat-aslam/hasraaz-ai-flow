import { useEffect, useState } from "react";

import {
    Bot,
    CircleCheck,
    CircleDollarSign,
    Clock,
    ReceiptText,
    Workflow,
} from "lucide-react";
import { useSearchParams } from "react-router-dom";

import {
    cancelBillingSubscription,
    getBillingInvoices,
} from "../../../api/billingApi";
import Loader from "../../../components/Loader";
import Pagination from "../../../components/Pagination";
import BillingHeader from "../components/BillingHeader";
import BillingMessage from "../components/BillingMessage";
import CurrentPlan from "../components/CurrentPlan";
import InvoiceTable from "../components/InvoiceTable";
import UsageMeter from "../components/UsageMeter";
import { answerTo, useBilling } from "../hooks/useBilling";
import { useBillingAccess } from "../hooks/useBillingAccess";
import type { InvoicePage } from "../types";
import { formatBillingMonth, formatMicros } from "../utils/billingFormat";

const INVOICES_MS = 15_000;

interface Props {
    organizationId: string;
    canManage: boolean;
}

function BillingContent({ organizationId, canManage }: Props) {
    const { billing, loading, error, denied, refresh, showSubscription } =
        useBilling(organizationId);

    const [invoices, setInvoices] = useState<InvoicePage | null>(null);
    const [invoicesFailed, setInvoicesFailed] = useState(false);
    const [page, setPage] = useState(1);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<{
        text: string;
        failed: boolean;

        // Shown only as long as this subscription is the current one.
        subscriptionId?: string;
    } | null>(null);

    // Stripe sends customers back here once they have paid. The address alone
    // proves nothing, so the subscription decides what is shown.
    const [params, setParams] = useSearchParams();
    const [returned] = useState(params.get("checkout") === "returned");

    const plan = billing?.plan;
    const subscription = billing?.subscription ?? null;
    const usage = billing?.usage;
    const status = subscription?.status;

    // The status too: a payment that is confirmed brings an invoice.
    useEffect(() => {
        if (denied) return;

        let active = true;
        let timer: ReturnType<typeof setTimeout>;

        const load = async () => {
            try {
                const result = await getBillingInvoices(organizationId, page);

                if (!active) return;

                setInvoices(result);
                setInvoicesFailed(false);
            } catch {
                if (!active) return;

                setInvoicesFailed(true);
            }

            timer = setTimeout(() => void load(), INVOICES_MS);
        };

        void load();

        return () => {
            active = false;
            clearTimeout(timer);
        };
    }, [organizationId, page, denied, status]);

    async function cancel() {
        if (
            !subscription ||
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
            await cancelBillingSubscription(organizationId);

            showSubscription({ cancel_state: "requested" });
            setMessage({
                text: "Your cancellation was requested.",
                failed: false,
                subscriptionId: subscription.id,
            });
        } catch (failure) {
            setMessage({
                text:
                    answerTo(failure)?.data?.message ??
                    "The cancellation could not be confirmed. Please try again.",
                failed: true,
            });
        } finally {
            setBusy(false);
            void refresh();
        }
    }

    const messageApplies =
        !message?.subscriptionId || message.subscriptionId === subscription?.id;

    const confirming =
        returned && ["creating", "pending"].includes(status ?? "");
    const received =
        returned &&
        status === "active" &&
        subscription?.cancel_state === "none";

    // Or the message would come back each time the page is reloaded.
    const outdated = received && params.has("checkout");

    useEffect(() => {
        if (outdated) setParams({}, { replace: true });
    }, [outdated, setParams]);

    return (
        <main className="mx-auto max-w-7xl space-y-8 px-6 py-8">
            <BillingHeader
                title="Billing & Subscription"
                text="See your plan, what you have used and your invoices."
                to="/pricing"
                link="View Plans"
            />

            {error && <BillingMessage tone="error">{error}</BillingMessage>}

            {confirming && (
                <BillingMessage tone="waiting">
                    <Clock aria-hidden="true" className="size-5 shrink-0" />
                    Thank you! We are confirming your payment. This page updates
                    by itself, so please don't pay again.
                </BillingMessage>
            )}

            {received && (
                <BillingMessage tone="success">
                    <CircleCheck
                        aria-hidden="true"
                        className="size-5 shrink-0"
                    />
                    {`Payment received. Your ${plan?.name ?? "new"} plan is active.`}
                </BillingMessage>
            )}

            {message && messageApplies && (
                <BillingMessage tone={message.failed ? "error" : "success"}>
                    {message.text}
                </BillingMessage>
            )}

            {loading && <Loader label="Loading billing..." />}

            {billing && (
                <CurrentPlan
                    billing={billing}
                    canManage={canManage}
                    busy={busy}
                    confirming={confirming}
                    onCancel={() => void cancel()}
                />
            )}

            {plan && usage && (
                <section>
                    <h2 className="text-lg font-semibold">Monthly usage</h2>

                    <p className="mt-1 mb-4 text-sm text-gray-600">
                        {formatBillingMonth(usage.period_start)}. Starts again
                        with each month, in UTC.
                    </p>

                    <div className="grid gap-6 lg:grid-cols-3">
                        <UsageMeter
                            icon={Workflow}
                            tone="blue"
                            title="Workflow runs"
                            used={usage.execution_count}
                            limit={plan.execution_limit}
                        />

                        <UsageMeter
                            icon={Bot}
                            tone="amber"
                            title="AI tokens"
                            used={usage.ai_tokens_used}
                            reserved={usage.ai_tokens_reserved}
                            limit={plan.ai_token_limit}
                        />

                        <UsageMeter
                            icon={CircleDollarSign}
                            tone="green"
                            title="Estimated AI cost"
                            used={usage.ai_cost_used_micros}
                            reserved={usage.ai_cost_reserved_micros}
                            limit={plan.ai_cost_limit_micros}
                            format={formatMicros}
                        />
                    </div>
                </section>
            )}

            {billing && (invoices || invoicesFailed) && (
                <section>
                    <h2 className="mb-4 text-lg font-semibold">Invoices</h2>

                    {invoicesFailed && (
                        <div className="mb-4">
                            <BillingMessage tone="error">
                                Unable to load the invoices. Trying again...
                            </BillingMessage>
                        </div>
                    )}

                    {invoices && invoices.data.length > 0 && (
                        <InvoiceTable invoices={invoices.data} />
                    )}

                    {invoices?.data.length === 0 && (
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

                    {invoices && (
                        <Pagination
                            page={invoices.current_page}
                            lastPage={invoices.last_page}
                            onChange={setPage}
                        />
                    )}
                </section>
            )}
        </main>
    );
}

export default function BillingPage() {
    const access = useBillingAccess();

    if (!access) {
        return <div className="p-6">Billing access denied.</div>;
    }

    return <BillingContent key={access.organizationId} {...access} />;
}
