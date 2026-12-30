import { expect, it } from "vitest";

import type { WorkflowNodeType } from "../../types/workflow";
import { inputAdvice } from "./inputAdvice";

type Data = Record<string, unknown>;
type Step = [WorkflowNodeType, Data?];

/** The advice for a connector after these steps, which follow each other. */
function advise(steps: Step[], data: Data, extra: [string, string][] = []) {
    const all: Step[] = [["trigger"], ...steps, ["connector", data]];
    const nodes = all.map(([type, settings = {}], index) => ({
        id: String(index),
        type,
        position: { x: 0, y: 0 },
        data: settings,
    }));
    const pairs = nodes.slice(1).map(({ id }) => [String(+id - 1), id]);

    return inputAdvice(
        {
            nodes,
            edges: [...pairs, ...extra].map(([source, target]) => ({
                id: `${source}-${target}`,
                source,
                target,
            })),
        },
        nodes[nodes.length - 1]
    );
}

const ai: Step = ["ai", { label: "Analyze", provider: "gemini", response_format: "text" }];
const gmail = { connector_action: "gmail.send_email" };

it("offers the mapping for a text that comes through a condition", () => {
    const advice = advise([ai, ["condition"], ["delay"]], gmail)!;

    expect(advice.short).toBe("Will fail: “text” is missing");
    expect(advice.problem).toContain("“Analyze” passes on plain text");
    expect(JSON.parse(advice.mapping!)).toEqual({ text: "$" });
    expect(advise([ai], { ...gmail, input_mapping: advice.mapping })).toBeNull();
});

it("replaces a mapping that can't work", () => {
    for (const input_mapping of ['{"text":"summary"}', '{"message":"$"}']) {
        expect(advise([ai], { ...gmail, input_mapping })?.mapping).toBeTruthy();
    }
});

it("suggests structured JSON if a text alone is not enough", () => {
    const advice = advise([ai], { connector_action: "zendesk.create_ticket" })!;

    expect(advice.mapping).toBeUndefined();
    expect(advice.problem).toContain("needs the fields “title” and “text”");
    expect(advice.fix).toContain("Structured JSON");
});

it.each<[string, Step[], Data, [string, string][]?]>([
    ["no AI node", [], gmail],
    ["structured JSON", [["ai", { response_format: "json" }]], gmail],
    ["speech", [["ai", { provider: "elevenlabs" }]], gmail],
    ["an output mapping", [["ai", { output_mapping: '{"text":"$"}' }]], gmail],
    ["a condition with a mapping", [ai, ["condition", { input_mapping: '{"text":"$"}' }]], gmail],
    ["a node that changes the data", [ai, ["transform"]], gmail],
    ["several results", [ai], gmail, [["0", "2"]]],
    ["an action without input", [ai], { connector_action: "airtable.list_records" }],
    ["an unknown action", [ai], { connector_action: "new.action" }],
    ["a mapping that is being typed", [ai], { ...gmail, input_mapping: '{"te' }],
])("stays quiet with %s", (_, steps, data, extra) => {
    expect(advise(steps, data, extra)).toBeNull();
});
