import type { Block, Guide } from "../types";

const text = (value: string): Block => ({ type: "text", text: value });
const note = (value: string): Block => ({ type: "note", text: value });
const steps = (...items: string[]): Block => ({ type: "steps", items });
const list = (...items: string[]): Block => ({ type: "list", items });
const code = (label: string, value: string): Block => ({ type: "code", label, code: value });
const table = (head: string[], ...rows: string[][]): Block => ({ type: "table", head, rows });

const ORDER = `{
  "order_id": 1042,
  "note": "Please deliver before noon.",
  "customer": { "name": "Asha", "email": "asha@example.com" },
  "items": [
    { "name": "Desk lamp", "price": 40 },
    { "name": "Chair", "price": 110 }
  ]
}`;

export const dataMapping: Guide = {
    slug: "data-mapping",
    title: "Data mapping",
    summary: "Choose and rename the data that goes into a node and the result that comes out of it.",
    sections: [
        {
            title: "What it is for",
            blocks: [
                text("Every node receives the result of the node before it. Often the names don't fit: your form calls a value `message`, but Slack needs `text`. A mapping gives the values the right names, and leaves out what isn't needed."),
                text("Every node has two of them. You find both under **Data mapping** at the end of the node's settings:"),
                {
                    type: "settings",
                    name: "panel-mapping",
                    alt: "The Data mapping settings with an input mapping and an output mapping",
                    rows: [
                        ["**Input mapping (JSON)**", "Changes the data **before** the node uses it. The names on the left are those that this node needs."],
                        ["**Output mapping (JSON)**", "Changes the result **after** the node has finished. You choose the names on the left, and the next node uses them."],
                        ["**Both empty**", "The data stays as it is. Most nodes need no mapping."],
                    ],
                },
                text("The order is always the same:"),
                steps(
                    "The node receives the result of the node before it.",
                    "The **input mapping** picks and renames values.",
                    "The node does its work with them.",
                    "The **output mapping** picks and renames values of the result.",
                    "The next node receives that.",
                ),
            ],
        },
        {
            title: "How to write a mapping",
            blocks: [
                text("A mapping is a JSON object. On the left is the **new name**, on the right the **field path**, which says where the value is now."),
                code("Pattern", '{ "new_name": "field.path" }'),
                table(
                    ["Part", "Rules"],
                    ["New name", "Letters, numbers and `_`, up to 64 characters. It can't start with a number."],
                    ["Field path", "The exact name of the field, with a dot for a field inside another. Capital letters count. `$` means all of the data."],
                    ["Size", "Up to 16 fields and 4,096 characters in one mapping"],
                    ["Quotes", "Both sides need double quotes, also when the value is a number."],
                ),
                text("The next examples use this data:"),
                code("Example data", ORDER),
                table(
                    ["Field path", "Value"],
                    ["`order_id`", "1042"],
                    ["`customer`", "The whole customer, with name and email"],
                    ["`customer.email`", "asha@example.com"],
                    ["`items`", "The whole list"],
                    ["`items.0.name`", "Desk lamp. The first item of a list has the number 0."],
                    ["`items.1.price`", "110"],
                    ["`$`", "All of the data"],
                ),
                code("Mapping", '{\n  "number": "order_id",\n  "email": "customer.email",\n  "first_item": "items.0.name"\n}'),
                code("Result", '{\n  "number": 1042,\n  "email": "asha@example.com",\n  "first_item": "Desk lamp"\n}'),
                note("Only the fields you list remain. Here, `note` and the rest of the data are gone for this node and for those after it."),
            ],
        },
        {
            title: "Input mapping: examples",
            blocks: [
                text("**1. Rename a field.** Slack, Gmail and the other message actions need the field `text`, but the data calls it `note`."),
                code("Input mapping of the Integration node", '{ "text": "note" }'),
                code("What the action receives", '{ "text": "Please deliver before noon." }'),
                text("**2. Send the answer of an AI model.** With the response format **Text**, the answer has no field name. `$` takes all of it:"),
                code("Input mapping of the Integration node", '{ "text": "$" }'),
                text("The builder shows a red warning when this mapping is missing, with a button that fills it in."),
                text("**3. Fill several fields.** **Create issue** for GitHub needs a `title` and can use a `text`."),
                code("Input mapping of the Integration node", '{\n  "title": "items.0.name",\n  "text": "note"\n}'),
                text("**4. Send less data to an AI model.** This is cheaper, and keeps private data such as the email address away from the AI provider."),
                code("Input mapping of the AI Model node", '{\n  "note": "note",\n  "items": "items"\n}'),
                text("**5. Choose what an HTTP Request sends.** All methods except GET send the mapped data as JSON."),
                code("Input mapping of the HTTP Request node", '{\n  "order": "order_id",\n  "contact": "customer"\n}'),
                code("What the other system receives", '{\n  "order": 1042,\n  "contact": { "name": "Asha", "email": "asha@example.com" }\n}'),
                note("The other settings of the node use the new names. If you map `customer.email` to `email` in a Condition, its **Field path** must be `email`."),
            ],
        },
        {
            title: "Output mapping: examples",
            blocks: [
                text("**1. Give an AI answer a name.** Then every later node can use it as `summary`."),
                code("Output mapping of the AI Model node", '{ "summary": "$" }'),
                code("What the next node receives", '{ "summary": "Asha wants the order before noon." }'),
                text("**2. Keep only a part of a web answer.** An HTTP Request returns the `status` and the `body`."),
                code("Result of the HTTP Request", '{\n  "status": 200,\n  "body": { "item": "Desk lamp", "available": 12, "warehouse": "B4" }\n}'),
                code("Output mapping of the HTTP Request node", '{\n  "item": "body.item",\n  "stock": "body.available"\n}'),
                code("What the next node receives", '{ "item": "Desk lamp", "stock": 12 }'),
                text("**3. Take one value out of a list.** **Read records** for Airtable returns a list called `records`."),
                code("Output mapping of the Integration node", '{\n  "record_id": "records.0.id",\n  "customer": "records.0.fields.Name"\n}'),
                note("This fails if the list is empty, because there is no first item then."),
                text("**4. Rename the results of a Merge.** The branches come in under the IDs of their nodes. See the example on the [Merge](/docs/node-merge) page."),
            ],
        },
        {
            title: "Example: from a form to an email",
            blocks: [
                text("A customer writes a message, an AI model answers it, and Gmail sends the answer. Follow the data from node to node:"),
                table(
                    ["Node", "Mapping", "What it passes on"],
                    ["Trigger", "None", "`{ \"message\": \"Where is my order?\", \"phone\": \"555-0100\" }`"],
                    ["AI Model", "Input: `{ \"question\": \"message\" }`. The model doesn't see the phone number.", "`\"Your order is on its way.\"`"],
                    ["Integration: send an email", "Input: `{ \"text\": \"$\" }`", "`success` and details of the email"],
                    ["Output", "None", "The result of the run"],
                ),
                steps(
                    "Build the four nodes and connect them in this order.",
                    "Select the **AI Model** node and enter its **Input mapping (JSON)**.",
                    "Select the **Integration** node and enter its **Input mapping (JSON)**.",
                    "Publish and run it.",
                    "On the run page, click **Show data** on each node to see what went in and what came out.",
                ),
            ],
        },
        {
            title: "What a mapping can't do",
            blocks: [
                list(
                    "**Fixed values:** the right side is always a path. `{ \"country\": \"India\" }` looks for a field called `India`.",
                    "**Calculate or join texts:** let an [AI Model](/docs/node-ai) node write the text.",
                    "**Use data of an earlier node:** a node only sees the result of the node right before it. Connect the earlier node too, and bring both together with a [Merge](/docs/node-merge).",
                    "**Go through a list:** to take a value from every item, use a [Loop](/docs/node-loop).",
                    "**Read names with a space or a special character:** a path only takes letters, numbers, `_` and `-`. Map the object around it instead.",
                ),
            ],
        },
        {
            title: "Problems and solutions",
            blocks: [
                table(
                    ["What you see", "What to do"],
                    ["Mapping field is missing", "The data has no field at this path. Click **Show data** on the node before, and compare the spelling and the capital letters."],
                    ["Invalid input/output mapping", "Check the double quotes, commas and brackets. Also check that no new name has a space, a dot or a `-`."],
                    ["The text field is required", "The data has no `text`. Add an input mapping such as `{ \"text\": \"message\" }`, or `{ \"text\": \"$\" }` for an AI answer."],
                    ["A field is gone in a later node", "A mapping keeps only the fields it lists. Add the field to the mapping."],
                    ["Mapped node input exceeds 64 KiB", "Map fewer or smaller fields, not `$`."],
                    ["It worked, but fails after a Condition or Switch", "A field only exists in some runs. Check for it first with a [Condition](/docs/node-condition) and the operator `exists`."],
                ),
            ],
        },
    ],
};
