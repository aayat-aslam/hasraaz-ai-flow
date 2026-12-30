import { useState, type FormEvent } from "react";

import { LockKeyhole } from "lucide-react";

import GlassCard from "../../../components/GlassCard";
import { PLAIN_BUTTON, PRIMARY_BUTTON } from "../../../utils/depth";
import type { IntegrationProviderDefinition } from "../types/integration";
import { services } from "../utils/services";
import ServiceLogo from "./ServiceLogo";

const FIELD =
    "w-full rounded-lg border border-slate-200 bg-white p-3 text-sm shadow-[inset_0_2px_4px_rgb(0_0_0/0.1)]";

const METHODS = ["GET", "POST", "PUT", "PATCH", "DELETE"];

interface Props {
    service: IntegrationProviderDefinition;
    defaultName: string;
    busy: boolean;
    onSubmit: (name: string, configuration: Record<string, string>) => void;
    onCancel: () => void;
}

/** Give it a key, so it starts empty for each service. */
export default function ConnectForm({
    service,
    defaultName,
    busy,
    onSubmit,
    onCancel,
}: Props) {
    const [name, setName] = useState(defaultName);

    const [values, setValues] = useState<Record<string, string>>(
        service.id === "http" ? { method: "GET", auth_type: "bearer" } : {}
    );

    const oauth = service.auth === "oauth";

    const set = (key: string, value: string) =>
        setValues((current) => ({ ...current, [key]: value }));

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!busy && name.trim()) onSubmit(name.trim(), values);
    }

    const field = (
        key: string,
        label: string,
        {
            hint,
            secret,
            placeholder,
        }: { hint?: string; secret?: boolean; placeholder?: string } = {}
    ) => (
        <div key={key} className="space-y-2">
            <label className="block space-y-2">
                <span className="text-sm font-medium">{label}</span>

                <input
                    required
                    type={secret ? "password" : "text"}
                    autoComplete={secret ? "new-password" : "off"}
                    value={values[key] ?? ""}
                    placeholder={placeholder}
                    aria-describedby={hint ? `connect-${key}-hint` : undefined}
                    onChange={(event) => set(key, event.target.value)}
                    className={FIELD}
                />
            </label>

            {hint && (
                <p
                    id={`connect-${key}-hint`}
                    className="text-xs text-gray-700"
                >
                    {hint}
                </p>
            )}
        </div>
    );

    return (
        <GlassCard colour="var(--color-brand-blue)" className="p-6">
            <form
                aria-label={`Connect ${service.name}`}
                onSubmit={submit}
                className="space-y-5"
            >
                <div className="flex items-center gap-3">
                    <ServiceLogo provider={service.id} />

                    <div>
                        <h2 className="text-lg font-semibold">
                            Connect {service.name}
                        </h2>

                        <p className="text-sm text-gray-700">
                            {oauth
                                ? `You sign in at ${service.name}, then come back here to finish.`
                                : "Workflows in this organization can then use it."}
                        </p>
                    </div>
                </div>

                <div className="grid gap-5 md:grid-cols-2">
                    <div className="space-y-2">
                        <label className="block space-y-2">
                            <span className="text-sm font-medium">
                                Connection name
                            </span>

                            <input
                                // Moves the focus here, which also scrolls the
                                // form into view.
                                autoFocus
                                required
                                maxLength={100}
                                value={name}
                                aria-describedby="connect-name-hint"
                                onChange={(event) =>
                                    setName(event.target.value)
                                }
                                className={FIELD}
                            />
                        </label>

                        <p
                            id="connect-name-hint"
                            className="text-xs text-gray-700"
                        >
                            Shown when choosing a connection in an Integration
                            node.
                        </p>
                    </div>

                    {service.id === "discord" &&
                        field("webhook_url", "Discord webhook URL", {
                            secret: true,
                            placeholder: "https://discord.com/api/webhooks/...",
                            hint: "In Discord, open Server Settings, Integrations, Webhooks. Create one for your channel and copy its URL.",
                        })}

                    {services[service.id].fields?.map(
                        ({ key, label, hint, visible }) =>
                            field(key, label, { secret: !visible, hint })
                    )}

                    {service.id === "http" && (
                        <>
                            {field("url", "Approved HTTPS URL", {
                                placeholder: "https://api.example.com/orders",
                                hint: "The server administrator has to allow this host. The address can't contain a question mark.",
                            })}

                            <label className="block space-y-2">
                                <span className="text-sm font-medium">
                                    HTTP method
                                </span>

                                <select
                                    value={values.method}
                                    onChange={(event) =>
                                        set("method", event.target.value)
                                    }
                                    className={FIELD}
                                >
                                    {METHODS.map((method) => (
                                        <option key={method}>{method}</option>
                                    ))}
                                </select>
                            </label>

                            <label className="block space-y-2">
                                <span className="text-sm font-medium">
                                    Authentication type
                                </span>

                                <select
                                    value={values.auth_type}
                                    onChange={(event) =>
                                        // Leaves out what was typed for the
                                        // other type.
                                        setValues({
                                            url: values.url ?? "",
                                            method: values.method,
                                            auth_type: event.target.value,
                                        })
                                    }
                                    className={FIELD}
                                >
                                    <option value="bearer">Bearer token</option>
                                    <option value="basic">
                                        Username and password
                                    </option>
                                    <option value="api_key">
                                        X-API-Key header
                                    </option>
                                </select>
                            </label>

                            {values.auth_type === "basic" ? (
                                <>
                                    {field("username", "Username")}
                                    {field("password", "Password", {
                                        secret: true,
                                    })}
                                </>
                            ) : (
                                field("token", "Token or API key", {
                                    secret: true,
                                })
                            )}
                        </>
                    )}
                </div>

                <div className="flex flex-wrap gap-3">
                    <button
                        disabled={busy}
                        className={`rounded-lg bg-brand-blue px-5 py-2.5 text-sm font-medium text-white hover:bg-brand-blue-dark disabled:opacity-50 ${PRIMARY_BUTTON}`}
                    >
                        {busy
                            ? "Connecting..."
                            : oauth
                                ? `Continue to ${service.name}`
                                : "Save Connection"}
                    </button>

                    <button
                        type="button"
                        disabled={busy}
                        onClick={onCancel}
                        className={`rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium disabled:opacity-50 ${PLAIN_BUTTON}`}
                    >
                        Cancel
                    </button>
                </div>

                <p className="flex gap-2 border-t border-slate-900/10 pt-4 text-xs text-gray-700">
                    <LockKeyhole
                        aria-hidden="true"
                        size={16}
                        className="shrink-0"
                    />
                    {oauth
                        ? "Your password is never shared with us. The access you approve is stored encrypted."
                        : "Secrets are stored encrypted and are never shown again. Saving doesn't test them, so a wrong one only fails when a workflow runs."}
                </p>
            </form>
        </GlassCard>
    );
}
