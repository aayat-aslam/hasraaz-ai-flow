import type { CSSProperties } from "react";

import GlassCard from "../../../components/GlassCard";
import type { BillingInvoice } from "../types/billing";
import {
    formatBillingDate,
    formatMoney,
    isSafeProviderUrl,
    providerNames,
} from "../utils";
import Badge from "./Badge";

export default function InvoiceTable({
    invoices,
}: {
    invoices: BillingInvoice[];
}) {
    return (
        <GlassCard colour="#94a3b8" reacts={false} className="p-px">
            <div
                role="region"
                aria-label="Invoices"
                tabIndex={0}
                className="relative overflow-auto rounded-[11px]"
            >
                <table className="w-full text-left text-sm">
                    <thead className="bg-slate-100/90 whitespace-nowrap">
                        <tr>
                            <th className="p-4">Invoice</th>
                            <th className="p-4">Paid with</th>
                            <th className="p-4">Status</th>
                            <th className="p-4">Period end</th>
                            <th className="p-4 text-right">Amount paid</th>
                            <th className="p-4">
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>

                    <tbody>
                        {invoices.map((invoice) => {
                            const paid = invoice.status === "paid";

                            return (
                                <tr
                                    key={invoice.id}
                                    className="glass-row border-t border-slate-900/10"
                                    style={
                                        {
                                            "--row": `var(--color-brand-${paid ? "green" : "amber"})`,
                                        } as CSSProperties
                                    }
                                >
                                    <td className="p-4 font-medium whitespace-nowrap">
                                        {invoice.number ?? "Invoice"}
                                    </td>
                                    <td className="p-4">
                                        {providerNames[invoice.provider]}
                                    </td>
                                    <td className="p-4 capitalize">
                                        <Badge
                                            tone={paid ? "green" : "amber"}
                                            label={invoice.status.replaceAll(
                                                "_",
                                                " "
                                            )}
                                        />
                                    </td>
                                    <td className="p-4 whitespace-nowrap">
                                        {formatBillingDate(invoice.period_end)}
                                    </td>
                                    <td className="p-4 text-right whitespace-nowrap tabular-nums">
                                        {formatMoney(
                                            invoice.amount_paid_minor,
                                            invoice.currency
                                        )}
                                    </td>
                                    <td className="p-4 text-right whitespace-nowrap">
                                        {invoice.hosted_url &&
                                            isSafeProviderUrl(
                                                invoice.hosted_url
                                            ) && (
                                                <a
                                                    href={invoice.hosted_url}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    aria-label={`View invoice ${invoice.number ?? ""} (opens in a new tab)`}
                                                    className="font-medium text-brand-blue hover:text-brand-blue-dark"
                                                >
                                                    View invoice
                                                </a>
                                            )}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </GlassCard>
    );
}
