import type { Guide } from "../types";

export const firstWorkflow: Guide = {
    slug: "first-workflow",
    title: "Your first workflow",
    summary: "Build, publish and run a small ticket sorter, step by step.",
    sections: [
        {
            title: "What you will build",
            blocks: [
                {
                    type: "text",
                    text: "The workflow takes a support ticket with a priority and a message. If the priority is high, it returns only the message. If not, it returns the ticket unchanged. You need no AI key or connection for this.",
                },
                {
                    type: "image",
                    name: "flow-done",
                    alt: "The finished ticket sorter: trigger, condition, transform and two outputs",
                },
            ],
        },
        {
            title: "1. Create the workflow",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Open [Workflows](/workflows) and click **Create Workflow**.",
                        "Enter `Ticket sorter` as the **Workflow name**. A description is optional.",
                        "Click **Create Workflow**, and then **Open Workflow Builder**.",
                    ],
                },
                {
                    type: "image",
                    name: "workflow-create",
                    alt: "The form with the workflow name and description filled in",
                },
            ],
        },
        {
            title: "2. Add the trigger",
            blocks: [
                {
                    type: "text",
                    text: "The builder has the **Node Library** on the left, the canvas in the middle and **Node Configuration** on the right. Your changes are saved by themselves.",
                },
                {
                    type: "note",
                    text: "On a phone or tablet there is only room for the canvas. Open the two panels with the buttons **Nodes** and **Settings** above it.",
                },
                {
                    type: "steps",
                    items: [
                        "Click **Trigger** in the Node Library. It appears on the canvas and its settings open on the right.",
                        "Set **Node Label** to `New ticket` and leave **Trigger type** on manual.",
                        "Click **Add field**. Name it `priority`, choose the type **Choice** and enter the choices `low, high`.",
                        "Click **Add field** again. Name it `message` and choose the type **Long text**.",
                    ],
                },
                {
                    type: "image",
                    name: "node-trigger",
                    alt: "The trigger settings with the input fields priority and message",
                },
            ],
        },
        {
            title: "3. Add the condition",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "With the trigger selected, click **Add next** above it and choose **Condition**. The two nodes are connected for you.",
                        "Set **Node Label** to `Is it urgent?`.",
                        "Set **Field path** to `priority`, keep the operator **equals**, and set **String value** to `high`.",
                    ],
                },
                {
                    type: "image",
                    name: "add-next",
                    alt: "The list of nodes that opens above the trigger after clicking Add next",
                },
                {
                    type: "image",
                    name: "node-condition",
                    alt: "The condition settings with the field path priority and the value high",
                },
            ],
        },
        {
            title: "4. Add both results",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "With the condition selected, click **Add next** and choose **Transform**. Set its label to `Keep the message` and **Transformation Expression** to `message`.",
                        "With the transform selected, click **Add next** and choose **Output**. Set its label to `Urgent ticket`.",
                        "Select the condition again, click **Add next** and choose **Output**. Set its label to `Normal ticket`.",
                        "Check that the condition reads: then Keep the message, else Normal ticket.",
                    ],
                },
                {
                    type: "note",
                    text: "You can also connect nodes by hand: drag from the dot on the right of one node to the dot on the left of another.",
                },
            ],
        },
        {
            title: "5. Publish and run it",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Click **Publish** at the top right. If something is missing, the message names the node to fix.",
                        "Click **Run**. The form shows the two fields you added.",
                        "Choose `high`, type a message and click **Start run**.",
                    ],
                },
                {
                    type: "image",
                    name: "run-dialog",
                    alt: "The run form with the priority high and a message",
                },
                {
                    type: "text",
                    text: "The run page opens and follows the run. **Result** shows your message, and **Normal ticket** is marked as skipped because the condition took the other way. Run it again with `low` to see the difference.",
                },
                {
                    type: "image",
                    name: "run-result",
                    alt: "The run page with the result, the state of each node and the timeline",
                },
            ],
        },
    ],
};
