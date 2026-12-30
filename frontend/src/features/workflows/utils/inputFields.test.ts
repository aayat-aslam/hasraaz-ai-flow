import { expect, it } from "vitest";

import type { WorkflowNodeType } from "../types/workflow";
import { findFields } from "./inputFields";

type Data = Record<string, unknown>;

/** "t>a" connects two nodes, and "c:true>a" one branch of a condition. */
const find = (nodes: Record<string, [WorkflowNodeType, Data?]>, ...edges: string[]) =>
    findFields({
        nodes: Object.entries({ t: ["trigger"], ...nodes } as typeof nodes).map(
            ([id, [type, data = {}]]) => ({
                id,
                type,
                position: { x: 0, y: 0 },
                data: { label: id.toUpperCase(), ...data },
            })
        ),
        edges: edges.map((edge) => {
            const [from, target] = edge.split(">");
            const [source, sourceHandle] = from.split(":");

            return { id: edge, source, target, sourceHandle };
        }),
        settings: {},
    });

/** Such as "title*" for a required field. */
const names = ({ fields }: ReturnType<typeof find>) =>
    fields.map(({ name, required }) => name + (required ? "*" : ""));

const connector = (connector_action: string, input_mapping?: string) =>
    ["connector", { connector_action, input_mapping }] as [WorkflowNodeType, Data];

it("asks for what a connector action needs", () => {
    const result = find({ a: connector("github.create_issue") }, "t>a");

    expect(result.fields).toMatchObject([
        { name: "title", type: "text", required: true, hint: "Used by “A”." },
        { name: "text", type: "long_text", required: false },
    ]);
});

it("uses the names of an input mapping", () => {
    const { fields } = find(
        {
            a: connector(
                "hubspot.create_contact",
                '{"email":"customer.mail","phone":"mobile"}'
            ),
        },
        "t>a"
    );

    // The run fails if a mapped field is missing, but not if it is empty.
    expect(fields).toMatchObject([
        { name: "customer.mail", type: "email", required: true },
        { name: "mobile", type: "text", required: false, sendEmpty: true },
    ]);
});

it("requires a field only if every branch needs it", () => {
    const result = find(
        {
            c: ["condition", { field: "total", operator: "gt", value: "5" }],
            a: connector("github.create_issue"),
            b: connector("canva.create_design"),
            d: connector("slack.send_message"),
        },
        "t>c", "c:true>a", "c:false>b", "c:false>d"
    );

    expect(names(result)).toEqual(["total*", "title*", "text"]);
    expect(result.fields[2].hint).toBe(
        "Only needed if the run reaches “A” and “D”."
    );
});

it("asks for the list of a loop or filter, with an example", () => {
    const { fields } = find(
        { l: ["loop", { collection_field: "orders", item_field: "email" }] },
        "t>l"
    );

    expect(fields).toMatchObject([
        { name: "orders", type: "list", required: true, example: '[{"email":"..."}]' },
    ]);
});

it("offers a text to a model, and asks for the text to read aloud", () => {
    expect(names(find({ a: ["ai", { provider: "openai" }] }, "t>a"))).toEqual(["text"]);
    expect(names(find({ a: ["ai", { provider: "elevenlabs" }] }, "t>a"))).toEqual(["text*"]);
});

it.each<[string, boolean, [WorkflowNodeType, Data?]]>([
    ["an action that only reads", true, connector("airtable.list_records")],
    ["a GET request", true, ["http", { method: "GET" }]],
    ["a POST request", false, ["http", { method: "POST" }]],
    ["an unknown action", false, connector("new.action")],
    ["another workflow", false, ["subworkflow"]],
    ["an output of everything", false, ["output"]],
    ["an item of a list", false, ["output", { field: "orders.0.email" }]],
])("knows whether %s needs no input", (_, complete, node) => {
    expect(find({ a: node }, "t>a")).toEqual({ fields: [], complete });
});
