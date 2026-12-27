import type { WorkflowNodeType } from "../../types/workflow";
import { isFieldPath } from "./fieldPath";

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
};

/** What a node does with its current settings, in plain words. */
export function describeNode(
    type: WorkflowNodeType,
    data: Record<string, unknown>
): NodeLogic {
    const value = (key: string) => String(data[key] ?? "").trim();

    // Field paths are not trimmed, because the API rejects the spaces too.
    const path = (key: string) => String(data[key] ?? "");
    const named = (field: string) => (field === "$" ? "the input" : field);

    switch (type) {
        case "trigger":
            switch (value("mode")) {
                case "webhook":
                    return { text: "Start when a webhook is called" };
                case "schedule":
                    return value("cron")
                        ? { text: `Start on schedule ${value("cron")}` }
                        : incomplete("Enter a schedule");
                default:
                    return { text: "Start when someone runs it" };
            }

        case "ai": {
            if (!value("model")) return incomplete("Choose an AI model");
            if (!value("credential_id")) {
                return incomplete("Choose an API connection");
            }
            if (!value("prompt")) return incomplete("Write a prompt");

            const format = value("response_format") === "json" ? " for JSON" : "";

            return { text: `Ask ${value("model")}${format}: ${value("prompt")}` };
        }

        case "condition": {
            const field = path("field");

            if (!field) return incomplete("Enter a field to check");
            if (!isFieldPath(field)) return incomplete("Fix the input field");

            const operator = value("operator");

            if (operator === "exists") {
                return { text: `If ${named(field)} exists` };
            }

            if (!operators[operator]) return incomplete("Choose an operator");

            return {
                text: `If ${named(field)} ${operators[operator]} "${String(data.value ?? "")}"`,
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
    }
}
