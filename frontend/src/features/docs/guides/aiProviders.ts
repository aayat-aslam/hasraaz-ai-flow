import type { Guide } from "../types";

export const aiProviders: Guide = {
    slug: "ai-providers",
    title: "AI providers and usage",
    summary: "Add a key for OpenAI, Claude or Gemini, and keep an eye on the cost.",
    sections: [
        {
            title: "Add a provider key",
            blocks: [
                {
                    type: "text",
                    text: "AI nodes and the AI Assistant use your own account with the AI provider, and the provider bills you for it. Owners and admins can add keys.",
                },
                {
                    type: "steps",
                    items: [
                        "Open [AI Providers](/ai/providers) and click **Add key** on OpenAI, Anthropic Claude or Google Gemini.",
                        "Enter a **Connection name** that says what the key is for, such as `Support team key`.",
                        "If you have no key yet, open the **Get a key from** link and create one in your provider account.",
                        "Paste it into **API key** and click **Save Credential**.",
                    ],
                },
                { type: "image", name: "provider-form", alt: "The form to connect an AI provider" },
                {
                    type: "note",
                    text: "Keys are stored encrypted and never shown again. Saving doesn't test the key, so run a small workflow to check it.",
                },
            ],
        },
        {
            title: "Use the key in a workflow",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Add an **AI Model** node in the builder.",
                        "Choose the **Provider**, and then your key under **API Connection**.",
                        "Choose an **AI Model** and write the **Prompt**.",
                    ],
                },
                {
                    type: "text",
                    text: "**Available Models** on the AI Providers page compares the models by price, longest answer and answer formats.",
                },
                { type: "image", name: "providers", alt: "The AI Providers page with keys and the available models" },
            ],
        },
        {
            title: "Change or remove a key",
            blocks: [
                {
                    type: "list",
                    items: [
                        "**Rotate Key** replaces the key and keeps the connection, so your workflows go on working.",
                        "**Disconnect** removes the key. AI nodes that use this connection fail until you add a new key.",
                        "**Add New Key** makes a disconnected connection work again.",
                    ],
                },
            ],
        },
        {
            title: "Check usage and cost",
            blocks: [
                {
                    type: "text",
                    text: "Open [AI Usage](/ai/usage), or **Usage History** on the AI Providers page. It shows the number of calls, the tokens used, the estimated cost and a list of all calls.",
                },
                { type: "image", name: "usage", alt: "The AI usage page with cost, calls and tokens" },
                {
                    type: "note",
                    text: "The cost is an estimate in US dollars. The bill of your provider is what counts. Your plan also limits AI use per month; see [Billing](/billing).",
                },
            ],
        },
    ],
};
