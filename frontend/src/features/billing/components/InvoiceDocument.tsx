import type { ReactNode } from "react";

import {
    Building2,
    CalendarDays,
    CircleCheck,
    Clock,
    CreditCard,
    UserRound,
    type LucideIcon,
} from "lucide-react";

import logo from "../../../assets/hasraaz_logo.png";
import type { BillingInvoiceDetails } from "../types";
import { formatBillingDate, formatMoney, providerNames } from "../utils/billingFormat";

function LogoColours() {
    return (
        <div aria-hidden="true" className="grid h-1.5 grid-cols-4">
            <span className="bg-[var(--color-brand-blue)]" />
            <span className="bg-brand-amber" />
            <span className="bg-brand-red" />
            <span className="bg-brand-green" />
        </div>
    );
}

function Card({
    icon: Icon,
    colour,
    title,
    children,
}: {
    icon: LucideIcon;
    colour: string;
    title: string;
    children: ReactNode;
}) {
    return (
        <section
            className="min-w-0 rounded-xl border border-slate-200 border-t-4 p-4 text-sm"
            style={{ borderTopColor: colour }}
        >
            <h2 className="mb-3 flex items-center gap-2 text-xs font-semibold tracking-wider text-slate-700 uppercase">
                <Icon aria-hidden="true" size={16} className="shrink-0" />
                {title}
            </h2>
            {children}
        </section>
    );
}

