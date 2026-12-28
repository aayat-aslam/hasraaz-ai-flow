import type { ConnectionStatus, IntegrationProvider } from "../types/integration";

interface Service {
    description: string;
    colour: string;
}

export const services: Record<IntegrationProvider, Service> = {
    google_sheets: {
        description: "Read rows from a spreadsheet, or add new ones.",
        colour: "var(--color-brand-green)",
    },
    gmail: {
        description: "Send emails from your own Gmail address.",
        colour: "#ea4335",
    },
    slack: {
        description: "Send messages to your Slack channels.",
        colour: "var(--color-brand-amber)",
    },
    teams: {
        description: "Send messages to your Microsoft Teams channels.",
        colour: "#5059c9",
    },
    discord: {
        description: "Send messages to a Discord channel.",
        colour: "#5865f2",
    },
    http: {
        description: "Call another API with its own key or password.",
        colour: "#0ea5e9",
    },
};

export const statuses: Record<
    ConnectionStatus,
    { label: string; className: string }
> = {
    active: {
        label: "Connected",
        className: "bg-brand-green-light text-brand-green-dark",
    },
    reconnect_required: {
        label: "Needs reconnecting",
        className: "bg-brand-amber/20 text-slate-900",
    },
    disconnected: {
        label: "Disconnected",
        className: "bg-slate-100 text-slate-700",
    },
};
