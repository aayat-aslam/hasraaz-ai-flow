import { expect, it } from "vitest";

import type { WorkflowNodeType } from "../../types/workflow";
import { describeNode } from "./nodeLogic";

const ai = { model: "gpt", credential_id: "key", prompt: "Say hi" };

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
];

it.each(complete)("describes a %s node %j", (type, data, text) => {
    expect(describeNode(type, data)).toEqual({ text });
});

const unfinished: [WorkflowNodeType, Record<string, unknown>, string][] = [
    ["trigger", { mode: "schedule" }, "Enter a schedule"],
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
];

it.each(unfinished)("says what a %s node %j still needs", (type, data, text) => {
    expect(describeNode(type, data)).toEqual({ text, incomplete: true });
});
