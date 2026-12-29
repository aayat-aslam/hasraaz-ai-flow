import type { WorkflowDefinition, WorkflowNode } from "../types/workflow";

// The same types as in the backend's InputFields.
export const fieldTypes = {
    text: "Short text",
    long_text: "Long text",
    number: "Number",
    yes_no: "Yes / No",
    choice: "Choice",
    date: "Date",
    email: "Email",
    link: "Link",
    image: "Image",
    text_file: "Text file",
};

export type FieldType = keyof typeof fieldTypes;

export interface InputField {
    name: string;
    type: FieldType;
    required?: boolean;
    // The choices, separated by commas.
    options?: string;
}

/** The fields saved on a trigger, or none if they can't be read. */
export function parseFields(raw: unknown): InputField[] {
    if (typeof raw !== "string" || !raw) return [];

    try {
        const fields: unknown = JSON.parse(raw);

        return Array.isArray(fields)
            ? fields.filter(
                  (field) =>
                      typeof field?.name === "string" && field.type in fieldTypes
              )
            : [];
    } catch {
        return [];
    }
}

export const choices = (field: InputField) => [
    ...new Set(
        (field.options ?? "")
            .split(",")
            .map((option) => option.trim())
            .filter(Boolean)
    ),
];

/** Why the fields can't be published yet. */
export function fieldsProblem(fields: InputField[]): string | null {
    const names = fields.map(({ name }) => name);

    if (names.some((name) => !/^[A-Za-z0-9_-]{1,64}$/.test(name))) {
        return "Name every input field";
    }

    if (new Set(names).size < names.length) {
        return "Give every input field its own name";
    }

    return fields.some((field) => field.type === "choice" && !choices(field).length)
        ? "Enter the choices of the input field"
        : null;
}

/** "customer_name" becomes "Customer name". */
export function fieldLabel(name: string): string {
    const words = name.replace(/[_-]+/g, " ").trim() || name;

    return words[0].toUpperCase() + words.slice(1);
}

function parseObject(raw: unknown): unknown {
    try {
        return typeof raw === "string" && raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
}

interface Rule {
    field?: unknown;
    operator?: unknown;
    value?: unknown;
}

const NUMERIC = ["gt", "gte", "lt", "lte"];

/** What a node reads from its input, or null if that is not a simple field. */
function readBy(node: WorkflowNode): InputField[] | null {
    const { data } = node;
    const long = (path: unknown): InputField => ({
        name: String(path || "$"),
        type: "long_text",
        required: true,
    });

    const mapping = parseObject(data.input_mapping);

    if (mapping) return Object.values(mapping).map(long);

    switch (node.type) {
        case "condition": {
            const list = parseObject(data.rules_json);
            const rules: Rule[] = Array.isArray(list)
                ? list
                : [{ ...data, value: parseObject(data.value_json) ?? data.value }];

            return rules.map(({ field, operator, value }) => ({
                ...long(field),
                required: !String(operator).endsWith("exists"),
                type:
                    typeof value === "number" || NUMERIC.includes(String(operator))
                        ? "number"
                        : typeof value === "boolean"
                          ? "yes_no"
                          : "long_text",
            }));
        }
        case "switch":
            return [long(data.switch_field)];
        case "transform":
            return [long(data.expression)];
        case "output":
            return [long(data.field)];
        case "loop":
        case "filter":
            return null;
        default:
            return [];
    }
}

/**
 * The fields a workflow without a form seems to need, from what its nodes
 * read. None if it needs more than a form can give, such as a list.
 */
export function guessFields({ nodes, edges }: WorkflowDefinition): InputField[] {
    const found = new Map<string, InputField>();
    const queue = nodes.filter(({ type }) => type === "trigger");
    const seen = new Set(queue.map(({ id }) => id));

    for (const node of queue) {
        const fields = readBy(node);

        if (!fields) return [];

        for (const field of fields) {
            if (field.name === "$") continue;
            if (field.name.includes(".")) return [];
            if (!found.has(field.name)) found.set(field.name, field);
        }

        // Only nodes that pass on what they got show the input to the next.
        if (
            !["trigger", "condition", "switch", "delay"].includes(node.type) ||
            parseObject(node.data.input_mapping) ||
            parseObject(node.data.output_mapping)
        ) {
            continue;
        }

        for (const { source, target } of edges) {
            const next = nodes.find(({ id }) => id === target);
            const parents = new Set(
                edges.filter((edge) => edge.target === target).map((edge) => edge.source)
            );

            // With several parents the input can be a mix of their results.
            if (source === node.id && next && !seen.has(target) && parents.size === 1) {
                seen.add(target);
                queue.push(next);
            }
        }
    }

    return [...found.values()];
}
