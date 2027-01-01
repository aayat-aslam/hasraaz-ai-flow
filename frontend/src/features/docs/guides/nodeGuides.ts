import type { ImageName } from "../images";
import type { Block, Guide } from "../types";

const text = (value: string): Block => ({ type: "text", text: value });
const note = (value: string): Block => ({ type: "note", text: value });
const warning = (value: string): Block => ({ type: "warning", text: value });
const steps = (...items: string[]): Block => ({ type: "steps", items });
const list = (...items: string[]): Block => ({ type: "list", items });
const code = (label: string, value: string): Block => ({ type: "code", label, code: value });
const image = (name: ImageName, alt: string): Block => ({ type: "image", name, alt });

const settings = (name: ImageName, alt: string, ...rows: string[][]): Block => ({
    type: "settings",
    name,
    alt,
    rows,
});

const problems = (...rows: string[][]) => ({
    title: "Problems and solutions",
    blocks: [
        { type: "table", head: ["What you see", "What to do"], rows } satisfies Block,
    ],
});

const node = (slug: string, title: string, summary: string, sections: Guide["sections"]): Guide => ({
    slug: `node-${slug}`,
    title,
    summary,
    parent: "nodes",
    sections,
});

const LABEL = ["**Node Label**", "The name on the canvas, in messages and on the run page."];

const ORDERS = `{
  "orders": [
    { "number": 1041, "total": 40, "email": "ravi@example.com" },
    { "number": 1042, "total": 150, "email": "asha@example.com" },
    { "number": 1043, "total": 220, "email": "meera@example.com" }
  ]
}`;

