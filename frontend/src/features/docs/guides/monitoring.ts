import type { Guide } from "../types";

export const monitoring: Guide = {
    slug: "monitoring",
    title: "Monitoring and fixing problems",
    summary: "Follow your runs and find out why one failed.",
    sections: [
        {
            title: "See how your workflows are doing",
            blocks: [
                {
                    type: "text",
                    text: "[Monitoring](/monitoring) shows the last 7, 30 or 90 days: active runs, success rate, average duration, runs per day and open problems. **Recent runs** lists every run.",
                },
                { type: "image", name: "monitoring", alt: "The monitoring page with figures, chart and open problems" },
            ],
        },
        {
            title: "Look at one run",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Click **Show last failed run** on a problem, or **Live monitoring** on a run.",
                        "Under **Nodes**, find the node that failed and read its message.",
                        "Click **Show data** on a node to see what it received and returned.",
                        "Use **Timeline** to see the order and time of every step.",
                    ],
                },
                { type: "image", name: "run-result", alt: "A run with its nodes and timeline" },
                {
                    type: "table",
                    head: ["Node status", "Meaning"],
                    rows: [
                        ["**Succeeded**", "The node did its work."],
                        ["**Failed**", "Something went wrong. The message says what."],
                        ["**Skipped**", "The run took another branch. This is normal."],
                    ],
                },
            ],
        },
        {
            title: "Fix it and run again",
            blocks: [
                {
                    type: "steps",
                    items: [
                        "Correct the node in the builder.",
                        "Click **Publish**. Without this, the old version runs again.",
                        "Click **Run**, or **Run again** on the page of the run.",
                    ],
                },
            ],
        },
        {
            title: "Common problems",
            blocks: [
                {
                    type: "table",
                    head: ["What you see", "What to do"],
                    rows: [
                        ["**Run** can't be clicked", "Publish the workflow first."],
                        ["This node needs an outgoing connection", "Connect the named node to the next one. Every branch must end in an output."],
                        ["Both condition branches must be connected", "Connect the true and the false side."],
                        ["This node must be reachable from the trigger", "Connect the named node, or delete it."],
                        ["Mapping field is missing", "The data has no field with that name. Click **Show data** on the node before it and correct the path."],
                        ["Node requires a JSON array", "**Collection field** must point to a list."],
                        ["An AI node fails", "Check the key on [AI Providers](/ai/providers), and the credit in your provider account."],
                        ["An Integration node fails", "Check whether the connection needs reconnecting on [Integrations](/integrations)."],
                        ["HTTP destination is not permitted", "Ask the server administrator to approve the host."],
                        ["A schedule or webhook doesn't start", "Open **Triggers** and check that it is enabled for the newest version."],
                        ["A run stays queued", "Wait a minute. If nothing changes, tell the server administrator that the queue isn't running."],
                    ],
                },
            ],
        },
    ],
};
