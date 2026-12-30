import { isSpeech } from "../../../ai/types/ai";
import { actionInputs } from "../../../integrations/utils/actionInputs";
import type { WorkflowEdge, WorkflowNode } from "../../types/workflow";
import { parseObject } from "../../utils/inputFields";

interface Graph {
    nodes: WorkflowNode[];
    edges: WorkflowEdge[];
}

/** Why a node will not find its input, and the mapping that helps, if any. */
export interface InputAdvice {
    // For the card on the canvas.
    short: string;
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

/** A connector action reads named fields, but the text of a model has none. */
export function inputAdvice(graph: Graph, node: WorkflowNode): InputAdvice | null {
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