/** One page for every node, in the order of the Node Library. */
export const nodeGuides: Guide[] = [
    node("trigger", "Trigger", "Starts the workflow and brings in its first data.", [
        {
            title: "When to use it",
            blocks: [
                text("Always. Every workflow has exactly one trigger, and it is the first node. It decides who or what starts the workflow and which data the other nodes can use."),
                image("flow-trigger", "A trigger connected to an output"),
            ],
        },
        {
            title: "Settings",
            blocks: [
                settings(
                    "panel-trigger",
                    "Trigger settings with six input fields",
                    LABEL,
                    ["**Trigger type**", "**manual**: someone clicks **Run**. **schedule**: at fixed times. **webhook**: another system sends a request."],
                    ["**Input fields**", "Only for manual. The form people fill in. You can add up to 20 fields."],
                    ["**Cron expression**", "Only for schedule. When to run, in UTC. See [Start workflows automatically](/docs/triggers)."],
                ),
            ],
        },
        {
            title: "The types of input fields",
            blocks: [
                {
                    type: "table",
                    head: ["Type", "Use it for"],
                    rows: [
                        ["Short text, Long text", "One line, or several lines such as a message"],
                        ["Number", "Amounts you want to compare, such as a total"],
                        ["Yes / No", "A checkbox. The value is `true` or `false`."],
                        ["Choice", "A list to choose from. Enter the choices with commas between them."],
                        ["Date, Email, Link", "Text that the form checks before the run starts"],
                        ["Image", "A picture, for example for an AI model to look at"],
                        ["Text file", "A file of up to 50 KB. The workflow gets its text."],
                    ],
                },
                note("The name of a field may contain letters, numbers, `_` and `-`. Other nodes use exactly this name, so write `customer_name`, not `Customer name`."),
                text("Without input fields, the form asks for what the next nodes need. Add your own fields to choose their types and which ones are required."),
            ],
        },
        {
            title: "Example: a form for new orders",
            blocks: [
                steps(
                    "Add a **Trigger** and leave its type on **manual**.",
                    "Click **Add field** for each value: `customer_name`, `email`, `delivery`, `order_date`, `quantity` and `notes`.",
                    "Choose a type for each. For `delivery`, choose **Choice** and enter `standard, express`.",
                    "Keep **Required** ticked for fields that must be filled in.",
                    "Connect an **Output**, publish, and click **Run**. This form opens:",
                ),
                image("run-form", "The run form made from the six input fields"),
                text("The next node receives all values under the names you chose:"),
                image("run-trigger", "The data that the trigger passed on"),
            ],
        },
        {
            title: "What it passes on",
            blocks: [
                list(
                    "**manual:** the values of the form, or the JSON that was entered.",
                    "**webhook:** the JSON that the other system sent.",
                    "**schedule:** one field, `scheduled_at`, with the time of the run.",
                ),
            ],
        },
        problems(
            ["Exactly one trigger is required", "Delete the second trigger, or add one if there is none."],
            ["Give every input field a name", "Fill in the empty name, or remove the field."],
            ["Two input fields have the same name", "Rename one of them."],
        ),
    ]),

    node("ai", "AI Model", "Sends your instructions and the data to an AI model, and returns its answer.", [
        {
            title: "When to use it",
            blocks: [
                text("Use it for work that needs understanding of language: summarize, sort, translate, write a reply, or pick facts out of a text. For exact checks, such as whether a total is above 100, use a [Condition](/docs/node-condition). It is faster and free."),
                note("You need a provider key first. See [AI providers and usage](/docs/ai-providers)."),
                image("flow-ai", "A trigger, an AI node and an output"),
            ],
        },
        {
            title: "Settings",
            blocks: [
                settings(
                    "panel-ai",
                    "AI Model settings with a structured answer",
                    LABEL,
                    ["**Provider**", "The AI service to use, such as OpenAI, Anthropic Claude or Mistral AI."],
                    ["**API Connection**", "Your saved key for this provider."],
                    ["**AI Model**", "Smaller models are cheaper and faster. Larger ones handle harder tasks."],
                    ["**Prompt**", "Your instructions. The data of the node before is added by itself, so you don't have to paste it."],
                    ["**Maximum Output Tokens**", "Optional limit for the length of the answer. 100 tokens are about 75 English words."],
                    ["**Response Format**", "**Text** for one text, or **Structured JSON** for separate values."],
                    ["**Voice ID**", "Only for ElevenLabs, instead of the prompt and the answer settings. Copy it from your voices in ElevenLabs."],
                    ["**JSON Fields**", "Only for Structured JSON: 1 to 12 names, each with the type `string`, `number`, `integer` or `boolean`."],
                ),
            ],
        },
        {
            title: "Turn text into speech",
            blocks: [
                steps(
                    "Connect a node that returns a text, such as another **AI Model** node.",
                    "Add an **AI Model** node and choose **ElevenLabs**, your connection and a model.",
                    "Paste the **Voice ID**. The node reads the text it gets aloud, up to 5,000 characters.",
                ),
                text("If the node before returns several fields, map the one to read to the name `text`. After the run, play or download the MP3 file under **Result** on the run's page. Audio files are kept for 7 days."),
            ],
        },
        {
            title: "Example: sort a customer message",
            blocks: [
                steps(
                    "Add a trigger with the input field `message` (**Long text**).",
                    "Add an **AI Model** node. Choose the provider, connection and model.",
                    "Enter the prompt below.",
                    "Set **Response Format** to **Structured JSON** and enter the fields below.",
                    "Connect an **Output**, publish and run it.",
                ),
                code("Prompt", "You sort messages from customers. Decide which category fits best:\nbilling, delivery or other. Also decide whether the message is urgent,\nand summarize it in one sentence."),
                code("JSON Fields", '{\n  "category": "string",\n  "urgent": "boolean",\n  "summary": "string"\n}'),
                text("Later nodes can now use `category`, `urgent` and `summary` as field paths. The words of an answer differ from run to run."),
                image("run-ai", "An example answer with category, urgent and summary"),
            ],
        },
        {
            title: "What it passes on",
            blocks: [
                list(
                    "**Structured JSON:** an object with exactly the fields you listed.",
                    "**Text:** the plain text itself, without a field name.",
                ),
                text("If the next node needs a name for a plain text, such as `text` for a Slack message, add this **Input mapping** there:"),
                code("Input mapping of the next node", '{ "text": "$" }'),
                text("The builder shows a red warning on an integration node that needs this. Select the node and click **Fill in the input mapping**. If the action needs several fields, such as a title and a text, use **Structured JSON** instead."),
            ],
        },
        {
            title: "Write a good prompt",
            blocks: [
                list(
                    "Say what the task is, and what the answer should look like.",
                    "List the allowed answers if there are only a few, such as billing, delivery or other.",
                    "Give a length, such as one sentence or at most 50 words.",
                    "Say what to do when something is missing, such as: write unknown.",
                ),
            ],
        },
        problems(
            ["The AI provider rejected the API key", "Replace the key with **Rotate Key** on [AI Providers](/ai/providers)."],
            ["The answer was cut off at the output token limit", "Raise **Maximum Output Tokens**, or ask for a shorter answer."],
            ["The prompt and input are too large", "Send less data. Use an input mapping to keep only the fields the model needs."],
            ["Enter the fields the JSON answer should have", "Fill in **JSON Fields**, or change the format to **Text**."],
        ),
    ]),

    node("condition", "Condition", "Checks the data and continues on the true or the false side.", [
        {
            title: "When to use it",
            blocks: [
                text("Use it when there are two ways to go on: urgent or not, paid or not, large order or small. For three or more ways, use a [Switch](/docs/node-switch)."),
                image("flow-condition", "A condition with a true and a false side"),
            ],
        },
        {
            title: "Settings",
            blocks: [
                settings(
                    "panel-condition",
                    "Condition settings with two rules",
                    LABEL,
                    ["**Condition mode**", "**all**: every rule must match. **any**: one is enough."],
                    ["**Rules (JSON)**", "For several checks, up to 10. If you use it, the fields below are hidden."],
                    ["**Field path**", "The value to check, such as `priority` or `customer.country`."],
                    ["**Operator**", "How to compare. See the next table."],
                    ["**String value**", "What to compare with. Numbers work here too."],
                    ["**Typed JSON value (optional)**", "Only when the type matters: `true`, `100` or `\"100\"`. It is used instead of the string value."],
                ),
            ],
        },
        {
            title: "The operators",
            blocks: [
                {
                    type: "table",
                    head: ["Operator", "True when the value"],
                    rows: [
                        ["`equals`, `not_equals`", "is, or isn't, the same. Capital letters count."],
                        ["`contains`", "is a text that contains this text, or a list that contains this item"],
                        ["`exists`, `not_exists`", "is in the data, or isn't"],
                        ["`gt`, `gte`", "is a number greater than this, or at least this"],
                        ["`lt`, `lte`", "is a number less than this, or at most this"],
                    ],
                },
                note("If the field isn't in the data, every check except `not_exists` is false."),
                text("The field path `$` means the whole input. After a trigger that is a group of fields, so comparing it with a **String value** is always false. The builder then shows a red warning. Enter the name of the field instead, such as `text`."),
            ],
        },
        {
            title: "Example: free shipping",
            blocks: [
                text("Orders of at least 100 from India are shipped for free."),
                steps(
                    "Add a trigger with the input fields `total` (**Number**) and `country` (**Short text**).",
                    "Add a **Condition**, keep the mode on **all** and enter the rules below.",
                    "Click **Add next** and add an **Output** named `Free shipping`. It is connected to the true side.",
                    "Select the condition again and add an **Output** named `Paid shipping`. It is connected to the false side.",
                    "Publish it and run it with the total 150 and the country India.",
                ),
                code("Rules (JSON)", '[\n  { "field": "total", "operator": "gte", "value": 100 },\n  { "field": "country", "operator": "equals", "value": "India" }\n]'),
                image("run-condition", "The run page shows each rule and which side was taken"),
                text("The run page shows every rule and which way the run went. The other side is marked as skipped."),
            ],
        },
        {
            title: "What it passes on",
            blocks: [text("The data it received, unchanged. Both sides get the same data, but only one of them runs.")],
        },
        problems(
            ["Both condition branches must be connected", "Connect the true and the false side. If nothing should happen on one side, connect an **Output**."],
            ["Enter a number to compare with", "`gt`, `gte`, `lt` and `lte` only work with numbers."],
            ["A comparison with a number is always false", "The value in the data is text. Use the type **Number** for the input field."],
            ["Invalid conditional rule", "Check the JSON for a missing quote, comma or bracket."],
        ),
    ]),

    node("transform", "Transform", "Picks one value from the data and passes only that on.", [
        {
            title: "When to use it",
            blocks: [
                text("Use it when the next node needs only one value, such as the message of a ticket or the name of a customer."),
                image("flow-transform", "A trigger, a transform and an output"),
            ],
        },
        {
            title: "Settings",
            blocks: [
                settings(
                    "panel-transform",
                    "Transform settings with the expression message",
                    LABEL,
                    ["**Transformation Expression**", "Required. The field path of the value, such as `message` or `customer.name`. `$` passes on everything."],
                ),
                note("It takes a field path, not a formula. It can't calculate or join texts."),
            ],
        },
        {
            title: "Example: keep only the message",
            blocks: [
                steps(
                    "Add a trigger with the input fields `order_number` and `message`.",
                    "Add a **Transform** and enter `message` as **Transformation Expression**.",
                    "Connect an **Output**, publish and run it.",
                ),
                image("run-transform", "Two fields go in and only the message comes out"),
            ],
        },
        {
            title: "Keep or rename several values",
            blocks: [
                text("Set the expression to `$` and use an **Output mapping**. The new names are on the left, the field paths on the right:"),
                code("Output mapping", '{\n  "order": "order_number",\n  "text": "message"\n}'),
            ],
        },
        problems(
            ["The field was not found in the node's input", "Check the spelling, including capital letters. Click **Show data** on the run page to see what the node received."],
            ["To reach an item of a list", "Use its position, starting at 0: `orders.0.email` is the email of the first order."],
        ),
    ]),

    node("output", "Output", "Ends a branch and sets the result of the run.", [
        {
            title: "When to use it",
            blocks: [
                text("At the end of every branch. A workflow needs at least one output. With a condition or a switch, you usually have one for each way."),
                image("flow-output", "A trigger connected to an output that returns the email"),
            ],
        },
        {
            title: "Settings",
            blocks: [
                settings(
                    "panel-output",
                    "Output settings with the field email",
                    LABEL,
                    ["**Output Field**", "Optional. The field path of the value to return. Leave it empty to return everything the node receives."],
                ),
            ],
        },
        {
            title: "Example: return only the email",
            blocks: [
                steps(
                    "Add a trigger with the input fields `order_number` and `email`.",
                    "Add an **Output** and enter `email` as **Output Field**.",
                    "Publish it and run it.",
                ),
                image("run-output", "Two fields go in and only the email is returned"),
                text("The result is also shown under **Result** at the top of the run page. If a workflow is used as a [Sub-workflow](/docs/node-subworkflow), this is what the other workflow receives."),
            ],
        },
        problems(
            ["At least one output is required", "Add an output and connect it."],
            ["The field was not found in the node's input", "Correct the path, or leave **Output Field** empty."],
        ),
    ]),

    node("http", "HTTP Request", "Calls another system over the internet and returns its answer.", [
        {
            title: "When to use it",
            blocks: [
                text("Use it for systems that have a web address for programs (an API) and need no key. If the system needs a key or password, use an [Integration](/docs/node-integration) node with an HTTP API connection, which keeps the secret safe."),
                image("flow-http", "A trigger, an HTTP request and an output"),
            ],
        },
        {
            title: "Settings",
            blocks: [
                settings(
                    "panel-http",
                    "HTTP Request settings with both mappings",
                    LABEL,
                    ["**HTTP method**", "**GET** reads data. **POST** sends new data. **PUT** and **PATCH** change data. **DELETE** removes it."],
                    ["**HTTPS destination**", "The full address, starting with `https://`. The server administrator must have approved its host."],
                    ["**Input mapping (JSON)**", "Chooses what is sent. All methods except GET send it as JSON."],
                    ["**Output mapping (JSON)**", "Chooses what to keep from the answer."],
                ),
                warning("Never put a password or key in the address. It would be visible to everyone who can see the workflow."),
            ],
        },
        {
            title: "Example: look up the stock",
            blocks: [
                text("The address here is made up. Use one of your own systems, after the server administrator has approved its host."),
                steps(
                    "Add a trigger with the input fields `order_id` and `quantity`.",
                    "Add an **HTTP Request**. Choose **POST** and enter the address.",
                    "Enter the input mapping, so only the order is sent.",
                    "Enter the output mapping, so the answer gets the name `stock`.",
                    "Connect an **Output**, publish and run it.",
                ),
                code("Input mapping", '{ "order": "order_id" }'),
                code("What the other system receives", '{ "order": "1042" }'),
                code("Output mapping", '{ "stock": "body" }'),
            ],
        },
        {
            title: "What it passes on",
            blocks: [
                text("An object with the `status` and the `body` of the answer. The body must be JSON or empty."),
                code("Example result without an output mapping", '{\n  "status": 200,\n  "body": { "item": "Desk lamp", "available": 12 }\n}'),
                text("In the next node, `body.available` points to 12."),
            ],
        },
        problems(
            ["HTTP destination is not permitted", "Ask the server administrator to approve the host. Also check that the address starts with `https://`."],
            ["External HTTP request returned status 404", "The address is wrong, or the item doesn't exist there."],
            ["External HTTP request returned status 401 or 403", "The system needs a key. Use an HTTP API connection instead."],
            ["The request takes too long", "The other system has 15 seconds to answer."],
        ),
    ]),

    node("switch", "Switch", "Sends the data one of several ways, depending on a value.", [
        {
            title: "When to use it",
            blocks: [
                text("Use it when one value decides between three or more ways, such as a department, a category or a language."),
                image("flow-switch", "A switch with the cases sales, support and default"),
            ],
        },
        {
            title: "Settings",
            blocks: [
                settings(
                    "panel-switch",
                    "Switch settings with two cases",
                    LABEL,
                    ["**Switch field**", "The field path of the value that decides, such as `department`."],
                    ["**Switch cases (JSON)**", "1 to 8 cases. `id` is the name shown on the node, `value` is what the field must be."],
                ),
                note("An `id` may contain letters, numbers, `_` and `-`, up to 32 characters. Every `id` and every `value` may be used only once."),
            ],
        },
        {
            title: "Example: send requests to the right team",
            blocks: [
                steps(
                    "Add a trigger with the input fields `department` (**Choice**: `sales, support, other`) and `message`.",
                    "Add a **Switch**. Enter `department` as **Switch field** and the cases below.",
                    "Add three outputs. Connect one to **sales**, one to **support** and one to **Default**.",
                    "Publish it and run it with the department support.",
                ),
                code("Switch cases (JSON)", '[\n  { "id": "sales", "value": "sales" },\n  { "id": "support", "value": "support" }\n]'),
                image("run-switch", "The switch chose the way for support"),
            ],
        },
        {
            title: "What it passes on",
            blocks: [
                text("The data it received, unchanged. Only one way runs. If no case matches, or the field is missing, it is **Default**."),
            ],
        },
        problems(
            ["All switch branches must be connected", "Connect every case and **Default**."],
            ["It always takes Default", "The value must match exactly: `Sales` isn't `sales`, and the number `1` isn't the text `\"1\"`."],
            ["Duplicate switch case", "Two cases have the same `id` or `value`. Change one."],
        ),
    ]),

    node("loop", "Loop", "Takes one value from every item of a list and returns them as a new list.", [
        {
            title: "When to use it",
            blocks: [
                text("Use it to get, for example, all email addresses from a list of orders."),
                image("flow-loop", "A trigger, a loop and an output"),
                warning("It doesn't run the next nodes once for every item. They run once and receive the whole new list."),
            ],
        },
        {
            title: "Settings",
            blocks: [
                settings(
                    "panel-loop",
                    "Loop settings for the emails of all orders",
                    LABEL,
                    ["**Collection field**", "The field path of the list, such as `orders`. Use `$` if the data itself is the list."],
                    ["**Item field**", "The value to take from each item, such as `email`. `$` takes the whole item."],
                    ["**Maximum items**", "1 to 100. If the list is longer, the node fails, so nothing is left out unnoticed."],
                ),
            ],
        },
        {
            title: "Example: collect all emails",
            blocks: [
                steps(
                    "Add a trigger without input fields, and a **Loop**.",
                    "Enter `orders` as **Collection field** and `email` as **Item field**.",
                    "Connect an **Output** and publish.",
                    "Click **Run**, choose **Enter JSON instead** if a form is shown, and enter the data below.",
                ),
                code("Input data", ORDERS),
                image("run-loop", "Three orders go in and a list of three emails comes out"),
            ],
        },
        problems(
            ["Node requires a JSON array", "**Collection field** doesn't point to a list. Check the path."],
            ["Loop item field is missing", "At least one item doesn't have this field. Remove those items first with a [Filter](/docs/node-filter) and the operator `exists`."],
            ["Collection exceeds the configured limit", "Raise **Maximum items** up to 100, or send fewer items."],
        ),
    ]),

    node("merge", "Merge", "Brings several branches back together.", [
        {
            title: "When to use it",
            blocks: [
                text("Use it when a workflow splits into branches and one later node needs the results of all of them."),
                image("flow-merge", "Two branches that meet in a merge node"),
            ],
        },
        {
            title: "Settings",
            blocks: [
                settings(
                    "panel-merge",
                    "Merge settings with an output mapping",
                    LABEL,
                    ["**Output mapping (JSON)**", "Recommended. Gives the result of each branch a readable name."],
                ),
                text("There is nothing else to set. Connect every branch to the merge node. It waits until all of them are finished."),
            ],
        },
        {
            title: "Example: customer and item",
            blocks: [
                steps(
                    "Add a trigger with the input fields `customer` and `item`.",
                    "Select the trigger and add a **Transform** with the expression `customer`. Select the trigger again and add one with the expression `item`.",
                    "Add a **Merge** and connect both transforms to it. Connect an **Output** and publish.",
                    "Run it once and click **Show data** on the merge node. Under **Input** you see the two results. Each name is the ID of the node it came from.",
                    "Copy both IDs into the **Output mapping**, as below. Publish and run it again.",
                ),
                code("Output mapping", '{\n  "customer": "a1c3ccec-52b4-4c1e-9d3a-7f0e6b2c1044",\n  "item": "a1c3ddfd-52b4-4c1e-9d3a-7f0e6b2c1045"\n}'),
                image("run-merge", "The input with node IDs, and the result with readable names"),
                note("Your IDs are different ones. They stay the same as long as you don't delete the node."),
            ],
        },
        {
            title: "After a condition or switch",
            blocks: [
                text("Only one way runs there, so the merge node receives only that result. Don't use an output mapping in this case, because the ID of the skipped branch is missing and the node would fail."),
            ],
        },
        problems(
            ["Mapping field is missing", "The ID in the mapping is wrong, or that branch was skipped."],
        ),
    ]),

    node("filter", "Filter", "Keeps the items of a list that match your rules.", [
        {
            title: "When to use it",
            blocks: [
                text("Use it to work with only a part of a list: large orders, open tickets, customers with an email address."),
                image("flow-filter", "A trigger, a filter and an output"),
            ],
        },
        {
            title: "Settings",
            blocks: [
                settings(
                    "panel-filter",
                    "Filter settings that keep large orders",
                    LABEL,
                    ["**Collection field**", "The field path of the list, such as `orders`. Use `$` if the data itself is the list."],
                    ["**Maximum items**", "1 to 100. If the list is longer, the node fails."],
                    ["**Condition mode**", "**all**: an item must match every rule. **any**: one is enough."],
                    ["**Rules (JSON)**", "1 to 10 rules, with the same operators as in a [Condition](/docs/node-condition)."],
                ),
                note("The field in a rule starts at the item. Write `total`, not `orders.total`."),
            ],
        },
        {
            title: "Example: only large orders",
            blocks: [
                steps(
                    "Add a trigger without input fields, and a **Filter**.",
                    "Enter `orders` as **Collection field** and the rule below.",
                    "Connect an **Output** and publish.",
                    "Click **Run**, choose **Enter JSON instead** if a form is shown, and enter the data below.",
                ),
                code("Rules (JSON)", '[\n  { "field": "total", "operator": "gte", "value": 100 }\n]'),
                code("Input data", ORDERS),
                image("run-filter", "Three orders go in and the two large ones come out"),
            ],
        },
        {
            title: "What it passes on",
            blocks: [text("A list of the matching items, in the same order. If none match, the list is empty and the run goes on.")],
        },
        problems(
            ["Node requires a JSON array", "**Collection field** doesn't point to a list. Check the path."],
            ["The result is always empty", "Check that the field starts at the item, and that numbers in the rule have no quotes."],
            ["Collection exceeds the configured limit", "Raise **Maximum items** up to 100, or send fewer items."],
        ),
    ]),

    node("delay", "Delay", "Waits for a while and then goes on.", [
        {
            title: "When to use it",
            blocks: [
                text("Use it to give another system time to finish, or to send a message a little later."),
                image("flow-delay", "A trigger, a delay and an output"),
            ],
        },
        {
            title: "Settings",
            blocks: [
                settings(
                    "panel-delay",
                    "Delay settings with 60 seconds",
                    LABEL,
                    ["**Delay in seconds**", "1 to 3600. That is one second to one hour."],
                ),
                {
                    type: "table",
                    head: ["To wait", "Enter"],
                    rows: [
                        ["1 minute", "`60`"],
                        ["10 minutes", "`600`"],
                        ["1 hour", "`3600`"],
                    ],
                },
            ],
        },
        {
            title: "Example: wait one minute",
            blocks: [
                steps(
                    "Add a trigger with the input field `order_number`.",
                    "Add a **Delay** and enter `60`.",
                    "Connect an **Output**, publish and run it.",
                    "Stay on the run page, or close it. The run goes on by itself after about a minute.",
                ),
                text("The data is passed on unchanged."),
                note("To wait longer than an hour or run at a fixed time, use a [schedule](/docs/triggers) instead."),
            ],
        },
    ]),

    node("integration", "Integration", "Uses a connected service, such as Slack, Gmail or Google Sheets.", [
        {
            title: "When to use it",
            blocks: [
                text("Use it to send a message or email, to post on a social network, to read and add rows in a spreadsheet, or to create a page, issue, card, event or contact in another app. Connect the service first; see [Integrations](/docs/integrations)."),
                image("flow-connector", "A trigger, a Slack message and an output"),
            ],
        },
        {
            title: "Settings",
            blocks: [
                settings(
                    "panel-connector",
                    "Integration settings for a Slack message",
                    LABEL,
                    ["**Connector action**", "What to do, such as **Send channel message**."],
                    ["**Connection**", "Which saved connection to use. **Manage connections** opens the list."],
                    ["**Action parameters (JSON)**", "Where to send or read. **Insert example parameters** fills in the right names for the action."],
                    ["**Input mapping (JSON)**", "Gives the data the names that the action expects. See [Data mapping](/docs/data-mapping)."],
                ),
            ],
        },
        {
            title: "What each action needs",
            blocks: [
                {
                    type: "table",
                    head: ["Service and action", "Parameters", "Data it needs"],
                    rows: [
                        ["Google Sheets: read rows", "`spreadsheet_id`, `range`", "None"],
                        ["Google Sheets: add rows", "`spreadsheet_id`, `range`", "`rows`: a list of rows"],
                        ["Gmail: send an email", "`from`, `to`, `subject`", "`text`"],
                        ["Slack: send a message", "`channel_id`", "`text`"],
                        ["Microsoft Teams: send a message", "`team_id`, `channel_id`", "`text`"],
                        ["Discord: send a message", "None", "`text`"],
                        ["Telegram: send a message", "`chat_id`", "`text`"],
                        ["WhatsApp: send a message", "`to`", "`text`"],
                        ["WhatsApp: send a template", "`to`, `template`, `language`", "`values` for its placeholders"],
                        ["Facebook: post on a Page", "None", "`text`, and `link` if you like"],
                        ["Instagram: post a picture", "None", "`image_url`, and `text` if you like"],
                        ["X: post", "None", "`text`"],
                        ["LinkedIn: post", "None, or `organization_id` for a company", "`text`"],
                        ["Twilio: send an SMS", "`from`, `to`", "`text`"],
                        ["Google Drive: create a file", "`type`: `document` or `text`", "`title`, `text`"],
                        ["Google Calendar: create an event", "`time_zone`", "`title`, `start`, `end`, and `text` if you like"],
                        ["Jira: create an issue", "`project`, `issue_type`", "`title`, and `text` if you like"],
                        ["Notion: create a page", "`parent_page_id`", "`title`, and `text` if you like"],
                        ["GitHub: create an issue", "`repository`", "`title`, and `text` if you like"],
                        ["Airtable: read records", "`base_id`, `table`, and `max_records` if you like", "None"],
                        ["Airtable: add a record", "`base_id`, `table`", "`fields`: a value for each column"],
                        ["HubSpot: create a contact", "None", "`email`, and `firstname`, `lastname`, `phone`, `company` if you like"],
                        ["Trello: create a card", "`list_id`", "`title`, and `text` if you like"],
                        ["Figma: comment on a file", "`file_key`", "`text`"],
                        ["Canva: create a design", "`type`", "`title`"],
                        ["AutoCAD: convert a drawing to PDF", "None", "`drawing_url`, `result_url`"],
                        ["AutoCAD: check a conversion", "None", "`id`"],
                        ["Salesforce: create a lead", "None", "`lastname`, `company`, and `firstname`, `email`, `phone`, `text` if you like"],
                        ["Zendesk: create a ticket", "None", "`title`, `text`, and `email`, `name` if you like"],
                        ["Zoho Cliq: send a message", "`channel`", "`text`"],
                        ["Zoho Projects: create a task", "`portal_id`, `project_id`, and `tasklist_id` if you like", "`title`, and `text` if you like"],
                        ["Power BI: add rows", "`dataset_id`, `table`, and `workspace_id` if you like", "`rows`: a list with named values"],
                        ["Power BI: refresh a dataset", "`dataset_id`, and `workspace_id` if you like", "None"],
                        ["QuickBooks: create a customer", "None", "`name`, and `email`, `phone` if you like"],
                        ["QuickBooks: create an invoice", "`item_id`", "`customer_id`, `amount`, and `text` if you like"],
                        ["SAP: read records", "`service`, `entity`, and `fields`, `max_records` if you like", "None"],
                        ["TallyPrime: create a ledger", "`group`", "`name`, and `email` if you like"],
                        ["TallyPrime: create a voucher", "`voucher_type`", "`date`, `debit_ledger`, `credit_ledger`, `amount`, and `text` if you like"],
                        ["HTTP API: send a request", "None", "Anything"],
                    ],
                },
                text("[Integrations](/docs/integrations) has a ready example of the parameters for each service."),
            ],
        },
        {
            title: "Example: tell the team in Slack",
            blocks: [
                steps(
                    "Add a trigger with the input fields `order_number` and `message`.",
                    "Add an **Integration** node. Choose the Slack action **Send channel message** and your connection.",
                    "Enter the parameters below with the ID of your own channel. In Slack, you find it at the bottom of the channel's details.",
                    "Enter the input mapping, because the action sends the field `text` and your data calls it `message`.",
                    "Connect an **Output**, publish and run it.",
                ),
                code("Action parameters (JSON)", '{ "channel_id": "C0123456789" }'),
                code("Input mapping", '{ "text": "message" }'),
                warning("Every run really sends the message. Use a test channel until the workflow is ready."),
            ],
        },
        {
            title: "What it passes on",
            blocks: [
                list(
                    "**Reading rows:** `range` and `rows`, a list with one list of values for each row.",
                    "**Adding rows:** `updated_rows` and `updated_range`.",
                    "**Reading Airtable records:** `records`, a list with the `id` and `fields` of each one.",
                    "**Reading SAP records:** `records`, a list with the values of each one.",
                    "**Converting a drawing:** the `id` and `status` of the conversion, not the PDF itself.",
                    "**Everything that is created:** `success` and usually the `id` (for GitHub the `number`, for Jira the `key`). Many also have a `url`, and a QuickBooks invoice has a `number`.",
                    "**Messages and emails:** `success` and details of the message, but not its text.",
                ),
                note("If you need the original data after this node, connect the next node to the one before it as well, and bring both together with a [Merge](/docs/node-merge)."),
            ],
        },
        problems(
            ["Slack rejected the message: invalid_auth", "The sign-in no longer works. Reconnect Slack on [Integrations](/integrations)."],
            ["Slack rejected the message: not_in_channel", "Invite the app to the channel in Slack."],
            ["A service returned status 401 or 403", "The token is wrong, has expired or lacks a permission. Disconnect it on [Integrations](/integrations), connect it again with a new token and choose the new connection in the node."],
            ["A service returned status 404", "Check the IDs in the parameters, and that the token has access to that page, repository or base."],
            ["The connection isn't in the list", "Choose the action first. Only connections of that service are shown."],
            ["The text field is required", "The node before passes on data without the name `text`. If it is an AI answer, use the input mapping `{ \"text\": \"$\" }`."],
            ["Mapping field is missing", "The data has no field with that name. Click **Show data** on the node before."],
        ),
    ]),

    node("subworkflow", "Sub-workflow", "Runs another published workflow as one step.", [
        {
            title: "When to use it",
            blocks: [
                text("Use it when several workflows need the same steps. Build those steps once and use them everywhere."),
                image("flow-subworkflow", "A trigger, a sub-workflow and an output"),
            ],
        },
        {
            title: "Settings",
            blocks: [
                settings(
                    "panel-subworkflow",
                    "Sub-workflow settings with a selected version",
                    LABEL,
                    ["**Published workflow version**", "The workflow to run. It must be published, with a **manual** trigger and exactly one output."],
                ),
            ],
        },
        {
            title: "Example: reuse a workflow",
            blocks: [
                steps(
                    "Build and publish the workflow of the [Transform](/docs/node-transform) example. It returns only the message of an order.",
                    "Create a second workflow, with a trigger that has the same input fields: `order_number` and `message`.",
                    "Add a **Sub-workflow** node and select the first workflow.",
                    "Connect an **Output**, publish and run it.",
                ),
                image("run-subworkflow", "The steps of the sub-workflow in the list of nodes"),
                text("The run page lists the steps of the sub-workflow too, between **Sub-workflow input** and **Sub-workflow output**."),
            ],
        },
        {
            title: "What it receives and passes on",
            blocks: [
                text("The data of the node before becomes the input of the sub-workflow. The result of its output is passed on to the next node. If the names differ, use an input mapping."),
            ],
        },
        {
            title: "Use a newer version",
            blocks: [
                steps(
                    "Change and publish the workflow that is reused.",
                    "Open every workflow that uses it, and select the new version in the node.",
                    "Publish those workflows too.",
                ),
                note("Until then, they go on using the version you selected. A change can't break them by surprise."),
            ],
        },
        problems(
            ["There is no other published workflow with one output yet", "Publish the other workflow first, and check that it has a manual trigger and one output."],
            ["Choose a published workflow", "The node is empty. Select a version."],
        ),
    ]),
];
