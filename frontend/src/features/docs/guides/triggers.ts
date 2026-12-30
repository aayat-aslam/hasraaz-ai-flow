import type { Guide } from "../types";

export const triggers: Guide = {
    slug: "triggers",
    title: "Start workflows automatically",
    summary: "Run a workflow on a schedule, or when another system calls it.",
    sections: [
        {
            title: "The three ways to start",
            blocks: [
                {
                    type: "table",
                    head: ["Trigger type", "Starts the workflow"],
                    rows: [
                        ["**manual**", "when someone clicks **Run**"],
                        ["**schedule**", "at fixed times, such as every morning"],
                        ["**webhook**", "when another system sends a request"],
                    ],
                },
                {
                    type: "text",
                    text: "You choose the type in the trigger node. Then you publish the workflow and enable the trigger on its **Triggers** page.",
                },
            ],
        },
        {
            title: "Run on a schedule",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Select the trigger node in the builder and set **Trigger type** to **schedule**.",
                        "Enter when to run as a cron expression, using UTC time.",
                        "Click **Publish**.",
                        "Open **Triggers** from the workflow's page and click **Enable schedule**.",
                        "Check **Next run (your time)**. It shows the time in your own time zone.",
                    ],
                },
                { type: "image", name: "trigger-schedule", alt: "An enabled schedule with its next run" },
                {
                    type: "text",
                    text: "A cron expression has five parts: minute, hour, day of the month, month and day of the week.",
                },
                {
                    type: "table",
                    head: ["Cron expression", "Runs"],
                    rows: [
                        ["`0 9 * * *`", "every day at 9:00 UTC (14:30 in India)"],
                        ["`30 3 * * 1-5`", "Monday to Friday at 3:30 UTC (9:00 in India)"],
                        ["`0 * * * *`", "every hour, on the hour"],
                        ["`0 6 1 * *`", "on the first day of every month at 6:00 UTC"],
                    ],
                },
            ],
        },
        {
            title: "Start from another system with a webhook",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Set **Trigger type** to **webhook** in the trigger node and publish the workflow.",
                        "Open **Triggers** and click **Enable webhook**.",
                        "Click **Copy secret** right away and store it safely. It is shown only once.",
                        "Click **Copy address** and enter it in the other system.",
                        "Click **Copy example** to get a ready-made test request. Put your secret in it and run it in a terminal.",
                        "Open [Monitoring](/monitoring) to see the run it started.",
                    ],
                },
                { type: "image", name: "trigger-webhook", alt: "An enabled webhook with its secret and address" },
                {
                    type: "warning",
                    text: "Anyone with the secret can start the workflow. If it is lost or was seen by others, click **Create new secret**. The old one then stops working.",
                },
            ],
        },
        {
            title: "What a webhook request must contain",
            blocks: [
                {
                    type: "text",
                    text: "This part is for the developer of the other system. Send a POST request with a JSON object or list of up to 32 KB. The trigger node passes it on as its result.",
                },
                {
                    type: "table",
                    head: ["Header", "Value"],
                    rows: [
                        ["`Content-Type`", "`application/json`"],
                        ["`X-Webhook-Timestamp`", "The current Unix time in seconds, at most 5 minutes off."],
                        ["`X-Webhook-Event-Id`", "A new UUID for every event. The same ID doesn't start a second run."],
                        ["`X-Webhook-Signature`", "The signature, in lowercase hexadecimal."],
                    ],
                },
                {
                    type: "text",
                    text: "The signature is an HMAC-SHA256, made with the secret, of the timestamp, the event ID and the exact body, joined with dots.",
                },
                { type: "code", label: "Text to sign", code: "timestamp.event-id.body" },
            ],
        },
        {
            title: "After you publish again",
            blocks: [
                {
                    type: "text",
                    text: "A trigger belongs to one published version. If the **Triggers** page says **Needs update** after you publish, enable the trigger again. To stop automatic runs, click **Disable**.",
                },
            ],
        },
    ],
};
