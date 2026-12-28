import type { ExecutionStatus, NodeStatus } from "../types/monitoring";
import { statuses } from "../utils/statuses";

export default function StatusBadge({
    status,
}: {
    status: ExecutionStatus | NodeStatus;
}) {
    const { label, icon: Icon, className } = statuses[status];

    return (
        <span
            className={`inline-flex shrink-0 items-center gap-1.5 rounded-full px-3 py-1 text-xs font-medium whitespace-nowrap ${className}`}
        >
            <Icon
                aria-hidden="true"
                size={14}
                className={
                    status === "running" ? "motion-safe:animate-spin" : ""
                }
            />
            {label}
        </span>
    );
}
