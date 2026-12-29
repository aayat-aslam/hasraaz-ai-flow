import type { ReactNode } from "react";

import logo from "../../../assets/hasraaz_logo.png";
import type { BillingInvoiceDetails } from "../types/billing";
import { formatBillingDate, formatMoney, providerNames } from "../utils";
import Badge from "./Badge";

function Block({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="min-w-0 text-sm">
            <h2 className="mb-2 text-xs font-semibold tracking-wider text-brand-blue uppercase">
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
    const total = formatMoney(invoice.total_minor, invoice.currency);

    const details = [
        ["Invoice date", formatBillingDate(invoice.issued_at)],
        ["Paid with", providerNames[invoice.provider]],
    ];

    return (
        <article className="invoice-paper overflow-hidden rounded-xl shadow-xl print:rounded-none print:shadow-none">
            {/* The logo's four colours. */}
            <div aria-hidden="true" className="grid h-1.5 grid-cols-4">
                <span className="bg-[var(--color-brand-blue)]" />
                <span className="bg-brand-amber" />
                <span className="bg-brand-red" />
                <span className="bg-brand-green" />
            </div>

            {invoice.test && (
                <p className="bg-amber-100 px-6 py-2 text-center text-sm text-amber-900">
                    Test payment. No real money was charged.
                </p>
            )}

            <div className="space-y-10 p-6 sm:p-10 print:p-6">
                <header className="flex flex-wrap items-start justify-between gap-6">
                    <img
                        src={logo}
                        alt="Hasraaz AI Flow"
                        className="h-14 w-auto"
                    />

                    <div className="min-w-0 sm:text-right">
                        <h1 className="text-3xl font-bold tracking-tight">
                            Invoice
                        </h1>
                        <p className="mt-1 mb-3 text-sm break-all text-gray-600">
                            {invoice.number}
                        </p>
                        <span className="capitalize">
                            <Badge
                                tone={paid ? "green" : "amber"}
                                label={invoice.status.replaceAll("_", " ")}
                            />
                        </span>
                    </div>
                </header>

                <div className="grid gap-8 sm:grid-cols-3 print:grid-cols-3">
                    <Block title="From">
                        <p className="font-semibold">{seller.name}</p>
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
                            <p className="text-gray-600">
                                Tax ID: {seller.tax_id}
                            </p>
                        )}
                    </Block>

                    <Block title="Billed to">
                        <p className="font-semibold break-words">
                            {customer.organization}
                        </p>
                        <p className="break-words text-gray-600">
                            {customer.name}
                        </p>
                        <p className="break-words text-gray-600">
                            {customer.email}
                        </p>
                    </Block>

                    <Block title="Details">
                        <dl className="space-y-1">
                            {details.map(([label, value]) => (
                                <div
                                    key={label}
                                    className="flex justify-between gap-3"
                                >
                                    <dt className="text-gray-600">{label}</dt>
                                    <dd className="text-right font-medium">
                                        {value}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </Block>
                </div>

                <table className="w-full text-left text-sm">
                    <thead className="bg-slate-100 text-xs tracking-wider text-slate-700 uppercase">
                        <tr>
                            <th className="rounded-l-lg p-3">Description</th>
                            <th className="p-3 text-right max-sm:hidden print:table-cell">
                                Qty
                            </th>
                            <th className="rounded-r-lg p-3 text-right">
                                Amount
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr className="border-b border-slate-200 align-top">
                            <td className="px-3 py-5">
                                <p className="font-semibold">
                                    {invoice.plan_name} plan, monthly
                                    subscription
                                </p>
                                {invoice.period_start && invoice.period_end && (
                                    <p className="mt-1 text-gray-600">
                                        {formatBillingDate(
                                            invoice.period_start
                                        )}{" "}
                                        – {formatBillingDate(invoice.period_end)}
                                    </p>
                                )}
                            </td>
                            <td className="px-3 py-5 text-right max-sm:hidden print:table-cell">
                                1
                            </td>
                            <td className="px-3 py-5 text-right font-medium whitespace-nowrap tabular-nums">
                                {total}
                            </td>
                        </tr>
                    </tbody>
                </table>

                <dl className="ml-auto max-w-xs space-y-3 px-3 text-sm tabular-nums">
                    <div className="flex justify-between text-base font-semibold">
                        <dt>Total</dt>
                        <dd>{total}</dd>
                    </div>
                    <div className="-mx-3 flex justify-between rounded-lg bg-brand-green-light p-3 text-base font-bold text-brand-green-dark">
                        <dt>Amount paid</dt>
                        <dd>
                            {formatMoney(
                                invoice.amount_paid_minor,
                                invoice.currency
                            )}
                        </dd>
                    </div>
                </dl>

                <footer className="border-t border-slate-200 pt-6 text-center text-sm text-gray-600">
                    {paid && "Thank you for your payment. "}
                    This invoice was created by computer and needs no signature.
                </footer>
            </div>
        </article>
    );
}
