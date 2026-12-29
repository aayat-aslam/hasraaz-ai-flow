import { useEffect, useState } from "react";

import { isAxiosError } from "axios";
import { ArrowLeft, ExternalLink, Printer } from "lucide-react";
import { Link, useParams } from "react-router-dom";

import { billingApi } from "../../../api/billingApi";
import Loader from "../../../components/Loader";
import { PLAIN_BUTTON, PRIMARY_BUTTON } from "../../../utils/depth";
import { useAuthStore } from "../../auth/authStore";
import InvoiceDocument from "../components/InvoiceDocument";
import type { BillingInvoiceDetails } from "../types/billing";
import { isSafeProviderUrl, providerNames } from "../utils";

function Invoice({ id, organizationId }: { id: string; organizationId: string }) {
    const [invoice, setInvoice] = useState<BillingInvoiceDetails | null>(null);
    const [problem, setProblem] = useState("");

    useEffect(() => {
        let active = true;

        billingApi
            .invoice(organizationId, id)
            .then((result) => active && setInvoice(result))
            .catch((error) => {
                if (!active) return;

                setProblem(
                    isAxiosError(error) && error.response?.status === 404
                        ? "This invoice doesn't belong to the current organization. Choose another one in the organization menu."
                        : "Unable to load the invoice. Please reload the page."
                );
            });

        return () => {
            active = false;
        };
    }, [id, organizationId]);

    // The browser suggests it as the name of the PDF.
    const number = invoice?.number;

    useEffect(() => {
        if (!number) return;

        const before = document.title;

        document.title = `Invoice ${number}`;

        return () => {
            document.title = before;
        };
    }, [number]);

    return (
        <main className="mx-auto max-w-4xl space-y-6 px-4 py-8 sm:px-6 print:max-w-none print:p-0">
            <div className="flex flex-wrap items-center justify-between gap-4 print:hidden">
                <Link
                    to="/billing"
                    className={`inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium ${PLAIN_BUTTON}`}
                >
                    <ArrowLeft aria-hidden="true" size={16} />
                    Back to Billing
                </Link>

                {invoice && (
                    <div className="flex flex-wrap items-center gap-5">
                        {invoice.hosted_url &&
                            isSafeProviderUrl(invoice.hosted_url) && (
                                <a
                                    href={invoice.hosted_url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex items-center gap-1.5 text-sm font-medium text-brand-blue hover:text-brand-blue-dark"
                                >
                                    {providerNames[invoice.provider]} original
                                    <ExternalLink
                                        aria-label="(opens in a new tab)"
                                        size={14}
                                    />
                                </a>
                            )}

                        <button
                            type="button"
                            onClick={() => window.print()}
                            className={`inline-flex items-center gap-2 rounded-lg bg-brand-blue px-4 py-2 text-sm font-medium text-white hover:bg-brand-blue-dark ${PRIMARY_BUTTON}`}
                        >
                            <Printer aria-hidden="true" size={16} />
                            Print or save as PDF
                        </button>
                    </div>
                )}
            </div>

            {problem && (
                <p
                    role="alert"
                    className="rounded-lg bg-brand-red-light p-4 text-sm text-brand-red-dark"
                >
                    {problem}
                </p>
            )}

            {!invoice && !problem && <Loader label="Loading invoice..." />}

            {invoice && <InvoiceDocument invoice={invoice} />}
        </main>
    );
}

export default function InvoicePage() {
    const { id } = useParams<{ id: string }>();
    const user = useAuthStore((state) => state.user);

    const organizationId =
        user?.current_organization_id ?? user?.organizations[0]?.id;

    const permissions =
        user?.organizations.find((item) => item.id === organizationId)
            ?.permissions ?? [];

    if (!id || !organizationId || !permissions.includes("billing.view")) {
        return <div className="p-6">Billing access denied.</div>;
    }

    return (
        <Invoice
            key={`${organizationId}:${id}`}
            id={id}
            organizationId={organizationId}
        />
    );
}
