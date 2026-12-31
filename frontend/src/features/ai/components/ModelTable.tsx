import { useState } from "react";

import { Search } from "lucide-react";

import GlassCard from "../../../components/GlassCard";
import Pagination from "../../../components/Pagination";
import { isSpeech, providerNames, type AiModel, type AiProvider } from "../types/ai";
import { usd } from "../utils/format";
import ProviderLogo from "./ProviderLogo";

const PER_PAGE = 10;

const price = (micros: number | null) =>
    micros === null ? "Not set" : usd(micros);

interface Props {
    models: AiModel[];
    // Providers with an active key.
    connected: Set<AiProvider>;
}

export default function ModelTable({ models, connected }: Props) {
    const [search, setSearch] = useState("");
    const [page, setPage] = useState(1);

    const term = search.trim().toLowerCase();
    const found = models.filter(({ provider }) =>
        // The short name too, so "aws" finds Amazon Web Services.
        `${providerNames[provider]} ${provider}`.toLowerCase().includes(term)
    );
    const lastPage = Math.max(1, Math.ceil(found.length / PER_PAGE));
    const start = (page - 1) * PER_PAGE;
    const shown = found.slice(start, start + PER_PAGE);

    return (
        <>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <label className="relative w-full sm:w-72">
                    <Search
                        aria-hidden="true"
                        size={16}
                        className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-gray-500"
                    />

                    <input
                        type="search"
                        aria-label="Search by provider"
                        placeholder="Search by provider..."
                        value={search}
                        onChange={(event) => {
                            setSearch(event.target.value);
                            setPage(1);
                        }}
                        className="w-full rounded-lg border border-slate-200 bg-white py-2.5 pr-3 pl-9 text-sm"
                    />
                </label>

                <p role="status" className="text-sm text-gray-600">
                    {found.length
                        ? `${start + 1}–${start + shown.length} of ${found.length} models`
                        : "No provider matches your search."}
                </p>
            </div>

            {found.length > 0 && (
                <GlassCard colour="#94a3b8" className="p-px">
                    <div className="overflow-x-auto rounded-[calc(var(--radius-xl)-1px)]">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-slate-900/10 bg-white/50 whitespace-nowrap">
                                <tr>
                                    <th className="px-3 py-2">Model</th>
                                    <th className="px-3 py-2">Provider</th>
                                    <th className="px-3 py-2">Good for</th>
                                    <th className="px-3 py-2">Response formats</th>
                                    <th className="px-3 py-2 text-right">Max output tokens</th>
                                    <th className="px-3 py-2 text-right">Input / 1M tokens</th>
                                    <th className="px-3 py-2 text-right">Output / 1M tokens</th>
                                </tr>
                            </thead>

                            <tbody>
                                {shown.map((model) => (
                                    <tr
                                        key={model.id}
                                        className="border-b border-slate-900/10 last:border-0"
                                    >
                                        <td className="min-w-52 px-3 py-2">
                                            <div className="flex items-center gap-3">
                                                <ProviderLogo provider={model.provider} />

                                                <div>
                                                    <p className="font-medium">
                                                        {model.name}
                                                    </p>
                                                    <p className="text-gray-700">
                                                        {model.model}
                                                    </p>
                                                </div>
                                            </div>
                                        </td>

                                        <td className="px-3 py-2 whitespace-nowrap">
                                            <p>{providerNames[model.provider]}</p>
                                            {!connected.has(model.provider) && (
                                                <p className="text-gray-700">
                                                    Needs a key
                                                </p>
                                            )}
                                        </td>

                                        <td className="min-w-56 px-3 py-2">
                                            {model.description ?? "–"}
                                        </td>

                                        <td className="px-3 py-2 whitespace-nowrap">
                                            {isSpeech(model.provider)
                                                ? "Audio"
                                                : model.supports_structured_output
                                                  ? "Text, JSON"
                                                  : "Text"}
                                        </td>

                                        <td className="px-3 py-2 text-right tabular-nums">
                                            {isSpeech(model.provider)
                                                ? "–"
                                                : model.max_output_tokens.toLocaleString()}
                                        </td>

                                        <td className="px-3 py-2 text-right tabular-nums">
                                            {price(model.input_price_micros_per_million)}
                                            {isSpeech(model.provider) && (
                                                <p className="text-xs whitespace-nowrap text-gray-700">
                                                    per 1M characters
                                                </p>
                                            )}
                                        </td>

                                        <td className="px-3 py-2 text-right tabular-nums">
                                            {isSpeech(model.provider)
                                                ? "–"
                                                : price(model.output_price_micros_per_million)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </GlassCard>
            )}

            <Pagination page={page} lastPage={lastPage} onChange={setPage} />
        </>
    );
}
