import { expect, it } from "vitest";

import type { WorkflowNodeType } from "../../types/workflow";
import { describeNode } from "./nodeLogic";

const ai = { model: "gpt", credential_id: "key", prompt: "Say hi" };

const connector = {
    connector_action: "google_sheets.append_rows",
    connection_id: "id",
    parameters_json: "{}",
};

const complete: [WorkflowNodeType, Record<string, unknown>, string][] = [
    ["trigger", {}, "Start when someone runs it"],
    ["trigger", { mode: "schedule", cron: "0 9 * * *" }, "Start on schedule 0 9 * * *"],
    ["ai", ai, "Ask gpt: Say hi"],
    ["ai", { ...ai, response_format: "json" }, "Ask gpt for JSON: Say hi"],
    ["condition", { field: "message", operator: "contains", value: "xyz" }, 'If message contains "xyz"'],
    ["condition", { field: "a.b", operator: "not_equals", value: "" }, 'If a.b is not ""'],
    ["condition", { field: "$", operator: "exists", value: "x" }, "If the input exists"],
    ["http", { url: "https://x.test" }, "GET https://x.test"],
    ["transform", { expression: "customer.name" }, "Pass on customer.name"],
    ["transform", { expression: "$" }, "Pass on the whole input"],
    ["output", {}, "Return the whole input"],
    ["output", { field: "total" }, "Return total"],
    ["condition", { rules_json: '[{},{}]', rules_mode: "any" }, "If any of 2 rules match"],
    ["switch", { switch_field: "kind", cases_json: '[{"id":"a","value":1}]' }, "Choose a branch by kind"],
    ["loop", { collection_field: "$", item_field: "$" }, "Take each item in the input"],
    ["loop", { collection_field: "rows", item_field: "id" }, "Take id of each item in rows"],
    ["merge", {}, "Combine the data of all incoming branches"],
    ["filter", { collection_field: "rows", rules_json: "[{}]" }, "Keep items in rows if its rule matches"],
    ["filter", { collection_field: "rows", rules_json: "[{},{}]", rules_mode: "all" }, "Keep items in rows if all 2 rules match"],
    ["delay", { seconds: "30" }, "Wait 30 seconds"],
    ["connector", connector, "Run google sheets: append rows"],
];

it.each(complete)("describes a %s node %j", (type, data, text) => {
    expect(describeNode(type, data)).toEqual({ text });
});

const unfinished: [WorkflowNodeType, Record<string, unknown>, string][] = [
    ["trigger", { mode: "schedule" }, "Enter a schedule"],
    ["trigger", { input_fields: '[{"name":"","type":"text"}]' }, "Name every input field"],
    ["ai", {}, "Choose an AI model"],
    ["ai", { ...ai, credential_id: "" }, "Choose an API connection"],
    ["ai", { ...ai, prompt: " " }, "Write a prompt"],
    ["condition", { operator: "equals" }, "Enter a field to check"],
    ["condition", { field: "test contains", operator: "equals" }, "Fix the input field"],
    ["condition", { field: "a" }, "Choose an operator"],
    ["http", {}, "Enter a request URL"],
    ["transform", {}, "Enter a field to pass on"],
    ["transform", { expression: "upper(a)" }, "Fix the transformation expression"],
    ["output", { field: "a b" }, "Fix the output field"],
    ["condition", { rules_json: "[" }, "Fix the rules"],
    ["switch", { switch_field: "a b", cases_json: "[]" }, "Fix the switch field"],
    ["switch", { switch_field: "a", cases_json: "oops" }, "Fix the switch cases"],
    ["loop", { collection_field: "", item_field: "$" }, "Fix the list field"],
    ["loop", { collection_field: "$", item_field: "a b" }, "Fix the item field"],
    ["filter", { collection_field: "$", rules_json: "{}" }, "Fix the filter rules"],
    ["delay", { seconds: "0" }, "Enter 1 to 3600 seconds"],
    ["delay", { seconds: "3601" }, "Enter 1 to 3600 seconds"],
    ["connector", { ...connector, connector_action: "" }, "Choose an action"],
    ["connector", { ...connector, connection_id: "" }, "Choose a connection"],
    ["connector", { ...connector, parameters_json: "[]" }, "Fix the action parameters"],
];

it.each(unfinished)("says what a %s node %j still needs", (type, data, text) => {
    expect(describeNode(type, data)).toEqual({ text, incomplete: true });
});
