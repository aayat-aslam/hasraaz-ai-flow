import GlassCard from "../../../components/GlassCard";
import { isSpeech, providerNames, type AiModel, type AiProvider } from "../types/ai";
import { usd } from "../utils/format";
import ProviderLogo from "./ProviderLogo";

const price = (micros: number | null) =>
    micros === null ? "Not set" : usd(micros);

interface Props {
    models: AiModel[];
    // Providers with an active key.
    connected: Set<AiProvider>;
}

export default function ModelTable({ models, connected }: Props) {
    return (
        <GlassCard colour="#94a3b8" className="p-px">
            <div className="overflow-x-auto rounded-[calc(var(--radius-xl)-1px)]">
                <table className="w-full text-left text-sm">
                    <thead className="border-b border-slate-900/10 bg-white/50 whitespace-nowrap">
                        <tr>
                            <th className="p-4">Model</th>
                            <th className="p-4">Provider</th>
                            <th className="p-4">Response formats</th>
                            <th className="p-4 text-right">Max output tokens</th>
                            <th className="p-4 text-right">Input / 1M tokens</th>
                            <th className="p-4 text-right">Output / 1M tokens</th>
                        </tr>
                    </thead>

                    <tbody>
                        {models.map((model) => (
                            <tr
                                key={model.id}
                                className="border-b border-slate-900/10 last:border-0"
                            >
                                <td className="p-4">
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

                                <td className="p-4 whitespace-nowrap">
                                    <p>{providerNames[model.provider]}</p>
                                    {!connected.has(model.provider) && (
                                        <p className="text-gray-700">
                                            Needs a key
                                        </p>
                                    )}
                                </td>

                                <td className="p-4 whitespace-nowrap">
                                    {isSpeech(model.provider)
                                        ? "Audio"
                                        : model.supports_structured_output
                                          ? "Text, JSON"
                                          : "Text"}
                                </td>

                                <td className="p-4 text-right tabular-nums">
                                    {isSpeech(model.provider)
                                        ? "–"
                                        : model.max_output_tokens.toLocaleString()}
                                </td>

                                <td className="p-4 text-right tabular-nums">
                                    {price(model.input_price_micros_per_million)}
                                    {isSpeech(model.provider) && (
                                        <p className="text-xs whitespace-nowrap text-gray-700">
                                            per 1M characters
                                        </p>
                                    )}
                                </td>

                                <td className="p-4 text-right tabular-nums">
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
    );
}
