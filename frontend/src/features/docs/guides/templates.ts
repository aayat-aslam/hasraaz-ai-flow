import type { Guide } from "../types";

export const templates: Guide = {
    slug: "templates",
    title: "Templates",
    summary: "Install ready-made workflows, and make or share your own.",
    sections: [
        {
            title: "The three lists",
            blocks: [
                { type: "image", name: "templates", alt: "The Templates page with its three tabs" },
                {
                    type: "table",
                    head: ["Tab", "Shows"],
                    rows: [
                        ["**Marketplace**", "Templates that the server administrator approved for everyone."],
                        ["**My library**", "Templates that your organization made."],
                        ["**Shared with me**", "Templates that another organization shared with yours."],
                    ],
                },
            ],
        },
        {
            title: "Install a template",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Open [Templates](/templates) and find one with the search or the category list.",
                        "Click **View template**. Open **Review workflow definition** to see what is in it.",
                        "Enter a name for the new workflow and click **Install template**.",
                        "Open the new draft in the builder. Choose your own AI key and connections in the nodes that need them.",
                        "Publish it. Then you can run it.",
                    ],
                },
                { type: "image", name: "template-detail", alt: "An opened template with install, versions and sharing" },
                {
                    type: "note",
                    text: "Your workflow is a separate copy. Later changes to the template don't change it.",
                },
            ],
        },
        {
            title: "Make a template from your workflow",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Click **Create template**.",
                        "Choose the **Source workflow**. The template copies it as it is saved now, including changes you haven't published.",
                        "Enter a name and description and choose a category.",
                        "Check the workflow for private data, such as names or addresses in prompts. Then tick the box.",
                        "Click **Save template**. You find it under **My library**.",
                    ],
                },
                { type: "image", name: "template-create", alt: "The form to create a template" },
            ],
        },
        {
            title: "Update a template",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Change and save the workflow first.",
                        "Open the template in **My library** and click **Create new version**.",
                    ],
                },
                {
                    type: "text",
                    text: "**Version history** keeps all versions. Organizations you shared with still see the version you gave them, until you share the new one.",
                },
            ],
        },
        {
            title: "Share with another organization",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Ask someone there to open **Templates**, **Shared with me**, and to click **Copy ID**. They send you that organization ID.",
                        "Open your template in **My library** and choose the version to share.",
                        "Paste the ID into **Recipient's organization ID** and click **Share selected version**.",
                        "The template now appears in their **Shared with me** list.",
                    ],
                },
                { type: "image", name: "template-id", alt: "The organization ID with the Copy ID button" },
                {
                    type: "text",
                    text: "Click **Revoke** to end sharing. Workflows that they already installed stay with them. Only owners and admins can share.",
                },
            ],
        },
        {
            title: "Offer or remove a template",
            blocks: [
                {
                    type: "list",
                    items: [
                        "To have a template listed in the marketplace, ask the server administrator to review it.",
                        "**Remove from marketplace** takes it off that list. It stays in your library.",
                        "**Archive template** removes it from your library as well.",
                    ],
                },
            ],
        },
    ],
};
