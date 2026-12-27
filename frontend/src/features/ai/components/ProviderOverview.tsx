import { Plus } from "lucide-react";

import BlockSide from "../../../components/BlockSide";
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
            text: "No models are available for this provider yet.",
        };
    }

    if (!connections) {
        return {
            label: "Needs a key",
            className: "bg-brand-amber/20 text-slate-900",
            text: "Connect an API key to use these models.",
        };
    }

    return {
        label: "Ready",
        className: "bg-brand-green-light text-brand-green-dark",
        text: "Can be used in AI nodes.",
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
        <section aria-label="Provider status" className="isolate grid gap-6 md:grid-cols-3">
            {providers.map((provider) => {
                const connections = credentials.filter(
                    (item) => item.provider === provider && item.enabled
                ).length;
                const available = models.filter(
                    (item) => item.provider === provider
                ).length;
                const { label, className, text } = status(
                    connections,
                    available
                );

                return (
                    <article
                        key={provider}
                        aria-label={providerNames[provider]}
                        className="group relative flex flex-col rounded-xl border border-slate-200 bg-linear-to-b from-white to-slate-100 p-5"
                    >
                        <BlockSide colour={providerColours[provider]} />

                        <div className="flex items-center gap-3">
                            <span
                                className="flex size-11 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white"
                                style={{ boxShadow: TILE_SHADOW }}
                            >
                                <ProviderLogo
                                    provider={provider}
                                    className="size-6"
                                />
                            </span>

                            <h2 className="min-w-0 flex-1 font-semibold">
                                {providerNames[provider]}
                            </h2>

                            <span
                                className={`shrink-0 rounded-full px-3 py-1 text-xs font-medium ${className}`}
                            >
                                {label}
                            </span>
                        </div>

                        <p className="mt-4 text-sm font-medium">
                            {count(connections, "active key")} ·{" "}
                            {count(available, "model")}
                        </p>

                        <p className="mt-1 text-sm text-gray-500">{text}</p>

                        {onAddKey && (
                            <button
                                type="button"
                                aria-label={`Add ${providerNames[provider]} key`}
                                onClick={() => onAddKey(provider)}
                                className="mt-4 inline-flex items-center gap-1 self-start text-sm font-medium text-brand-blue hover:text-brand-blue-dark"
                            >
                                <Plus size={16} />
                                Add key
                            </button>
                        )}
                    </article>
                );
            })}
        </section>
    );
}
