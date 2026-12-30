import type { Guide } from "../types";

export const integrations: Guide = {
    slug: "integrations",
    title: "Integrations",
    summary: "Connect other services and use them in a workflow.",
    sections: [
        {
            title: "How it works",
            blocks: [
                {
                    type: "text",
                    text: "First you connect a service once on the [Integrations](/integrations) page. Then any workflow of your organization can use that connection in an **Integration** node. Owners and admins can add connections.",
                },
                { type: "image", name: "integrations", alt: "The integrations page with services and connections" },
                {
                    type: "table",
                    head: ["Status", "Meaning"],
                    rows: [
                        ["**Connected**", "Ready to use."],
                        ["**Not connected**", "Click **Connect** to set it up."],
                        ["**Needs reconnecting**", "The service no longer accepts the sign-in. Click **Reconnect**."],
                        ["**Needs setup**", "The server administrator must first add the app keys of this service."],
                    ],
                },
            ],
        },
        {
            title: "Connect Google Sheets, Gmail, Slack or Microsoft Teams",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Click **Connect** on the service.",
                        "Enter a **Connection name** and click **Continue to** the service.",
                        "Sign in there and allow the access it asks for.",
                        "You come back to this app, and the connection is listed under **Your connections**.",
                    ],
                },
                { type: "image", name: "connect-google", alt: "The form to connect Google Sheets" },
            ],
        },
        {
            title: "Connect Discord",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "In Discord, open **Server Settings**, **Integrations**, **Webhooks**.",
                        "Create a webhook for your channel and copy its URL.",
                        "Here, click **Connect** on Discord. Enter a name and paste the **Discord webhook URL**.",
                        "Click **Save Connection**.",
                    ],
                },
                { type: "image", name: "connect-discord", alt: "The form to connect Discord" },
            ],
        },
        {
            title: "Connect any other system with HTTP API",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Click **Connect** on HTTP API and enter a name.",
                        "Enter the **Approved HTTPS URL**. The server administrator must have allowed this host.",
                        "Choose the **HTTP method**.",
                        "Choose the **Authentication type**: bearer token, username and password, or an X-API-Key header. Then enter the secret.",
                        "Click **Save Connection**.",
                    ],
                },
                { type: "image", name: "connect-http", alt: "The form to connect an HTTP API" },
                {
                    type: "note",
                    text: "Saving doesn't test a secret. Run a small workflow to check the connection.",
                },
            ],
        },
        {
            title: "Use a connection in a workflow",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Add an **Integration** node in the builder.",
                        "Choose the **Connector action** and the **Connection**.",
                        "Click **Insert example parameters** and replace the example values with your own.",
                        "For messages, make sure the node receives a field named `text`. If your data has another name, use an input mapping.",
                    ],
                },
                { type: "image", name: "node-integration", alt: "The Integration node set up to send a Slack message" },
                {
                    type: "code",
                    label: "Input mapping that sends the field message",
                    code: '{ "text": "message" }',
                },
                {
                    type: "code",
                    label: "Input mapping that sends the text answer of an AI node",
                    code: '{ "text": "$" }',
                },
            ],
        },
        {
            title: "Action parameters for each service",
            blocks: [
                {
                    type: "code",
                    label: "Google Sheets: read or add rows",
                    code: '{\n  "spreadsheet_id": "SPREADSHEET_ID",\n  "range": "Sheet1!A1:C100"\n}',
                },
                {
                    type: "text",
                    text: "The ID is the long part of the sheet's address, between `/d/` and `/edit`. To add rows, the node must receive a field named `rows`: a list of 1 to 100 rows, each with up to 50 values.",
                },
                {
                    type: "code",
                    label: "Data for adding two rows",
                    code: '{\n  "rows": [\n    ["Asha", "high"],\n    ["Ravi", "low"]\n  ]\n}',
                },
                {
                    type: "code",
                    label: "Gmail: send an email",
                    code: '{\n  "from": "sender@example.com",\n  "to": "recipient@example.com",\n  "subject": "Workflow notification"\n}',
                },
                { type: "code", label: "Slack: send a message", code: '{ "channel_id": "C0123456789" }' },
                {
                    type: "code",
                    label: "Microsoft Teams: send a message",
                    code: '{\n  "team_id": "TEAM_UUID",\n  "channel_id": "CHANNEL_ID"\n}',
                },
                { type: "text", text: "Discord and HTTP API need no parameters." },
            ],
        },
        {
            title: "Disconnect a service",
            blocks: [
                {
                    type: "text",
                    text: "Click **Disconnect** on the connection. Workflows that use it fail at that node until you choose another connection there and publish again.",
                },
            ],
        },
    ],
};
