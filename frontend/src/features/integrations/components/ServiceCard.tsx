import { Plus } from "lucide-react";

import GlassCard from "../../../components/GlassCard";
import type { IntegrationProviderDefinition } from "../types/integration";
import { services, statuses } from "../utils/services";
import ServiceLogo from "./ServiceLogo";

interface Props {
    service: IntegrationProviderDefinition;
    connected: number;
    needsReconnecting: boolean;
    selected: boolean;
    busy: boolean;
    // Left out for people who may not add connections.
    onConnect?: () => void;
}

function status(
    available: boolean,
    connected: number,
    needsReconnecting: boolean
) {
    // Existing connections are worth showing, even if no new one can be made.
    if (connected) {
        return {
            label: `${connected} connected`,
            className: "bg-brand-green-light text-brand-green-dark",
        };
    }

    if (needsReconnecting) return statuses.reconnect_required;

    return available
        ? {
            label: "Not connected",
            className: "bg-slate-100 text-slate-700",
        }
        : {
            label: "Needs setup",
            className: "bg-brand-amber/20 text-slate-900",
        };
}

export default function ServiceCard({
    service: { id, name, available },
    connected,
    needsReconnecting,
    selected,
    busy,
    onConnect,
}: Props) {
    const { description, colour } = services[id];
    const { label, className } = status(
        available,
        connected,
        needsReconnecting
    );
    const action = connected ? "Add another" : "Connect";

    return (
        <GlassCard
            as="article"
            aria-label={name}
            colour={colour}
            className={`flex flex-col p-5 ${
                selected ? "rounded-xl outline-2 outline-brand-blue" : ""
            }`}
        >
            <div className="flex items-center gap-3">
                <ServiceLogo provider={id} />

                <h3 className="min-w-0 flex-1 font-semibold">{name}</h3>

                <span
                    className={`shrink-0 rounded-full px-3 py-1 text-xs font-medium ${className}`}
                >
                    {label}
                </span>
            </div>

            <p className="mt-4 mb-4 text-sm text-gray-700">{description}</p>

            {!available ? (
                <p className="mt-auto text-xs text-gray-700">
                    The server administrator has to add the {name} app keys
                    first.
                </p>
            ) : (
                onConnect && (
                    <button
                        type="button"
                        aria-label={`${action}: ${name}`}
                        disabled={busy}
                        onClick={onConnect}
                        className="mt-auto inline-flex items-center gap-1 self-start text-sm font-medium text-brand-blue hover:text-brand-blue-dark disabled:opacity-50"
                    >
                        <Plus aria-hidden="true" size={16} />
                        {action}
                    </button>
                )
            )}
        </GlassCard>
    );
}
