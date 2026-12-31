import { RefreshCw, Unplug } from "lucide-react";

import GlassCard from "../../../components/GlassCard";
import { TILE_SHADOW } from "../../../utils/depth";
import {
    providerColours,
    providerLocations,
    providerNames,
    type AiCredential,
} from "../types/ai";
import ProviderLogo from "./ProviderLogo";

const date = (value: string) =>
    new Date(value).toLocaleDateString(undefined, { dateStyle: "medium" });

interface Props {
    credential: AiCredential;
    canManage: boolean;
    busy: boolean;
    rotating: boolean;
    onRotate: () => void;
    onDisconnect: () => void;
}

export default function ConnectionCard({
    credential,
    canManage,
    busy,
    rotating,
    onRotate,
    onDisconnect,
}: Props) {
    const { name, provider, location, enabled, created_at, updated_at } = credential;

    return (
        <GlassCard
            as="article"
            // Grey once disconnected, like its logo.
            colour={enabled ? providerColours[provider] : "#94a3b8"}
            className={`p-5 ${
                rotating ? "rounded-xl outline-2 outline-brand-blue" : ""
            }`}
        >
            <div className="flex items-start gap-3">
                <span
                    className="shrink-0 rounded-lg border border-slate-200 bg-white p-2"
                    style={{ boxShadow: TILE_SHADOW }}
                >
                    <ProviderLogo
                        provider={provider}
                        className={`size-5 ${
                            enabled ? "" : "opacity-50 grayscale"
                        }`}
                    />
                </span>

                <div className="min-w-0 flex-1">
                    <h3 className="font-semibold break-words">{name}</h3>

                    <p className="text-sm text-gray-700">
                        {providerNames[provider]}
                    </p>
                </div>

                <span
                    className={`shrink-0 rounded-full px-3 py-1 text-xs font-medium ${
                        enabled
                            ? "bg-brand-green-light text-brand-green-dark"
                            : "bg-slate-100 text-slate-700"
                    }`}
                >
                    {enabled ? "Active" : "Disconnected"}
                </span>
            </div>

            <div className="mt-4 flex flex-wrap items-end justify-between gap-x-8 gap-y-4">
                <dl className="flex min-w-0 flex-wrap gap-x-8 gap-y-2 text-sm">
                    {location && (
                        <div className="min-w-0">
                            <dt className="text-gray-700">
                                {providerLocations[provider]?.label}
                            </dt>
                            <dd className="break-words">{location}</dd>
                        </div>
                    )}

                    <div>
                        <dt className="text-gray-700">Added</dt>
                        <dd>{date(created_at)}</dd>
                    </div>

                    {/* Only a new key or disconnecting changes a connection. */}
                    <div>
                        <dt className="text-gray-700">
                            {enabled ? "Key last changed" : "Disconnected on"}
                        </dt>
                        <dd>{date(updated_at)}</dd>
                    </div>
                </dl>

                {canManage && (
                    <div className="flex flex-wrap gap-5 text-sm font-medium">
                        <button
                            type="button"
                            disabled={busy}
                            onClick={onRotate}
                            className="inline-flex items-center gap-2 text-brand-blue hover:text-brand-blue-dark disabled:opacity-50"
                        >
                            <RefreshCw size={16} />
                            {enabled ? "Rotate Key" : "Add New Key"}
                        </button>

                        {enabled && (
                            <button
                                type="button"
                                disabled={busy}
                                onClick={onDisconnect}
                                className="inline-flex items-center gap-2 text-[#8f241f] dark:text-brand-red-dark disabled:opacity-50"
                            >
                                <Unplug size={16} />
                                Disconnect
                            </button>
                        )}
                    </div>
                )}
            </div>

            {!enabled && (
                <p className="mt-3 text-sm text-gray-700">
                    The key was removed. Workflows using this connection
                    can&apos;t run their AI nodes until a new key is added.
                </p>
            )}
        </GlassCard>
    );
}
