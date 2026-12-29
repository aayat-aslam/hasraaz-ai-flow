import {
    Ban,
    CircleCheck,
    CircleDashed,
    CircleX,
    Clock,
    LoaderCircle,
    RotateCw,
    SkipForward,
    type LucideIcon,
} from "lucide-react";

import type { ExecutionStatus, NodeStatus } from "../types/monitoring";

const grey = "bg-slate-100 text-slate-700";
const amber = "bg-brand-amber/20 text-slate-900";
const blue = "bg-brand-blue/10 text-brand-blue dark:bg-brand-blue/40";

export const statuses: Record<
    ExecutionStatus | NodeStatus,
    { label: string; icon: LucideIcon; className: string; colour: string }
> = {
    pending: { label: "Waiting", icon: CircleDashed, className: grey, colour: "#94a3b8" },
    queued: { label: "Queued", icon: Clock, className: grey, colour: "#94a3b8" },
    ready: { label: "Queued", icon: Clock, className: grey, colour: "#94a3b8" },
    running: {
        label: "Running",
        icon: LoaderCircle,
        className: blue,
        colour: "var(--color-brand-blue)",
    },
    retry_wait: {
        label: "Trying again",
        icon: RotateCw,
        className: amber,
        colour: "var(--color-brand-amber)",
    },
    succeeded: {
        label: "Succeeded",
        icon: CircleCheck,
        className: "bg-brand-green-light text-brand-green-dark",
        colour: "var(--color-brand-green)",
    },
    failed: {
        label: "Failed",
        icon: CircleX,
        className: "bg-brand-red-light text-brand-red-dark",
        colour: "var(--color-brand-red)",
    },
    skipped: {
        label: "Skipped",
        icon: SkipForward,
        className: blue,
        colour: "var(--color-brand-blue)",
    },
    cancelled: { label: "Cancelled", icon: Ban, className: amber, colour: "var(--color-brand-amber)" },
};
