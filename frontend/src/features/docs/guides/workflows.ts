import type { Guide } from "../types";

export const workflows: Guide = {
    slug: "workflows",
    title: "Working with workflows",
    summary: "Edit, publish, run, compare versions, and move workflows as files.",
    sections: [
        {
            title: "Find and open a workflow",
            blocks: [
                {
                    type: "text",
                    text: "[Workflows](/workflows) lists all workflows of your organization with their state. Click **Open workflow** for its page, or **Triggers** to set how it starts.",
                },
                { type: "image", name: "workflows", alt: "The list of workflows with their state" },
            ],
        },
        {
            title: "The page of a workflow",
            blocks: [
                { type: "image", name: "workflow-edit", alt: "The edit page with all buttons of a workflow" },
                {
                    type: "table",
                    head: ["Button", "What it does"],
                    rows: [
                        ["**Save Changes**", "Saves the name and description."],
                        ["**Publish Workflow**", "Makes a fixed version of the draft, which can then run."],
                        ["**Run**", "Starts the published version now."],
                        ["**Version History**", "Lists all published versions."],
                        ["**Triggers**", "Turns a schedule or webhook on or off."],
                        ["**Open Workflow Builder**", "Opens the canvas."],
                    ],
                },
            ],
        },
        {
            title: "Use the builder",
            blocks: [
                { type: "image", name: "builder", alt: "The empty builder with the node library and the toolbar" },
                {
                    type: "list",
                    items: [
                        "**Add a node:** click it in the Node Library, drag it onto the canvas, or select a node and click **Add next**.",
                        "**Change a node:** click it and edit its settings on the right. On a phone or tablet, open them with **Settings**, and the list of nodes with **Nodes**.",
                        "**Connect nodes:** drag from the dot on the right of one node to the dot on the left of the next.",
                        "**Copy or remove a node:** select it and use the icons above it.",
                        "**Remove a connection:** click the line, then **Delete Connection**.",
                        "**Undo a change:** use the arrows at the top.",
                    ],
                },
                {
                    type: "note",
                    text: "The builder saves by itself. Wait for **All changes saved** before you close the page, or click **Save**.",
                },
            ],
        },
        {
            title: "Publish your changes",
            blocks: [
                {
                    type: "text",
                    text: "Runs always use the latest published version. Changes to the draft have no effect until you click **Publish** again.",
                },
                {
                    type: "list",
                    items: [
                        "Publishing checks the whole workflow first: one trigger, at least one output, complete settings and valid connections.",
                        "If the check fails, nothing is published and the message names the node.",
                        "After you publish again, check [Triggers](/docs/triggers). A schedule or webhook may have to be enabled again.",
                    ],
                },
            ],
        },
        {
            title: "Run a workflow by hand",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Click **Run** on the workflow's page or in the builder.",
                        "Fill in the form. Every field is marked **Required** or **Optional**.",
                        "Click **Start run**. The run page opens and updates while the workflow runs.",
                    ],
                },
                {
                    type: "text",
                    text: "The form has the input fields of the trigger node. If the trigger has none, the form asks for what the next nodes need, such as the title of a GitHub issue, and names the node that uses it. A list or an object is entered as JSON in its own field.",
                },
                {
                    type: "text",
                    text: "To send data that the form has no field for, click **Enter JSON instead**:",
                },
                {
                    type: "code",
                    label: "Input data",
                    code: '{\n  "priority": "high",\n  "message": "The payment page shows an error."\n}',
                },
            ],
        },
        {
            title: "Look at older versions",
            blocks: [
                {
                    type: "text",
                    text: "**Version History** shows every published version with its date. The SHA-256 value is a fingerprint: two versions with the same value have the same content.",
                },
                { type: "image", name: "versions", alt: "The version history with one published version" },
            ],
        },
        {
            title: "Export and import a workflow",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "To export, open the workflow and click **Export JSON** under **Workflow import & export**.",
                        "To import, click **Import JSON** on the same page or on [Templates](/templates), and choose the file.",
                        "The import becomes a new draft. Open it in the builder, choose your own connections and publish it.",
                    ],
                },
                {
                    type: "warning",
                    text: "The file doesn't contain keys, connections or active triggers. It does contain your prompts and settings, so read it before you share it.",
                },
            ],
        },
    ],
};
