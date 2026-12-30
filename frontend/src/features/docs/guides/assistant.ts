import type { Guide } from "../types";

export const assistant: Guide = {
    slug: "ai-assistant",
    title: "AI Assistant",
    summary: "Describe what you need and get a drafted, reviewed or improved workflow.",
    sections: [
        {
            title: "What it can do",
            blocks: [
                {
                    type: "table",
                    head: ["Mode", "Result"],
                    rows: [
                        ["**Generate**", "A new workflow from your description."],
                        ["**Review**", "Comments on an existing workflow."],
                        ["**Optimize**", "An improved proposal for an existing workflow."],
                    ],
                },
                {
                    type: "note",
                    text: "It needs an AI provider key. [Add one](/docs/ai-providers) first. Every request counts towards your AI usage and cost.",
                },
            ],
        },
        {
            title: "Generate a workflow",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Open [AI Assistant](/assistant) and choose **Generate**.",
                        "Choose the **AI model** and your key under **Organization AI credential**.",
                        "Describe the workflow under **Describe your requirements**. Say what starts it, what it decides and what the result should be.",
                        "Tick the box to confirm that the text is sent to the AI provider. Never include passwords or keys.",
                        "Click **Generate AI proposal** and wait. The result appears by itself.",
                    ],
                },
                { type: "image", name: "assistant-form", alt: "The assistant with a filled-in description" },
                {
                    type: "code",
                    label: "A good description",
                    code: "When a support ticket arrives, check whether it is urgent.\nSummarize urgent tickets in two sentences.\nReturn other tickets unchanged.",
                },
            ],
        },
        {
            title: "Check the proposal and create a draft",
            blocks: [
                { type: "image", name: "assistant-result", alt: "The proposal with a preview, guidance and recommendations" },
                {
                    type: "steps",
                    items: [
                        "Look at the preview. Does it do what you meant? If not, change your description and generate again.",
                        "Read **Configuration guidance** and **Recommendations**.",
                        "Change the **Workflow name** if you like and click **Create workflow draft**.",
                    ],
                },
            ],
        },
        {
            title: "Finish the draft",
            blocks: [
                {
                    type: "text",
                    text: "The assistant plans the steps, but it doesn't choose keys, connections or addresses. You fill those in.",
                },
                {
                    type: "steps",
                    items: [
                        "Click **Open Workflow Builder** and click a node that has a warning.",
                        "Read the **Tip** in the yellow box and fill in the settings below it.",
                        "Click **Mark as configured**. Repeat this for every marked node.",
                        "Click **Publish**, and then run it once to test it.",
                    ],
                },
                { type: "image", name: "assistant-tip", alt: "A drafted node with its tip and the Mark as configured button" },
            ],
        },
        {
            title: "Review or optimize a workflow",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Choose **Review** or **Optimize** and select the workflow.",
                        "Say what matters to you, such as lower cost or fewer failures.",
                        "Continue as above. Your existing workflow isn't changed.",
                    ],
                },
            ],
        },
        {
            title: "Reuse your instructions",
            blocks: [
                {
                    type: "text",
                    text: "A **prompt preset** holds instructions you use often, such as naming rules. Create it under **Prompt presets** at the bottom of the page, and then choose it in the form. **Versions** shows its earlier texts, and **Archive** hides it.",
                },
                {
                    type: "text",
                    text: "**Generation history** lists earlier requests with their cost. Click **View** to open one again.",
                },
            ],
        },
    ],
};
