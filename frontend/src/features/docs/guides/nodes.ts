import type { Guide } from "../types";
import { nodeGuides } from "./nodeGuides";

export const nodes: Guide = {
    slug: "nodes",
    title: "All nodes explained",
    summary: "How data moves from node to node, and a page about each of the 13 nodes.",
    sections: [
        {
            title: "How data moves",
            blocks: [
                {
                    type: "text",
                    text: "Each node receives the result of the node before it. It does its work and passes its own result on. A **field path** points to one value in that data.",
                },
                {
                    type: "code",
                    label: "Example data",
                    code: '{\n  "priority": "high",\n  "customer": { "name": "Asha", "email": "asha@example.com" }\n}',
                },
                {
                    type: "table",
                    head: ["Field path", "Points to"],
                    rows: [
                        ["`priority`", "high"],
                        ["`customer.email`", "asha@example.com"],
                        ["`$`", "All of the data"],
                    ],
                },
            ],
        },
        {
            title: "Settings that every node has",
            blocks: [
                {
                    type: "list",
                    items: [
                        "**Node Label:** the name on the canvas, in error messages and on the run page. Give every node a clear one.",
                        "**Input mapping (JSON):** changes the data before the node uses it.",
                        "**Output mapping (JSON):** changes the result before the next node gets it.",
                    ],
                },
                {
                    type: "text",
                    text: "A mapping gives new names to values: the new name on the left, the field path on the right. Leave it empty to keep the data as it is. One mapping can have up to 16 fields. [Data mapping](/docs/data-mapping) explains both with examples.",
                },
                {
                    type: "code",
                    label: "Input mapping that keeps only two values",
                    code: '{\n  "email": "customer.email",\n  "level": "priority"\n}',
                },
            ],
        },
        {
            title: "Every node on its own page",
            blocks: [
                {
                    type: "text",
                    text: "Each page explains all settings, builds an example you can copy, shows what goes in and comes out, and lists common problems.",
                },
                {
                    type: "table",
                    head: ["Node", "What it does"],
                    rows: nodeGuides.map(({ slug, title, summary }) => [
                        `[${title}](/docs/${slug})`,
                        summary,
                    ]),
                },
            ],
        },
    ],
};
