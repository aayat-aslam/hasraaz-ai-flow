import type { Guide } from "../types";

export const gettingStarted: Guide = {
    slug: "getting-started",
    title: "Getting started",
    summary: "What the app does, the words it uses, and what each page is for.",
    sections: [
        {
            title: "What you can do here",
            blocks: [
                {
                    type: "text",
                    text: "Hasraaz AI Flow runs work for you automatically. You draw the work as a **workflow**: a start, some steps, and a result. A workflow can ask an AI model, make decisions, call other services and send messages.",
                },
                {
                    type: "table",
                    head: ["Word", "Meaning"],
                    rows: [
                        ["Workflow", "The whole automation, from start to result."],
                        ["Node", "One step of a workflow, such as a condition or an AI request."],
                        ["Trigger", "The first node. It decides what starts the workflow."],
                        ["Run", "One time that a workflow was carried out."],
                        ["Draft", "The version you are editing. It never runs."],
                        ["Published version", "A fixed copy of the draft. This is what runs."],
                        ["Connection", "A saved sign-in or key for another service."],
                        ["Organization", "Your team's workspace. Everything you make belongs to it."],
                    ],
                },
            ],
        },
        {
            title: "Create an account and find your way",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "On the sign-in page, choose to register. Enter your name, email address, organization name and a password of at least 12 characters.",
                        "You arrive on the [Dashboard](/dashboard). It shows recent activity, open problems, your plan and this month's usage.",
                        "Use the links at the top to open the other pages. On a small screen, open them with the menu button.",
                        "Your picture at the top right opens your profile. Click your organization there to switch to another one or to create one. **Logout** is there too. The theme menu next to it changes the colours.",
                    ],
                },
                {
                    type: "image",
                    name: "dashboard",
                    alt: "The dashboard with cards for the organization, activity and runs per day",
                },
            ],
        },
        {
            title: "What each page is for",
            blocks: [
                {
                    type: "table",
                    head: ["Page", "Use it to"],
                    rows: [
                        ["[Workflows](/workflows)", "Create, edit, publish and run workflows."],
                        ["[Templates](/templates)", "Start from a ready-made workflow, or share your own."],
                        ["[AI Assistant](/assistant)", "Describe what you need and get a workflow drafted."],
                        ["[Monitoring](/monitoring)", "See what ran, what failed and why."],
                        ["[Integrations](/integrations)", "Connect Google Sheets, Gmail, Slack and other services."],
                        ["[AI Providers](/ai/providers)", "Add your key for OpenAI, Claude, Gemini or another provider."],
                        ["[AI Usage](/ai/usage)", "See AI calls, tokens and estimated cost."],
                        ["[Billing](/billing) and [Pricing](/pricing)", "See your plan and invoices, or choose another plan."],
                    ],
                },
                {
                    type: "note",
                    text: "You only see the pages that your role allows. See [Roles and permissions](/docs/roles).",
                },
            ],
        },
        {
            title: "A good order to start in",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Build [your first workflow](/docs/first-workflow). It needs no keys or connections.",
                        "[Add an AI provider key](/docs/ai-providers), then try an AI Model node.",
                        "[Connect a service](/docs/integrations), such as Discord or Google Sheets.",
                        "Let the workflow [start by itself](/docs/triggers).",
                    ],
                },
            ],
        },
    ],
};
