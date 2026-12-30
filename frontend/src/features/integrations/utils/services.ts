import type {
    ConnectionStatus,
    IntegrationProvider,
    IntegrationProviderDefinition,
} from "../types/integration";

interface Service {
    description: string;
    colour: string;
    // What to paste, for a service without a sign-in. All of it is secret,
    // except what is marked as visible.
    fields?: {
        key: string;
        label: string;
        hint: string;
        visible?: boolean;
    }[];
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
    google_drive: {
        description: "Save texts as files or documents in your Google Drive.",
        colour: "#ffba00",
    },
    google_calendar: {
        description: "Add events to your Google Calendar.",
        colour: "#4285f4",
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
    telegram: {
        description: "Send messages to a Telegram chat, group or channel.",
        colour: "#229ed9",
        fields: [
            {
                key: "token",
                label: "Bot token",
                hint: "In Telegram, open @BotFather, send /newbot and copy the token it gives you.",
            },
        ],
    },
    whatsapp: {
        description: "Send WhatsApp messages from your business number.",
        colour: "#25d366",
        fields: [
            {
                key: "phone_number_id",
                label: "Phone number ID",
                hint: "In your Meta app, open WhatsApp, API Setup. It is the ID below the number, not the number itself.",
                visible: true,
            },
            {
                key: "token",
                label: "Access token",
                hint: "Create a token of a system user in Meta Business Settings, with the permission whatsapp_business_messaging.",
            },
        ],
    },
    facebook: {
        description: "Publish posts on your Facebook Page.",
        colour: "#1877f2",
        fields: [
            {
                key: "page_id",
                label: "Page ID",
                hint: "On your Page, open About, Page transparency.",
                visible: true,
            },
            {
                key: "token",
                label: "Page access token",
                hint: "A token of the Page, not of your own account, with the permission pages_manage_posts. Docs shows how to get it.",
            },
        ],
    },
    instagram: {
        description: "Publish pictures on your Instagram business account.",
        colour: "#e1306c",
        fields: [
            {
                key: "account_id",
                label: "Instagram account ID",
                hint: "A long number, not your user name. Docs shows how to find it.",
                visible: true,
            },
            {
                key: "token",
                label: "Page access token",
                hint: "The token of the Facebook Page that your Instagram account is linked to, with the permission instagram_content_publish.",
            },
        ],
    },
    x: {
        description: "Publish posts on your X account.",
        colour: "#57606a",
    },
    linkedin: {
        description: "Publish posts as yourself or as your company.",
        colour: "#0a66c2",
        fields: [
            {
                key: "token",
                label: "Access token",
                hint: "Create one with LinkedIn's token generator. It needs openid, profile and w_member_social, or w_organization_social for a company.",
            },
        ],
    },
    twilio: {
        description: "Send text messages to phones.",
        colour: "#f22f46",
        fields: [
            {
                key: "account_sid",
                label: "Account SID",
                hint: "On the first page of the Twilio Console. It starts with AC.",
                visible: true,
            },
            {
                key: "auth_token",
                label: "Auth Token",
                hint: "Below the Account SID in the Twilio Console.",
            },
        ],
    },
    notion: {
        description: "Create pages in your Notion workspace.",
        colour: "#64748b",
        fields: [
            {
                key: "token",
                label: "Notion token",
                hint: "Create one in Notion's Developer portal. A token of an internal connection also needs access to the page, under Add connections.",
            },
        ],
    },
    jira: {
        description: "Create issues in your Jira projects.",
        colour: "#2684ff",
        fields: [
            {
                key: "site",
                label: "Jira site",
                hint: "The start of the address, for example my-team.atlassian.net.",
                visible: true,
            },
            {
                key: "email",
                label: "Email address",
                hint: "The one you sign in to Jira with.",
                visible: true,
            },
            {
                key: "token",
                label: "API token",
                hint: "Create one at id.atlassian.com, under Security, API tokens. Choose the kind without scopes.",
            },
        ],
    },
    github: {
        description: "Create issues in a GitHub repository.",
        colour: "#57606a",
        fields: [
            {
                key: "token",
                label: "Personal access token",
                hint: "In GitHub, open Settings, Developer settings, Fine-grained tokens. Choose the repository and allow Issues: Read and write.",
            },
        ],
    },
    airtable: {
        description: "Read records from an Airtable table, or add new ones.",
        colour: "#fcb400",
        fields: [
            {
                key: "token",
                label: "Personal access token",
                hint: "Create one at airtable.com/create/tokens with the scopes data.records:read and data.records:write, and add your base.",
            },
        ],
    },
    hubspot: {
        description: "Add contacts to your HubSpot CRM.",
        colour: "#ff7a59",
        fields: [
            {
                key: "token",
                label: "Service key",
                hint: "In HubSpot, open Development, Keys, Service keys. Create one with the scope crm.objects.contacts.write.",
            },
        ],
    },
    trello: {
        description: "Create cards on a Trello board.",
        colour: "#0079bf",
        fields: [
            {
                key: "api_key",
                label: "API key",
                hint: "At trello.com/apps/admin, open your Power-Up, then the Trello Auth tab, and generate an API key.",
            },
            {
                key: "token",
                label: "Token",
                hint: "Belongs to the API key. It needs write access. The Integrations guide in Docs shows how to get it.",
            },
        ],
    },
    figma: {
        description: "Add comments to your Figma files.",
        colour: "#f24e1e",
        fields: [
            {
                key: "token",
                label: "Personal access token",
                hint: "In Figma, open Settings, Security, Personal access tokens. Create one with the scope file_comments:write.",
            },
        ],
    },
    canva: {
        description: "Create empty Canva designs, ready to edit.",
        colour: "#00c4cc",
    },
    autocad: {
        description: "Convert AutoCAD drawings to PDF.",
        colour: "#e51050",
        fields: [
            {
                key: "client_id",
                label: "Client ID",
                hint: "At aps.autodesk.com, create a server-to-server app with the Automation API and copy its Client ID.",
                visible: true,
            },
            {
                key: "client_secret",
                label: "Client secret",
                hint: "Below the Client ID of the same app.",
            },
        ],
    },
    salesforce: {
        description: "Add leads to your Salesforce CRM.",
        colour: "#00a1e0",
        fields: [
            {
                key: "site",
                label: "Salesforce domain",
                hint: "The start of your address, for example my-company.my.salesforce.com.",
                visible: true,
            },
            {
                key: "client_id",
                label: "Consumer key",
                hint: "Of an app in Salesforce that allows the client credentials flow. Docs shows how to set it up.",
                visible: true,
            },
            {
                key: "client_secret",
                label: "Consumer secret",
                hint: "Beside the consumer key of the same app.",
            },
        ],
    },
    zendesk: {
        description: "Create support tickets in Zendesk.",
        colour: "#78a300",
        fields: [
            {
                key: "site",
                label: "Zendesk address",
                hint: "The start of your address, for example my-company.zendesk.com.",
                visible: true,
            },
            {
                key: "client_id",
                label: "Client identifier",
                hint: "In the Zendesk Admin Center, open Apps and integrations, APIs, OAuth clients, and add a confidential client.",
                visible: true,
            },
            {
                key: "client_secret",
                label: "Client secret",
                hint: "Zendesk shows it once, when you save the client.",
            },
        ],
    },
    zoho_cliq: {
        description: "Send messages to your Zoho Cliq channels.",
        colour: "#0072c6",
        fields: [
            {
                key: "site",
                label: "Zoho Cliq address",
                hint: "The one of your region, for example cliq.zoho.com or cliq.zoho.in.",
                visible: true,
            },
            {
                key: "token",
                label: "Webhook token",
                hint: "In Zoho Cliq, open Bots & Tools, Webhook Tokens, and generate one.",
            },
        ],
    },
    zoho_projects: {
        description: "Create tasks in your Zoho projects.",
        colour: "#089949",
    },
    powerbi: {
        description: "Add rows to a Power BI dataset, or refresh it.",
        colour: "#f2c811",
    },
    quickbooks: {
        description: "Create customers and invoices in QuickBooks Online.",
        colour: "#2ca01c",
    },
    sap: {
        description: "Read records from SAP S/4HANA Cloud.",
        colour: "#008fd3",
        fields: [
            {
                key: "site",
                label: "API address",
                hint: "The host of your system's API, for example my123456-api.s4hana.cloud.sap.",
                visible: true,
            },
            {
                key: "username",
                label: "Communication user",
                hint: "The user of a communication arrangement in SAP, not your own sign-in.",
                visible: true,
            },
            {
                key: "password",
                label: "Password",
                hint: "The password of the communication user.",
            },
        ],
    },
    tally: {
        description: "Create ledgers and vouchers in TallyPrime.",
        colour: "#3068b2",
        fields: [
            {
                key: "url",
                label: "HTTPS address",
                hint: "A secure address that leads to TallyPrime. The server administrator has to allow its host. Docs shows how to set it up.",
                visible: true,
            },
            {
                key: "company",
                label: "Company name",
                hint: "Exactly as in TallyPrime. The company must be open there.",
                visible: true,
            },
            {
                key: "username",
                label: "User name",
                hint: "The one that the address asks for.",
                visible: true,
            },
            {
                key: "password",
                label: "Password",
                hint: "Belongs to the user name.",
            },
        ],
    },
    http: {
        description: "Call another API with its own key or password.",
        colour: "#0ea5e9",
    },
};

/** The order in which services are listed: what most teams look for comes first. */
export const categories: { name: string; services: IntegrationProvider[] }[] = [
    {
        name: "Email and messaging",
        services: [
            "gmail",
            "whatsapp",
            "slack",
            "teams",
            "telegram",
            "twilio",
            "discord",
            "zoho_cliq",
        ],
    },
    {
        name: "Files and data",
        services: [
            "google_sheets",
            "google_drive",
            "notion",
            "airtable",
            "powerbi",
        ],
    },
    {
        name: "Sales and support",
        services: ["salesforce", "hubspot", "zendesk"],
    },
    {
        name: "Projects and planning",
        services: ["google_calendar", "jira", "trello", "zoho_projects"],
    },
    {
        name: "Social media",
        services: ["instagram", "facebook", "linkedin", "x"],
    },
    {
        name: "Accounting and business",
        services: ["quickbooks", "tally", "sap"],
    },
    {
        name: "Design",
        services: ["canva", "figma", "autocad"],
    },
    {
        name: "Developer tools",
        services: ["github", "http"],
    },
];

/** Categories without a service are left out. */
export const byCategory = (providers: IntegrationProviderDefinition[]) =>
    categories
        .map(({ name, services: ids }) => ({
            name,
            services: ids
                .map((id) => providers.find((item) => item.id === id))
                .filter((item) => item !== undefined),
        }))
        .filter((category) => category.services.length > 0);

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
