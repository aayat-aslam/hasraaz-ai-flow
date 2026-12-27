import { useEffect, useState } from "react";
import { ChartNoAxesColumn } from "lucide-react";
import { Link } from "react-router-dom";

import { aiApi } from "../../../api/aiApi";
import Pagination from "../../../components/Pagination";
import { PLAIN_BUTTON } from "../../../utils/depth";
import { useAuthStore } from "../../auth/authStore";
import UsageSummary from "../components/UsageSummary";
import UsageTable from "../components/UsageTable";
import type { AiUsage, AiUsageSummary } from "../types/ai";

function UsageHistory({
                          organizationId,
                      }: {
    organizationId: string;
}) {
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);

    // Stays on screen while another page loads.
    const [summary, setSummary] = useState<AiUsageSummary | null>(null);

    // The page these rows belong to. Until it matches, the page is loading.
    const [result, setResult] = useState<{
        page: number;
        rows: AiUsage[];
        failed: boolean;
        range?: string;
    } | null>(null);

    const loading = result?.page !== page;
    const rows = result?.rows ?? [];
    const failed = !loading && result?.failed;

    useEffect(() => {
        let active = true;

        aiApi.usage(organizationId, page).then(
            response => {
                if (!active) return;
                const { data, from, to, total } = response;

                setResult({
                    page,
                    rows: data,
                    failed: false,
                    range: `Showing ${from?.toLocaleString()}–${to?.toLocaleString()} of ${total.toLocaleString()} calls`,
                });
                setLastPage(response.last_page);
                setSummary(response.summary);
            },
            () => {
                if (active) {
                    setResult({ page, rows: [], failed: true });
                }
            }
        );

        return () => {
            active = false;
        };
    }, [organizationId, page]);

    return (
        <main className="mx-auto max-w-7xl space-y-8 px-6 py-8">
            <header className="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold">AI Usage History</h1>

                    <p className="mt-1 text-gray-500">
                        See what your workflows&apos; AI calls use and cost.
                    </p>
                </div>

                <Link
                    to="/ai/providers"
                    className={`rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium ${PLAIN_BUTTON}`}
                >
                    Manage Providers
                </Link>
            </header>

            {failed && (
                <p
                    role="alert"
                    className="rounded-lg bg-brand-red-light p-4 text-sm text-brand-red-dark"
                >
                    Unable to load AI usage.
                </p>
            )}

            {summary && summary.calls > 0 && <UsageSummary summary={summary} />}

            <section>
                {loading && <p className="text-gray-500">Loading...</p>}

                {!loading && !failed && rows.length > 0 && (
                    <>
                        <h2 className="text-lg font-semibold">Calls</h2>

                        <p className="mt-1 mb-4 text-sm text-gray-500">
                            Costs are estimates in US dollars, based on the
                            model&apos;s price when the call was made. Your
                            provider&apos;s bill may differ.
                        </p>

                        <UsageTable rows={rows} />
                    </>
                )}

                {!loading && !failed && !rows.length && (
                    <div className="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center">
                        <ChartNoAxesColumn
                            aria-hidden="true"
                            className="mx-auto mb-4 size-10 text-gray-400"
                        />

                        <p className="text-lg font-semibold">
                            No AI usage yet.
                        </p>

                        <p className="mt-2 text-sm text-gray-500">
                            Calls appear here once a workflow with an AI node
                            runs.
                        </p>
                    </div>
                )}

                <div className="flex flex-wrap items-center justify-between gap-x-6">
                    {!loading && rows.length > 0 && (
                        <p className="mt-6 text-sm text-gray-500">
                            {result?.range}
                        </p>
                    )}

                    <Pagination
                        raised
                        page={page}
                        lastPage={lastPage}
                        onChange={setPage}
                    />
                </div>
            </section>
        </main>
    );
}

export default function AiUsagePage() {
    const user = useAuthStore(state => state.user);

    const organizationId =
        user?.current_organization_id ??
        user?.organizations[0]?.id;

    if (!organizationId) {
        return <p>Select an organization.</p>;
    }

    return (
        <UsageHistory
            key={organizationId}
            organizationId={organizationId}
        />
    );
}
