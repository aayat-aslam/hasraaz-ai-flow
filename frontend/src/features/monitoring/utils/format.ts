import type { TriggerType } from "../types/monitoring";

export const triggers: Record<TriggerType, string> = {
    manual: "Manual",
    schedule: "Schedule",
    webhook: "Webhook",
};

export const dateTime = (value: string) =>
    new Date(value).toLocaleString(undefined, {
        dateStyle: "medium",
        timeStyle: "short",
    });

export const time = (value: string) =>
    new Date(value).toLocaleTimeString(undefined, { timeStyle: "medium" });

/** Times are saved in whole seconds, so 0 only means less than one. */
export function duration(seconds: number) {
    if (seconds < 1) return "Under 1 s";
    if (seconds < 60) return `${Number(seconds.toFixed(1))} s`;

    const whole = Math.round(seconds);
    const hours = Math.floor(whole / 3600);
    const minutes = Math.floor(whole / 60) % 60;

    return hours
        ? `${hours} h ${minutes} min`
        : `${minutes} min ${whole % 60} s`;
}

export const between = (from: string | null, to: string | null) =>
    from && to
        ? duration((Date.parse(to) - Date.parse(from)) / 1000)
        : null;
