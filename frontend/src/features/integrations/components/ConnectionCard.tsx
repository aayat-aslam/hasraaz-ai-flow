import { RefreshCw, Unplug } from "lucide-react";

import GlassCard from "../../../components/GlassCard";
import type { IntegrationConnection } from "../types/integration";
import { services, statuses } from "../utils/services";
import ServiceLogo from "./ServiceLogo";

const date = (value: string) =>
    new Date(value).toLocaleDateString(undefined, { dateStyle: "medium" });

interface Props {
    connection: IntegrationConnection;
    serviceName: string;
    canManage: boolean;
    busy: boolean;
    // Left out when the service can't be connected now.
    onReconnect?: () => void;
    onDisconnect: () => void;
}

export default function ConnectionCard({
    connection: { name, provider, status, created_at },
    serviceName,
    canManage,
    busy,
    onReconnect,
    onDisconnect,
}: Props) {
    const { label, className } = statuses[status];
    const working = status === "active";

    return (
        <GlassCard
            as="article"
            aria-label={name}
            colour={working ? services[provider].colour : "#94a3b8"}
            className="flex flex-col p-5"
        >
            <div className="flex items-start gap-3">
                <ServiceLogo provider={provider} faded={!working} />

                <div className="min-w-0 flex-1">
                    <h3 className="font-semibold break-words">{name}</h3>

                    <p className="text-sm text-gray-700">
                        {serviceName} · Added {date(created_at)}
                    </p>
                </div>

                <span
                    className={`shrink-0 rounded-full px-3 py-1 text-xs font-medium ${className}`}
                >
                    {label}
                </span>
            </div>

            {status === "reconnect_required" && (
                <p className="mt-3 text-sm text-gray-700">
                    {serviceName} no longer accepts this sign-in, so workflows
                    using it can&apos;t run.{" "}
                    {/* Only Slack tells us that it is the same account. */}
                    {provider === "slack"
                        ? "Sign in to the same workspace again to fix them."
                        : "Connect again, then choose the new connection in those workflows."}
                </p>
            )}

            {canManage && status !== "disconnected" && (
                <div className="mt-4 flex flex-wrap gap-5 border-t border-slate-900/10 pt-4 text-sm font-medium">
                    {status === "reconnect_required" && onReconnect && (
                        <button
                            type="button"
                            aria-label={`Reconnect ${name}`}
                            disabled={busy}
                            onClick={onReconnect}
                            className="inline-flex items-center gap-2 text-brand-blue hover:text-brand-blue-dark disabled:opacity-50"
                        >
                            <RefreshCw aria-hidden="true" size={16} />
                            Reconnect
                        </button>
                    )}

                    <button
                        type="button"
                        aria-label={`Disconnect ${name}`}
                        disabled={busy}
                        onClick={onDisconnect}
                        className="inline-flex items-center gap-2 text-[#8f241f] disabled:opacity-50 dark:text-brand-red-dark"
                    >
                        <Unplug aria-hidden="true" size={16} />
                        Disconnect
                    </button>
                </div>
            )}
        </GlassCard>
    );
}
