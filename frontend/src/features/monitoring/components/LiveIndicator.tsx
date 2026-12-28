import { POLL_MS, type Connection } from "../hooks/useLiveMonitoring";

const looks: Record<Connection, { label: string; dot: string }> = {
    connecting: { label: "Connecting...", dot: "bg-slate-300" },
    live: {
        label: "Live",
        dot: "bg-brand-green motion-safe:animate-pulse",
    },
    polling: {
        label: `Updates every ${POLL_MS / 1000} seconds`,
        dot: "bg-brand-amber",
    },
    stopped: { label: "Final result", dot: "bg-slate-300" },
};

export default function LiveIndicator({
    connection,
}: {
    connection: Connection;
}) {
    const { label, dot } = looks[connection];

    return (
        <span className="inline-flex items-center gap-2 text-sm font-medium text-gray-700">
            <span
                aria-hidden="true"
                className={`size-2.5 rounded-full ${dot}`}
            />
            {label}
        </span>
    );
}
