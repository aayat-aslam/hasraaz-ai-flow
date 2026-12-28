import type { ExecutionEvent } from "../types/monitoring";
import { time } from "../utils/format";
import { statuses } from "../utils/statuses";

const runTexts: Partial<Record<ExecutionEvent["to_status"], string>> = {
    queued: "Run was queued",
    running: "Run started",
    succeeded: "Run succeeded",
    failed: "Run failed",
    cancelled: "Run was cancelled",
};

const nodeTexts: Partial<Record<ExecutionEvent["to_status"], string>> = {
    ready: "is ready to run",
    running: "started",
    retry_wait: "failed and will be tried again",
    succeeded: "succeeded",
    failed: "failed",
    skipped: "was skipped",
    cancelled: "was cancelled",
};

interface Props {
    events: ExecutionEvent[];
    // Of the nodes, by their key.
    names: Record<string, string>;
}

function describe(event: ExecutionEvent, names: Props["names"]) {
    if (!event.node_key) return runTexts[event.to_status] ?? event.type;

    const name = names[event.node_key] ?? event.node_key;
    const again =
        event.to_status === "running" && (event.attempt ?? 1) > 1
            ? ` again (attempt ${event.attempt})`
            : "";

    return `${name} ${nodeTexts[event.to_status] ?? event.to_status}${again}`;
}

export default function ExecutionTimeline({ events, names }: Props) {
    if (!events.length) {
        return (
            <p className="text-sm text-gray-700">
                No history was recorded for this run.
            </p>
        );
    }

    return (
        <ol>
            {events.map((event, index) => {
                const { icon: Icon, className } = statuses[event.to_status];

                return (
                    <li key={event.id} className="relative flex gap-3 pb-5 last:pb-0">
                        {index < events.length - 1 && (
                            <span
                                aria-hidden="true"
                                className="absolute top-7 bottom-0 left-3.5 w-px bg-slate-300"
                            />
                        )}

                        <span
                            aria-hidden="true"
                            className={`flex size-7 shrink-0 items-center justify-center rounded-full ${className}`}
                        >
                            <Icon size={14} />
                        </span>

                        <div className="min-w-0 flex-1 pt-1 text-sm">
                            <div className="flex justify-between gap-3">
                                <p
                                    className={`min-w-0 break-words ${
                                        event.node_key ? "" : "font-semibold"
                                    }`}
                                >
                                    {describe(event, names)}
                                </p>

                                <time
                                    dateTime={event.occurred_at}
                                    className="shrink-0 text-gray-700 tabular-nums"
                                >
                                    {time(event.occurred_at)}
                                </time>
                            </div>

                            {/* The run repeats the error of its node. */}
                            {event.node_key && event.error_message && (
                                <p className="mt-1 break-words text-gray-700">
                                    {event.error_message}
                                </p>
                            )}
                        </div>
                    </li>
                );
            })}
        </ol>
    );
}
