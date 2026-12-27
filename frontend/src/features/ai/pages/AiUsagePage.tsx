import { useEffect, useState } from "react";
import { aiApi } from "../../../api/aiApi";
import { useAuthStore } from "../../auth/authStore";
import type { AiUsage } from "../types/ai";

function UsageHistory({
                          organizationId,
                      }: {
    organizationId: string;
}) {
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);

    // The page these rows belong to. Until it matches, the page is loading.
    const [result, setResult] = useState<{
        page: number;
        rows: AiUsage[];
        failed: boolean;
    } | null>(null);

    const loading = result?.page !== page;
    const rows = result?.rows ?? [];
    const failed = !loading && result?.failed;

    useEffect(() => {
        let active = true;

        aiApi.usage(organizationId, page).then(
            response => {
                if (!active) return;
                setResult({ page, rows: response.data, failed: false });
                setLastPage(response.last_page);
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
        <main className="mx-auto max-w-7xl p-8">
            <h1 className="text-2xl font-bold">
                AI Usage History
            </h1>
            <p className="mt-2 text-sm text-gray-500">
                Costs are estimates based on the configured model rates.
            </p>
            {failed && (
                <p role="alert" className="mt-4 text-brand-red-dark">
                    Unable to load AI usage.
                </p>
            )}
            {loading && <p className="mt-6">Loading...</p>}
            {!loading && !failed && (
                <div className="mt-6 overflow-x-auto rounded-xl border border-slate-200 bg-white">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-slate-200 bg-slate-50">
                        <tr>
                            <th className="p-4">Provider / Model</th>
                            <th className="p-4">Status</th>
                            <th className="p-4">Input</th>
                            <th className="p-4">Output</th>
                            <th className="p-4">Estimated USD</th>
                        </tr>
                        </thead>
                        <tbody>
                        {rows.map(row => (
                            <tr key={row.id} className="border-b border-slate-200">
                                <td className="p-4">
                                    <p className="font-medium">
                                        {row.provider}
                                    </p>
                                    <p className="text-gray-500">
                                        {row.model}
                                    </p>
                                </td>
                                <td className="p-4">
                                    {row.status}
                                </td>
                                <td className="p-4">
                                    {row.input_tokens?.toLocaleString()
                                        ?? "Unknown"}
                                </td>
                                <td className="p-4">
                                    {row.output_tokens?.toLocaleString()
                                        ?? "Unknown"}
                                </td>
                                <td className="p-4 font-mono">
                                    {row.estimated_cost_micros === null
                                        ? "Unknown"
                                        : `$${(
                                            row.estimated_cost_micros / 1000000
                                        ).toFixed(6)}`}
                                </td>
                            </tr>
                        ))}
                        </tbody>
                    </table>
                    {!rows.length && (
                        <p className="p-8 text-center text-gray-500">
                            No AI usage yet.
                        </p>
                    )}
                </div>
            )}
            <div className="mt-5 flex justify-between">
                <button
                    disabled={loading || page <= 1}
                    onClick={() => setPage(value => value - 1)}
                    className="rounded border border-slate-200 px-4 py-2"
                >
                    Previous
                </button>
                <span>Page {page} of {lastPage}</span>
                <button
                    disabled={loading || page >= lastPage}
                    onClick={() => setPage(value => value + 1)}
                    className="rounded border border-slate-200 px-4 py-2"
                >
                    Next
                </button>
            </div>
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
