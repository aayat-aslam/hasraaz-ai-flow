import { KeyRound, Link2 } from "lucide-react";

import GlassCard from "../../../components/GlassCard";
import IconTile from "../../../components/IconTile";
import { exampleScript, webhookUrl } from "../utils/trigger";
import CopyButton from "./CopyButton";

const codeClass =
    "block rounded-lg border border-slate-200 bg-white p-3 font-mono text-sm text-gray-900";

const headers = [
    ["Content-Type", "application/json"],
    ["X-Webhook-Timestamp", "The current Unix time in seconds. Requests more than 5 minutes off are refused."],
    ["X-Webhook-Event-Id", "A new UUID for every event. Sending the same ID again does not start a second run."],
    ["X-Webhook-Signature", "The signature, as lowercase hexadecimal."],
];

interface Props {
    path: string;
    secret: string | null;
    onHideSecret: () => void;
}

export default function WebhookDetails({ path, secret, onHideSecret }: Props) {
    const url = webhookUrl(path);
    const script = exampleScript(url);

    return (
        <>
            {secret && (
                <GlassCard colour="var(--color-brand-amber)" className="p-5">
                    <div className="flex items-center gap-3">
                        <IconTile icon={KeyRound} tone="amber" size="lg" />

                        <div>
                            <h2 className="font-semibold">Webhook secret</h2>

                            <p className="text-sm text-gray-700">
                                Copy it now. It will not be shown again.
                            </p>
                        </div>
                    </div>

                    <code className={`mt-4 break-all ${codeClass}`}>
                        {secret}
                    </code>

                    <div className="mt-4 flex flex-wrap items-center gap-4">
                        <CopyButton text={secret} label="Copy secret" />

                        <button
                            type="button"
                            className="text-sm font-medium text-brand-blue hover:text-brand-blue-dark"
                            onClick={onHideSecret}
                        >
                            Hide secret
                        </button>
                    </div>
                </GlassCard>
            )}

            <GlassCard colour="var(--color-brand-blue)" className="p-5">
                <div className="flex items-center gap-3">
                    <IconTile icon={Link2} tone="blue" size="lg" />

                    <div>
                        <h2 className="font-semibold">Webhook address</h2>

                        <p className="text-sm text-gray-700">
                            Send a signed POST request here to start a run.
                        </p>
                    </div>
                </div>

                <code className={`mt-4 break-all ${codeClass}`}>{url}</code>

                <div className="mt-4">
                    <CopyButton text={url} label="Copy address" />
                </div>

                <div className="mt-5 border-t border-slate-900/10 pt-5">
                    <h3 className="font-semibold">How to sign a request</h3>

                    <p className="mt-2 text-sm text-gray-700">
                        Join the timestamp, the event ID and the exact body
                        with dots, then create an HMAC-SHA256 of that text
                        with your secret. The body must be a JSON object or
                        array of up to 32 KB. Send these headers:
                    </p>

                    <dl className="mt-3 space-y-2 text-sm">
                        {headers.map(([name, text]) => (
                            <div
                                key={name}
                                className="sm:grid sm:grid-cols-[13rem_1fr] sm:gap-3"
                            >
                                <dt className="font-mono font-medium">
                                    {name}
                                </dt>
                                <dd className="text-gray-700">{text}</dd>
                            </div>
                        ))}
                    </dl>

                    <h3 className="mt-5 font-semibold">Example</h3>

                    <p className="mt-1 text-sm text-gray-700">
                        Runs in a macOS or Linux terminal.
                    </p>

                    <pre
                        tabIndex={0}
                        className={`mt-3 overflow-x-auto ${codeClass}`}
                    >
                        {script}
                    </pre>

                    <div className="mt-4">
                        <CopyButton text={script} label="Copy example" />
                    </div>
                </div>
            </GlassCard>
        </>
    );
}
