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
            title: "Connect a service with a sign-in, such as Google or Slack",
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
                {
                    type: "text",
                    text: "This is how you connect Google Sheets, Gmail, Google Drive, Google Calendar, Slack, Microsoft Teams, Microsoft Power BI, X, Canva, QuickBooks and Zoho Projects. X charges its own fee for each post. For QuickBooks, you also choose the company.",
                },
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
            title: "Connect WhatsApp, Facebook, Instagram or LinkedIn",
            blocks: [
                {
                    type: "table",
                    head: ["Service", "What you need"],
                    rows: [
                        ["**WhatsApp**", "An app at `developers.facebook.com` with WhatsApp added. Copy the **Phone number ID** under **API Setup**. In **Business Settings**, **System users**, create a token with the permissions `whatsapp_business_messaging` and `whatsapp_business_management`."],
                        ["**Facebook**", "The ID of your Page and a Page access token with `pages_manage_posts` and `pages_read_engagement`. The steps are below."],
                        ["**Instagram**", "A business or creator account that is linked to a Facebook Page. Use the token of that Page, with `instagram_basic` and `instagram_content_publish` as well."],
                        ["**LinkedIn**", "An app at `linkedin.com/developers`. Create a token with its **OAuth token generator**. To post as yourself, choose `openid`, `profile` and `w_member_social`. To post as a company, choose `w_organization_social`."],
                    ],
                },
                {
                    type: "text",
                    text: "To get a Page token, open the **Graph API Explorer** at `developers.facebook.com/tools/explorer`, choose your app, add the permissions and generate a token. Then send the request below. It lists the ID and the token of each Page, and the ID of the Instagram account that is linked to it.",
                },
                {
                    type: "code",
                    label: "Request in the Graph API Explorer",
                    code: "me/accounts?fields=name,id,access_token,instagram_business_account",
                },
                {
                    type: "warning",
                    text: "A token from the Explorer stops working after a short time. For daily use, make it a long-lived token first; Meta explains how under **Get Long-Lived Tokens**. LinkedIn tokens also end after some time. Then connect again with a new one.",
                },
            ],
        },
        {
            title: "Connect AutoCAD, Salesforce, Zendesk, SAP or TallyPrime",
            blocks: [
                {
                    type: "table",
                    head: ["Service", "What you need"],
                    rows: [
                        ["**AutoCAD**", "An app at `aps.autodesk.com` of the kind **Server-to-Server** with the **Automation API**. Copy its **Client ID** and **Client secret**. Each conversion uses Autodesk credits."],
                        ["**Salesforce**", "Your domain, such as `my-company.my.salesforce.com`, and an app from the **External Client App Manager** in Setup. Give the app the scope `api`, turn on the **Client Credentials Flow** and choose the user it runs as. Copy the **consumer key** and the **consumer secret**."],
                        ["**Zendesk**", "Your address, such as `my-company.zendesk.com`. In the Admin Center, open **Apps and integrations**, **APIs**, **OAuth clients** and add a client of the kind **Confidential**. Copy the **identifier** and the **secret**."],
                        ["**SAP S/4HANA Cloud**", "A **communication arrangement** for the API you want to read. Use the host of its API address and the name and password of its **communication user**."],
                        ["**TallyPrime**", "A secure address that leads to the computer with TallyPrime. The steps are below."],
                    ],
                },
                {
                    type: "steps",
                    items: [
                        "In TallyPrime, press **F1**, open **Settings**, **Connectivity** and let TallyPrime act as a **Server**. It then answers on port 9000 of that computer.",
                        "Ask your administrator to put a web server or a tunnel in front of it that has an HTTPS address and asks for a user name and password.",
                        "Ask the administrator of this app to add the host of that address to `WORKFLOW_HTTP_ALLOWED_HOSTS`.",
                        "Here, click **Connect** on TallyPrime. Enter the address, the exact name of the company, the user name and the password.",
                        "Keep TallyPrime running with this company open. Otherwise, the workflow fails.",
                    ],
                },
                {
                    type: "warning",
                    text: "Never open port 9000 to the internet directly. TallyPrime doesn't ask for a password there, so anyone could read and change your accounts.",
                },
            ],
        },
        {
            title: "Connect any other app with a token",
            blocks: [
                {
                    type: "text",
                    text: "These services give you a token, which is a kind of password for this app. Create it there and paste it here.",
                },
                {
                    type: "table",
                    head: ["Service", "Where to get the token"],
                    rows: [
                        ["**Telegram**", "Open **@BotFather** in Telegram, send `/newbot` and copy the token. Then add the bot to your group or channel, or open the bot and press **Start** for a private chat."],
                        ["**Twilio SMS**", "Copy the **Account SID** and the **Auth Token** from the first page of the Twilio Console."],
                        ["**Jira**", "Enter your site, such as `my-team.atlassian.net`, and your email address. Create the token at `id.atlassian.com`, under **Security**, **API tokens**, without scopes. It ends after a year at the latest."],
                        ["**Notion**", "Create a token in Notion's Developer portal. If it belongs to an internal connection, open your page in Notion and add the connection under **Add connections**."],
                        ["**GitHub**", "Open **Settings**, **Developer settings**, **Fine-grained tokens**. Choose the repository and allow **Issues: Read and write**."],
                        ["**Airtable**", "Open `airtable.com/create/tokens`. Add the scopes `data.records:read` and `data.records:write`, and your base."],
                        ["**HubSpot**", "Open **Development**, **Keys**, **Service keys**. Create a key with the scope `crm.objects.contacts.write`."],
                        ["**Trello**", "Open `trello.com/apps/admin`, choose your Power-Up and generate an API key under **Trello Auth**. Then open the address below with your key and allow the access to get the token."],
                        ["**Figma**", "Open **Settings**, **Security**, **Personal access tokens**. Create one with the scope `file_comments:write`."],
                        ["**Zoho Cliq**", "Enter the address of your region, such as `cliq.zoho.in`. In Zoho Cliq, open **Bots & Tools**, **Webhook Tokens** and generate a token."],
                    ],
                },
                {
                    type: "code",
                    label: "Address for the Trello token",
                    code: "https://trello.com/1/authorize?expiration=never&scope=read,write&response_type=token&key=YOUR_API_KEY",
                },
                {
                    type: "steps",
                    items: [
                        "Click **Connect** on the service and enter a name.",
                        "Fill in what the form asks for and paste the token.",
                        "Click **Save Connection**.",
                    ],
                },
                { type: "image", name: "connect-telegram", alt: "The form to connect Telegram" },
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
                { type: "code", label: "Telegram: send a message", code: '{ "chat_id": "123456789" }' },
                {
                    type: "text",
                    text: "For a public channel, use its name, such as `@mychannel`. For any other chat, send a message there, open `https://api.telegram.org/botYOUR_TOKEN/getUpdates` in your browser and copy the `id` under `chat`. The ID of a group starts with a minus sign.",
                },
                {
                    type: "code",
                    label: "WhatsApp and Twilio SMS: the number to write to, with the country code",
                    code: '{ "to": "+911234567890" }',
                },
                {
                    type: "text",
                    text: "Twilio also needs `from`: your Twilio number, a messaging service or a sender name.",
                },
                {
                    type: "code",
                    label: "WhatsApp: send a template",
                    code: '{\n  "to": "+911234567890",\n  "template": "order_update",\n  "language": "en"\n}',
                },
                {
                    type: "text",
                    text: "WhatsApp only delivers a free message if the person wrote to you in the last 24 hours. Otherwise, send a template that Meta has approved. **Sent** means that WhatsApp accepted the message, not that it arrived.",
                },
                {
                    type: "code",
                    label: "WhatsApp: data for the placeholders of a template",
                    code: '{ "values": ["Asha", 1042] }',
                },
                {
                    type: "code",
                    label: "Instagram: data for a post",
                    code: '{\n  "image_url": "https://example.com/picture.jpg",\n  "text": "Our new shop is open"\n}',
                },
                {
                    type: "text",
                    text: "The picture must be a JPEG that everyone can open, between 4:5 and 1.91:1.",
                },
                {
                    type: "code",
                    label: "LinkedIn: post as a company",
                    code: '{ "organization_id": "5515715" }',
                },
                {
                    type: "text",
                    text: "The ID is the number in the address of your company's admin page. Leave the parameters empty to post as yourself.",
                },
                {
                    type: "code",
                    label: "Google Drive: save a document, or a plain text file with text",
                    code: '{ "type": "document" }',
                },
                {
                    type: "code",
                    label: "Google Calendar: create an event",
                    code: '{ "time_zone": "Asia/Kolkata" }',
                },
                {
                    type: "code",
                    label: "Data for an event",
                    code: '{\n  "title": "Call Asha",\n  "start": "2027-01-31T14:30",\n  "end": "2027-01-31T15:00"\n}',
                },
                {
                    type: "code",
                    label: "Jira: create an issue",
                    code: '{\n  "project": "SHOP",\n  "issue_type": "Task"\n}',
                },
                {
                    type: "text",
                    text: "The project is the short key in front of the issue numbers, such as `SHOP` in `SHOP-12`.",
                },
                { type: "code", label: "Notion: create a page", code: '{ "parent_page_id": "PAGE_ID" }' },
                {
                    type: "text",
                    text: "The new page is created inside this page. Its ID is the 32 letters and digits at the end of the page's link.",
                },
                { type: "code", label: "GitHub: create an issue", code: '{ "repository": "owner/repository" }' },
                {
                    type: "code",
                    label: "Airtable: read or add records",
                    code: '{\n  "base_id": "BASE_ID",\n  "table": "Orders"\n}',
                },
                {
                    type: "text",
                    text: "The base ID is in the address of your base and starts with `app`. When reading, you can add `max_records`, from 1 to 100. Without it, you get 20 records.",
                },
                {
                    type: "code",
                    label: "Airtable: data for adding a record, with the names of your columns",
                    code: '{\n  "fields": {\n    "Name": "Asha",\n    "Amount": 250\n  }\n}',
                },
                { type: "code", label: "Trello: create a card", code: '{ "list_id": "LIST_ID" }' },
                {
                    type: "text",
                    text: "To find the list ID, open a card of that list, add `.json` to its address and copy the value of `idList`.",
                },
                {
                    type: "code",
                    label: "Data for a Notion page, Jira issue, GitHub issue or Trello card",
                    code: '{\n  "title": "Late order 1042",\n  "text": "The customer is waiting since Monday."\n}',
                },
                {
                    type: "code",
                    label: "HubSpot: data for a contact, where only the email is required",
                    code: '{\n  "email": "asha@example.com",\n  "firstname": "Asha",\n  "lastname": "Rao",\n  "phone": "+91 98765 43210",\n  "company": "Example Ltd"\n}',
                },
                {
                    type: "text",
                    text: "AutoCAD, Salesforce, Zendesk and new QuickBooks customers need no parameters, only data.",
                },
                {
                    type: "code",
                    label: "Figma: comment on a file",
                    code: '{ "file_key": "FILE_KEY" }',
                },
                {
                    type: "text",
                    text: "The key is the part of the file's address after `/design/`.",
                },
                {
                    type: "code",
                    label: "Canva: create a design of the type doc, email, presentation or whiteboard",
                    code: '{ "type": "presentation" }',
                },
                {
                    type: "text",
                    text: "Open the new design with the `url` that the node passes on. It works for 30 days. Canva deletes a design that nobody edits within 7 days.",
                },
                {
                    type: "code",
                    label: "Power BI: add rows",
                    code: '{\n  "dataset_id": "DATASET_ID",\n  "table": "Orders"\n}',
                },
                {
                    type: "code",
                    label: "Power BI: data for two rows, with the names of your columns",
                    code: '{\n  "rows": [\n    { "Name": "Asha", "Amount": 250 },\n    { "Name": "Ravi", "Amount": 90 }\n  ]\n}',
                },
                {
                    type: "text",
                    text: "Adding rows only works with a push dataset. To refresh a dataset, leave out `table`. For a dataset outside **My workspace**, add `workspace_id`. Both IDs are in the address when you open the dataset in Power BI. Without Premium, Power BI allows 8 refreshes a day.",
                },
                {
                    type: "code",
                    label: "QuickBooks: create an invoice",
                    code: '{ "item_id": "1" }',
                },
                {
                    type: "code",
                    label: "QuickBooks: data for an invoice",
                    code: '{\n  "customer_id": "58",\n  "amount": 250,\n  "text": "Support in January"\n}',
                },
                {
                    type: "text",
                    text: "The item is the product or service on the invoice. The customer ID is the `id` that **Create customer** passes on.",
                },
                {
                    type: "code",
                    label: "SAP: read records",
                    code: '{\n  "service": "API_BUSINESS_PARTNER",\n  "entity": "A_BusinessPartner",\n  "fields": "BusinessPartner,BusinessPartnerFullName",\n  "max_records": 20\n}',
                },
                {
                    type: "text",
                    text: "The names are listed for each API at `api.sap.com`. Choose only the `fields` you need, because an answer over 32 KB is refused.",
                },
                {
                    type: "code",
                    label: "Zoho Cliq: send a message",
                    code: '{ "channel": "announcements" }',
                },
                {
                    type: "text",
                    text: "Use the unique name of the channel, which is in its details.",
                },
                {
                    type: "code",
                    label: "Zoho Projects: create a task",
                    code: '{\n  "portal_id": "PORTAL_ID",\n  "project_id": "PROJECT_ID"\n}',
                },
                {
                    type: "text",
                    text: "You can add `tasklist_id` to choose the task list.",
                },
                {
                    type: "code",
                    label: "TallyPrime: create a ledger",
                    code: '{ "group": "Sundry Debtors" }',
                },
                {
                    type: "code",
                    label: "TallyPrime: create a voucher of the type Sales, Purchase, Receipt, Payment, Journal or Contra",
                    code: '{ "voucher_type": "Receipt" }',
                },
                {
                    type: "code",
                    label: "TallyPrime: data for a voucher",
                    code: '{\n  "date": "2027-01-31",\n  "debit_ledger": "Cash",\n  "credit_ledger": "Asha Traders",\n  "amount": 1250.5\n}',
                },
                {
                    type: "text",
                    text: "Both ledgers must exist in TallyPrime with exactly these names.",
                },
                {
                    type: "code",
                    label: "Salesforce: data for a lead, where only the last name and the company are required",
                    code: '{\n  "lastname": "Rao",\n  "company": "Example Ltd",\n  "email": "asha@example.com"\n}',
                },
                {
                    type: "code",
                    label: "Zendesk: data for a ticket, with the customer if you like",
                    code: '{\n  "title": "Late order 1042",\n  "text": "Where is my order?",\n  "email": "asha@example.com",\n  "name": "Asha Rao"\n}',
                },
                {
                    type: "code",
                    label: "AutoCAD: data for converting a drawing",
                    code: '{\n  "drawing_url": "https://example.com/plan.dwg",\n  "result_url": "https://example.com/upload/plan.pdf"\n}',
                },
                {
                    type: "text",
                    text: "Autodesk downloads the drawing and uploads the PDF to `result_url` with a PUT request, such as a signed upload address of your cloud storage. The action only starts this. After a **Delay**, use **Check conversion** with the `id` to see the status.",
                },
                { type: "text", text: "Facebook, Instagram, X, Discord, HubSpot and HTTP API need no parameters either." },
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
