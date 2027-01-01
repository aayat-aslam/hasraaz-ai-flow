import { isSpeech } from "../../../ai/types/ai";
import { actionInputs } from "../../../integrations/utils/actionInputs";
import type { WorkflowEdge, WorkflowNode } from "../../types/workflow";
import { parseFields, parseObject } from "../../utils/inputFields";

interface Graph {
    nodes: WorkflowNode[];
    edges: WorkflowEdge[];
}

/** Why a node can't use its input, and the mapping that helps, if any. */
export interface InputAdvice {
    // For the card on the canvas.
    short: string;
    // Above the explanation. By default, that the node will fail.
    title?: string;
    problem: string;
    fix: string;
    mapping?: string;
}

const isBlank = (value: unknown) => !String(value ?? "").trim();

/**
 * The AI node whose plain text a node receives, if it surely does. Nodes such
 * as a condition pass on what they got.
 */
function textSource(
    { nodes, edges }: Graph,
    id: string,
    seen = new Set<string>()
): WorkflowNode | null {
    const parents = new Set(
        edges.filter(({ target }) => target === id).map(({ source }) => source)
    );
    const [parentId] = parents;
    const parent = nodes.find((node) => node.id === parentId);

    // Several results are combined, and a broken draft can have a circle.
    if (parents.size !== 1 || !parent || seen.has(parentId)) return null;

    // A mapping gives the data names.
    if (!isBlank(parent.data.output_mapping)) return null;

    if (parent.type === "ai") {
        return isSpeech(parent.data.provider) ||
            parent.data.response_format === "json"
            ? null
            : parent;
    }

    return ["condition", "switch", "delay"].includes(parent.type) &&
        isBlank(parent.data.input_mapping)
        ? textSource({ nodes, edges }, parentId, seen.add(parentId))
        : null;
}

/** The new names in a mapping, or none if it is empty or can't be read. */
function mappedNames(raw: unknown): string[] {
    const mapping = parseObject(raw);

    return typeof mapping === "object" && mapping && !Array.isArray(mapping)
        ? Object.keys(mapping)
        : [];
}

/**
 * The known field names of the object a node receives. Null if it may receive
 * something else, such as a text.
 */
function objectFields(
    { nodes, edges }: Graph,
    node: WorkflowNode,
    seen = new Set<string>()
): string[] | null {
    if (!isBlank(node.data.input_mapping)) {
        const names = mappedNames(node.data.input_mapping);

        return names.length ? names : null;
    }

    const parents = new Set(
        edges.filter(({ target }) => target === node.id).map(({ source }) => source)
    );
    const [parentId] = parents;
    const parent = nodes.find(({ id }) => id === parentId);

    if (parents.size !== 1 || !parent || seen.has(parentId)) return null;

    if (!isBlank(parent.data.output_mapping)) {
        const names = mappedNames(parent.data.output_mapping);

        return names.length ? names : null;
    }

    if (parent.type === "trigger") {
        return (parent.data.mode || "manual") === "manual"
            ? parseFields(parent.data.input_fields)
                  .map(({ name }) => name)
                  .filter(Boolean)
            : [];
    }

    return ["condition", "switch", "delay"].includes(parent.type)
        ? objectFields({ nodes, edges }, parent, seen.add(parentId))
        : null;
}

/** A condition can't compare a whole object with one value. */
function conditionAdvice(graph: Graph, node: WorkflowNode): InputAdvice | null {
    const { data } = node;
    const operator = String(data.operator || "equals");

    if (
        String(data.field || "$") !== "$" ||
        operator.endsWith("exists") ||
        // Rules and typed values are compared in another way.
        !isBlank(data.rules_json) ||
        !isBlank(data.value_json) ||
        // Not filled in yet.
        isBlank(data.value)
    ) {
        return null;
    }

    const fields = objectFields(graph, node);

    if (!fields) return null;

    const names = fields.map((name) => `“${name}”`).join(", ");

    return {
        short: "Always false: choose a field",
        title: "This condition is always false",
        problem:
            "The field path “$” means the whole input. That is a group of fields, which can't be compared with a single value.",
        fix: fields.length
            ? `Set Field path to the field to check: ${names}.`
            : "Set Field path to the name of the field to check. For the input {\"text\": \"Hello\"}, that is “text”.",
    };
}

/**
 * A connector action reads named fields, but the text of a model has none.
 * A condition needs a single value, but a trigger passes on an object.
 */
export function inputAdvice(graph: Graph, node: WorkflowNode): InputAdvice | null {
    if (node.type === "condition") return conditionAdvice(graph, node);

    if (node.type !== "connector") return null;

    const required = (actionInputs[String(node.data.connector_action)] ?? [])
        .filter((field) => field.required)
        .map(({ name }) => name);

    if (!required.length) return null;

    if (!isBlank(node.data.input_mapping)) {
        const mapping = parseObject(node.data.input_mapping);

        // Publishing refuses a mapping that can't be read.
        if (typeof mapping !== "object" || !mapping || Array.isArray(mapping)) {
            return null;
        }

        if (
            required.every((name) => name in mapping) &&
            Object.values(mapping).every((path) => path === "$")
        ) {
            return null;
        }
    }

    const source = textSource(graph, node.id);

    if (!source) return null;

    const from = isBlank(source.data.label)
        ? "the AI node"
        : `“${String(source.data.label)}”`;
    const names = required.map((name) => `“${name}”`).join(" and ");
    const missing = {
        short: `Will fail: ${names} ${required.length > 1 ? "are" : "is"} missing`,
        problem: `This action needs the ${
            required.length > 1 ? "fields" : "field"
        } ${names}, but ${from} passes on plain text without a field name.`,
    };

    return required.length === 1 && required[0] === "text"
        ? {
              ...missing,
              fix: "Fill in the input mapping, so the whole AI answer is sent as “text”.",
              mapping: '{\n  "text": "$"\n}',
          }
        : {
              ...missing,
              fix: `In the AI node, set Response Format to Structured JSON and add ${
                  required.length > 1 ? "these fields" : "this field"
              }.`,
          };
}
