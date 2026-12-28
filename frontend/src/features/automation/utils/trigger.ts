import { api } from "../../../services/api";
import type { WorkflowDefinition } from "../../workflows/types/workflow";

export interface TriggerSettings {
    mode: string;
    cron: string;
}

/** How a workflow starts, as set in its trigger node. */
export function triggerSettings(
    definition: WorkflowDefinition
): TriggerSettings {
    const data = definition.nodes.find(
        (node) => node.type === "trigger"
    )?.data;

    const mode = String(data?.mode ?? "manual");

    return {
        mode,
        cron: mode === "schedule" ? String(data?.cron ?? "").trim() : "",
    };
}

export function sameSettings(a: TriggerSettings, b: TriggerSettings) {
    return a.mode === b.mode && a.cron === b.cron;
}

/** The address with the API's server, as other systems need it. */
export function webhookUrl(path: string): string {
    const base = new URL(api.defaults.baseURL ?? "/", window.location.href);

    return new URL(path, base).href;
}

/** A script that sends one correctly signed request. */
export function exampleScript(url: string): string {
    return `URL='${url}'
SECRET='paste your secret here'
BODY='{"message":"Hello"}'

TIMESTAMP=$(date +%s)
EVENT_ID=$(uuidgen)
SIGNATURE=$(printf '%s' "$TIMESTAMP.$EVENT_ID.$BODY" \\
  | openssl dgst -sha256 -hmac "$SECRET" | sed 's/^.* //')

curl -X POST "$URL" \\
  -H "Content-Type: application/json" \\
  -H "X-Webhook-Timestamp: $TIMESTAMP" \\
  -H "X-Webhook-Event-Id: $EVENT_ID" \\
  -H "X-Webhook-Signature: $SIGNATURE" \\
  --data-raw "$BODY"`;
}