/** The invoice itself, the same on screen and on paper. */
export default function InvoiceDocument({
    invoice,
}: {
    invoice: BillingInvoiceDetails;
}) {
    const { seller, customer } = invoice;
    const paid = invoice.status === "paid";
    const status = invoice.status.replaceAll("_", " ");
    const total = formatMoney(invoice.total_minor, invoice.currency);
    const amountPaid = formatMoney(invoice.amount_paid_minor, invoice.currency);
    const StatusIcon = paid ? CircleCheck : Clock;

    return (
        <article className="invoice-paper overflow-hidden rounded-2xl shadow-2xl print:rounded-none print:shadow-none">
            <LogoColours />

            {invoice.test && (
                <p className="bg-amber-100 px-6 py-2 text-center text-sm text-amber-900">
                    Test payment. No real money was charged.
                </p>
            )}

            <div className="space-y-8 p-5 sm:p-10 print:space-y-7 print:px-2 print:py-6">
                <header className="flex flex-wrap items-center justify-between gap-6">
                    <img
                        src={logo}
                        alt="Hasraaz AI Flow"
                        className="h-16 w-auto"
                    />

                    <div className="min-w-0 sm:text-right">
                        <h1 className="text-3xl font-extrabold tracking-wide text-brand-blue uppercase">
                            Invoice
                        </h1>
                        <p className="mt-1 text-sm break-all text-gray-600">
                            No. {invoice.id}
                        </p>
                    </div>
                </header>

                <section className="invoice-hero flex flex-wrap items-end justify-between gap-6 rounded-2xl p-6 text-[white] sm:p-8 print:p-6">
                    <div>
                        <p className="text-sm text-[white]/80">
                            {paid ? "Amount paid" : "Total"}
                        </p>
                        <p className="mt-1 text-4xl font-bold tracking-tight tabular-nums sm:text-5xl print:text-4xl">
                            {paid ? amountPaid : total}
                        </p>
                        <p
                            className={`mt-4 inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-semibold text-[#0f172a] capitalize ${
                                paid ? "bg-brand-green" : "bg-brand-amber"
                            }`}
                        >
                            <StatusIcon aria-hidden="true" size={16} />
                            {status}
                        </p>
                    </div>

                    {invoice.period_start && invoice.period_end && (
                        <div className="sm:text-right print:text-right">
                            <p className="flex items-center gap-1.5 text-sm text-[white]/80 sm:justify-end print:justify-end">
                                <CalendarDays aria-hidden="true" size={16} />
                                Billing period
                            </p>
                            <p className="mt-1 text-lg font-semibold">
                                {formatBillingDate(invoice.period_start)} –{" "}
                                {formatBillingDate(invoice.period_end)}
                            </p>
                        </div>
                    )}
                </section>

                <div className="grid gap-4 sm:grid-cols-3 print:grid-cols-3">
                    <Card
                        icon={Building2}
                        colour="var(--color-brand-blue)"
                        title="From"
                    >
                        <p className="font-semibold break-words">
                            {seller.name}
                        </p>
                        {seller.address && (
                            <p className="whitespace-pre-line text-gray-600">
                                {seller.address}
                            </p>
                        )}
                        {seller.email && (
                            <p className="break-words text-gray-600">
                                {seller.email}
                            </p>
                        )}
                        {seller.tax_id && (
                            <p className="break-words text-gray-600">
                                Tax ID: {seller.tax_id}
                            </p>
                        )}
                    </Card>

                    <Card
                        icon={UserRound}
                        colour="var(--color-brand-amber)"
                        title="Billed to"
                    >
                        <p className="font-semibold break-words">
                            {customer.organization}
                        </p>
                        <p className="break-words text-gray-600">
                            {customer.name}
                        </p>
                        <p className="break-words text-gray-600">
                            {customer.email}
                        </p>
                    </Card>

                    <Card
                        icon={CreditCard}
                        colour="var(--color-brand-green)"
                        title="Payment"
                    >
                        <dl className="space-y-1">
                            <div className="flex justify-between gap-3">
                                <dt className="text-gray-600">Invoice date</dt>
                                <dd className="text-right font-semibold">
                                    {formatBillingDate(invoice.issued_at)}
                                </dd>
                            </div>
                            <div className="flex justify-between gap-3">
                                <dt className="text-gray-600">Paid with</dt>
                                <dd className="text-right font-semibold">
                                    {providerNames[invoice.provider]}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-gray-600">Reference</dt>
                                <dd className="font-semibold break-all">
                                    {invoice.reference}
                                </dd>
                            </div>
                        </dl>
                    </Card>
                </div>

                <div className="overflow-hidden rounded-xl border border-slate-200">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-slate-100 text-xs tracking-wider text-slate-700 uppercase">
                            <tr>
                                <th className="px-4 py-3">Description</th>
                                <th className="px-4 py-3 text-right max-sm:hidden print:table-cell">
                                    Qty
                                </th>
                                <th className="px-4 py-3 text-right">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr className="align-top">
                                <td className="px-4 py-5">
                                    <p className="text-base font-semibold">
                                        {invoice.plan_name} plan
                                    </p>
                                    <p className="mt-0.5 text-gray-600">
                                        Monthly subscription
                                    </p>
                                </td>
                                <td className="px-4 py-5 text-right text-base max-sm:hidden print:table-cell">
                                    1
                                </td>
                                <td className="px-4 py-5 text-right text-base font-semibold whitespace-nowrap tabular-nums">
                                    {total}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-6">
                    {/* Said in the panel above already. */}
                    {paid && (
                        <p
                            aria-hidden="true"
                            className="ml-4 -rotate-12 rounded-lg border-4 border-double border-[var(--color-brand-green-dark)] px-5 py-1 text-2xl font-extrabold tracking-[0.2em] text-brand-green-dark uppercase opacity-70 max-sm:hidden print:block"
                        >
                            Paid
                        </p>
                    )}

                    <dl className="ml-auto w-full space-y-3 tabular-nums sm:w-72 print:w-72">
                        <div className="flex justify-between px-4 text-sm">
                            <dt className="text-gray-600">Total</dt>
                            <dd className="font-semibold">{total}</dd>
                        </div>
                        <div className="flex justify-between rounded-xl bg-brand-green-light px-4 py-3 text-lg font-bold text-brand-green-dark">
                            <dt>Amount paid</dt>
                            <dd>{amountPaid}</dd>
                        </div>
                    </dl>
                </div>

                <footer className="border-t border-slate-200 pt-6 text-center text-sm text-gray-600">
                    {paid && (
                        <p className="mb-1 text-base font-semibold text-slate-700">
                            Thank you for your payment!
                        </p>
                    )}
                    <p>
                        This invoice was created by computer and needs no
                        signature.
                    </p>
                </footer>
            </div>

            <LogoColours />
        </article>
    );
}
