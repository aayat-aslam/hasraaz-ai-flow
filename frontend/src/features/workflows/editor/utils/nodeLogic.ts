import { isSpeech } from "../../../ai/types/ai";
import type { WorkflowNodeType } from "../../types/workflow";
import { isFieldPath } from "./fieldPath";
import { fieldsProblem, parseFields } from "../../utils/inputFields";
import { parseSwitchCases } from "./nodeHandles";

interface NodeLogic {
    text: string;
    // A setting is missing or wrong, so the workflow can't be published yet.
    incomplete?: boolean;
}

const incomplete = (text: string): NodeLogic => ({ text, incomplete: true });

const operators: Record<string, string> = {
    equals: "is",
    not_equals: "is not",
    contains: "contains",
    gt: "is more than",
    gte: "is at least",
    lt: "is less than",
    lte: "is at most",
};

/** The number of rules in a rule list, or 0 if it can't be read. */
function countRules(json: string): number {
    try {
        const rules: unknown = JSON.parse(json);

        return Array.isArray(rules) ? rules.length : 0;
    } catch {
        return 0;
    }
}

function isJsonObject(json: string): boolean {
    try {
        const parsed: unknown = JSON.parse(json);

        return (
            typeof parsed === "object" &&
            parsed !== null &&
            !Array.isArray(parsed)
        );
    } catch {
        return false;
    }
}

/** What a node does with its current settings, in plain words. */
export function describeNode(
    type: WorkflowNodeType,
    data: Record<string, unknown>
): NodeLogic {
    const logic = describeSettings(type, data);

    return data.needs_configuration === true && !logic.incomplete
        ? incomplete("Check and confirm this node")
        : logic;
}

function describeSettings(
    type: WorkflowNodeType,
    data: Record<string, unknown>
): NodeLogic {
    const value = (key: string) => String(data[key] ?? "").trim();

    // Field paths are not trimmed, because the API rejects the spaces too.
    const path = (key: string) => String(data[key] ?? "");
    const named = (field: string) => (field === "$" ? "the input" : field);

    const rules = () => {
        const count = countRules(value("rules_json"));

        if (count < 2) return count ? "its rule matches" : null;

        return value("rules_mode") === "any"
            ? `any of ${count} rules match`
            : `all ${count} rules match`;
    };

    switch (type) {
        case "trigger":
            switch (value("mode")) {
                case "webhook":
                    return { text: "Start when a webhook is called" };
                case "schedule":
                    return value("cron")
                        ? { text: `Start on schedule ${value("cron")}` }
                        : incomplete("Enter a schedule");
                default: {
                    const problem = fieldsProblem(parseFields(data.input_fields));

                    return problem
                        ? incomplete(problem)
                        : { text: "Start when someone runs it" };
                }
            }

        case "ai": {
            if (!value("model")) return incomplete("Choose an AI model");
            if (!value("credential_id")) {
                return incomplete("Choose an API connection");
            }

            if (isSpeech(data.provider)) {
                return value("voice_id")
                    ? { text: `Read the text aloud with ${value("model")}` }
                    : incomplete("Enter a voice ID");
            }

            if (!value("prompt")) return incomplete("Write a prompt");

            const format = value("response_format") === "json" ? " for JSON" : "";

            return { text: `Ask ${value("model")}${format}: ${value("prompt")}` };
        }

        case "condition": {
            if (value("rules_json")) {
                return rules()
                    ? { text: `If ${rules()}` }
                    : incomplete("Fix the rules");
            }

            const field = path("field");

            if (!field) return incomplete("Enter a field to check");
            if (!isFieldPath(field)) return incomplete("Fix the input field");

            const operator = value("operator");

            if (operator === "exists") {
                return { text: `If ${named(field)} exists` };
            }

            if (operator === "not_exists") {
                return { text: `If ${named(field)} does not exist` };
            }

            if (!operators[operator]) return incomplete("Choose an operator");

            // The typed value replaces the plain one, as in the API.
            const compared =
                value("value_json") || `"${String(data.value ?? "")}"`;

            return {
                text: `If ${named(field)} ${operators[operator]} ${compared}`,
            };
        }

        case "http":
            return value("url")
                ? { text: `${value("method") || "GET"} ${value("url")}` }
                : incomplete("Enter a request URL");

        case "transform": {
            const field = path("expression");

            if (!field) return incomplete("Enter a field to pass on");
            if (!isFieldPath(field)) {
                return incomplete("Fix the transformation expression");
            }

            return {
                text: `Pass on ${field === "$" ? "the whole input" : field}`,
            };
        }

        case "output": {
            const field = path("field");

            if (field && !isFieldPath(field)) {
                return incomplete("Fix the output field");
            }

            return {
                text: `Return ${!field || field === "$" ? "the whole input" : field}`,
            };
        }

        case "switch": {
            const field = path("switch_field");

            if (!isFieldPath(field)) return incomplete("Fix the switch field");
            if (!parseSwitchCases(data.cases_json).length) {
                return incomplete("Fix the switch cases");
            }

            return { text: `Choose a branch by ${named(field)}` };
        }

        case "loop": {
            const list = path("collection_field");
            const item = path("item_field");

            if (!isFieldPath(list)) return incomplete("Fix the list field");
            if (!isFieldPath(item)) return incomplete("Fix the item field");

            return {
                text: `Take ${item === "$" ? "each item" : `${item} of each item`} in ${named(list)}`,
            };
        }

        case "merge":
            return { text: "Combine the data of all incoming branches" };

        case "filter": {
            const list = path("collection_field");

            if (!isFieldPath(list)) return incomplete("Fix the list field");
            if (!rules()) return incomplete("Fix the filter rules");

            return { text: `Keep items in ${named(list)} if ${rules()}` };
        }

        case "delay": {
            const seconds = value("seconds");

            if (!/^\d+$/.test(seconds) || +seconds < 1 || +seconds > 3600) {
                return incomplete("Enter 1 to 3600 seconds");
            }

            return {
                text: `Wait ${seconds} ${+seconds === 1 ? "second" : "seconds"}`,
            };
        }

        case "connector": {
            const action = value("connector_action");

            if (!action) return incomplete("Choose an action");
            if (!value("connection_id")) {
                return incomplete("Choose a connection");
            }
            if (!isJsonObject(value("parameters_json") || "{}")) {
                return incomplete("Fix the action parameters");
            }

            // For example "google_sheets.append_rows".
            return {
                text: `Run ${action.replace(".", ": ").replaceAll("_", " ")}`,
            };
        }

        case "subworkflow":
            return value("workflow_version_id")
                ? { text: "Run another published workflow" }
                : incomplete("Choose a published workflow");
    }
}
