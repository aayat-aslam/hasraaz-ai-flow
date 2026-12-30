import { Plus } from "lucide-react";

import GlassCard from "../../../components/GlassCard";
import { TILE_SHADOW } from "../../../utils/depth";
import {
    providerColours,
    providerNames,
    providers,
    type AiCredential,
    type AiModel,
    type AiProvider,
} from "../types/ai";
import ProviderLogo from "./ProviderLogo";

const count = (total: number, noun: string) =>
    `${total} ${noun}${total === 1 ? "" : "s"}`;

// A provider can only be used with both an active key and a model.
function status(connections: number, models: number) {
    if (!models) {
        return {
            label: "No models",
            className: "bg-slate-100 text-slate-700",
        };
    }

    if (!connections) {
        return {
            label: "Needs a key",
            className: "bg-brand-amber/20 text-slate-900",
        };
    }

    return {
        label: "Ready",
        className: "bg-brand-green-light text-brand-green-dark",
    };
}

interface Props {
    credentials: AiCredential[];
    models: AiModel[];
    // Left out for people who may not add keys.
    onAddKey?: (provider: AiProvider) => void;
}

export default function ProviderOverview({
    credentials,
    models,
    onAddKey,
}: Props) {
    return (
        <section aria-label="Provider status" className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            {providers.map((provider) => {
                const connections = credentials.filter(
                    (item) => item.provider === provider && item.enabled
                ).length;
                const available = models.filter(
                    (item) => item.provider === provider
                ).length;
                const { label, className } = status(
                    connections,
                    available
                );

                return (
                    <GlassCard
                        as="article"
                        key={provider}
                        aria-label={providerNames[provider]}
                        colour={providerColours[provider]}
                        className="p-3"
                    >
                        <div className="flex items-center gap-3 lg:flex-wrap lg:justify-between lg:gap-y-2">
                            <span
                                className="flex size-11 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white"
                                style={{ boxShadow: TILE_SHADOW }}
                            >
                                <ProviderLogo
                                    provider={provider}
                                    className="size-6"
                                />
                            </span>

                            {/* In a narrow card this goes below the logo. */}
                            <div className="min-w-0 flex-1 lg:order-last lg:flex-none lg:basis-full">
                                <h2 className="font-semibold">
                                    {providerNames[provider]}
                                </h2>

                                <p className="text-xs text-gray-700">
                                    {count(connections, "active key")} ·{" "}
                                    {count(available, "model")}
                                </p>
                            </div>

                            <div className="flex shrink-0 flex-col items-center gap-1.5">
                                <span
                                    className={`rounded-full px-3 py-1 text-xs font-medium ${className}`}
                                >
                                    {label}
                                </span>

                                {onAddKey && (
                                    <button
                                        type="button"
                                        aria-label={`Add ${providerNames[provider]} key`}
                                        onClick={() => onAddKey(provider)}
                                        className="inline-flex items-center gap-1 text-sm font-medium text-brand-blue hover:text-brand-blue-dark"
                                    >
                                        <Plus size={16} />
                                        Add key
                                    </button>
                                )}
                            </div>
                        </div>
                    </GlassCard>
                );
            })}
        </section>
    );
}
