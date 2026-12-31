import type { Guide } from "../types";

export const aiProviders: Guide = {
    slug: "ai-providers",
    title: "AI providers and usage",
    summary: "Add a key for one of twelve AI providers, and keep an eye on the cost.",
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
                        "Open [AI Providers](/ai/providers) and click **Add key** on the provider you want to use.",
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
            title: "Which providers you can use",
            blocks: [
                {
                    type: "list",
                    items: [
                        "OpenAI, Anthropic Claude, Google Gemini, DeepSeek, Perplexity, ElevenLabs, Mistral AI, NVIDIA, Meta and Together AI need only an API key.",
                        "**Perplexity** searches the web before it answers. Each search costs a little extra, which is not part of the estimated cost.",
                        "**ElevenLabs** reads a text aloud instead of writing one. See [AI Model](/docs/node-ai).",
                        "**Microsoft** also needs your **Azure resource name**, the first part of your endpoint before `.openai.azure.com`. In Azure, give the deployment the same name as the model, such as `gpt-6-luna`.",
                        "**Amazon Web Services** also needs the **AWS region** where you use Amazon Bedrock, such as `us-east-1`. Create a long-term Bedrock API key, because short-term keys stop working after 12 hours.",
                    ],
                },
                {
                    type: "note",
                    text: "The resource name or region can't be changed later. To use another one, add a new connection.",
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
                    text: "**Available Models** on the AI Providers page shows what each model is good for, and compares price, longest answer and answer formats. Search by provider to shorten the list.",
                },
                { type: "image", name: "providers", alt: "The AI Providers page with the providers and their status" },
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
