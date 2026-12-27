import { RefreshCw, Unplug } from "lucide-react";

import BlockSide from "../../../components/BlockSide";
import { TILE_SHADOW } from "../../../utils/depth";
import {
    providerColours,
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
    const { name, provider, enabled, created_at, updated_at } = credential;

    return (
        <article
            className={`group relative rounded-xl border bg-linear-to-b from-white to-slate-100 p-5 ${
                rotating
                    ? "border-brand-blue ring-2 ring-brand-blue"
                    : "border-slate-200"
            }`}
        >
            {/* Grey once disconnected, like its logo. */}
            <BlockSide
                colour={enabled ? providerColours[provider] : "#94a3b8"}
            />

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

                    <p className="text-sm text-gray-500">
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

            <dl className="mt-4 flex flex-wrap gap-x-8 gap-y-2 text-sm">
                <div>
                    <dt className="text-gray-500">Added</dt>
                    <dd>{date(created_at)}</dd>
                </div>

                {/* Only a new key or disconnecting changes a connection. */}
                <div>
                    <dt className="text-gray-500">
                        {enabled ? "Key last changed" : "Disconnected on"}
                    </dt>
                    <dd>{date(updated_at)}</dd>
                </div>
            </dl>

            {!enabled && (
                <p className="mt-3 text-sm text-gray-500">
                    The key was removed. Workflows using this connection
                    can&apos;t run their AI nodes until a new key is added.
                </p>
            )}

            {canManage && (
                <div className="mt-4 flex flex-wrap gap-5 border-t border-slate-200 pt-4 text-sm font-medium">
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
                            className="inline-flex items-center gap-2 text-brand-red-dark disabled:opacity-50"
                        >
                            <Unplug size={16} />
                            Disconnect
                        </button>
                    )}
                </div>
            )}
        </article>
    );
}
