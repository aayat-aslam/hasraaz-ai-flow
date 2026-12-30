import { isSpeech } from "../../ai/types/ai";
import { actionInputs } from "../../integrations/utils/actionInputs";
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

/** A field of the run form, which can also be found in what the nodes read. */
export interface FormField extends Omit<InputField, "type"> {
    // Lists, objects and times can't be chosen on the trigger.
    type: FieldType | "list" | "object" | "datetime";
    // Which nodes use it.
    hint?: string;
    example?: string;
    // A mapping fails on a field that is missing, but not on an empty one.
    sendEmpty?: boolean;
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

export const choices = (field: Pick<InputField, "options">) => [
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

/** "customer_name" and "customer.name" become "Customer name". */
export function fieldLabel(name: string): string {
    const words = name.replace(/[._-]+/g, " ").trim() || name;

    return words[0].toUpperCase() + words.slice(1);
}

export function parseObject(raw: unknown): unknown {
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

const isList = (value: unknown): value is Rule[] => Array.isArray(value);

/** An example of a list whose items have these fields. */
function exampleList(names: unknown[]): string | undefined {
    const simple = names.filter(
        (name): name is string =>
            typeof name === "string" && /^[A-Za-z0-9_-]+$/.test(name)
    );

    return simple.length
        ? `[${JSON.stringify(Object.fromEntries(simple.map((name) => [name, "..."])))}]`
        : undefined;
}

/**
 * What a node reads from its input. Null if it uses all of it, so that
 * nobody can tell which fields it needs. "$" stands for the whole input.
 */
function readBy({ type, data }: WorkflowNode): FormField[] | null {
    const read = (path: unknown, kind: FormField["type"] = "long_text"): FormField => ({
        name: String(path || "$"),
        type: kind,
        required: true,
    });

    const action =
        type === "connector"
            ? actionInputs[String(data.connector_action)]
            : undefined;

    const mapping = parseObject(data.input_mapping);

    if (mapping) {
        return Object.entries(mapping).map(([target, path]) => {
            if (!action) return read(path);

            const field = action.find(({ name }) => name === target);

            return {
                ...read(path, field?.type),
                required: field?.required ?? false,
                example: field?.example,
                sendEmpty: true,
            };
        });
    }

    switch (type) {
        case "trigger":
        case "delay":
            return [];
        case "ai":
            return isSpeech(data.provider) ? [read("text")] : [];
        case "connector":
            return action ?? null;
        case "http":
            // Only GET sends nothing.
            return (data.method || "GET") === "GET" ? [] : null;
        case "condition": {
            const list = parseObject(data.rules_json);
            const rules: Rule[] = isList(list)
                ? list
                : [{ ...data, value: parseObject(data.value_json) ?? data.value }];

            return rules.map(({ field, operator, value }) => ({
                ...read(
                    field,
                    typeof value === "number" || NUMERIC.includes(String(operator))
                        ? "number"
                        : typeof value === "boolean"
                          ? "yes_no"
                          : "long_text"
                ),
                required: !String(operator).endsWith("exists"),
            }));
        }
        case "switch":
            return [read(data.switch_field)];
        case "transform":
            return [read(data.expression)];
        case "output":
            return [read(data.field)];
        case "loop":
            return [
                {
                    ...read(data.collection_field, "list"),
                    example: exampleList([data.item_field]),
                },
            ];
        case "filter": {
            const rules = parseObject(data.rules_json);

            return [
                {
                    ...read(data.collection_field, "list"),
                    example: exampleList(
                        isList(rules) ? rules.map(({ field }) => field) : []
                    ),
                },
            ];
        }
        default:
            return null;
    }
}

const names = (labels: string[]) =>
    labels.map((label) => `“${label}”`).join(labels.length > 2 ? ", " : " and ");

/**
 * The fields a workflow without a form needs, from what its nodes read.
 * Complete means that it surely needs nothing else.
 */
export function findFields({ nodes, edges }: WorkflowDefinition): {
    fields: FormField[];
    complete: boolean;
} {
    const found = new Map<string, FormField & { nodes: string[]; wanted: boolean }>();
    const models: string[] = [];
    let complete = true;

    /** Notes what the node and those after it read. Returns what they need. */
    function visit(node: WorkflowNode): Set<string> {
        const read = readBy(node);
        const label = String(node.data.label ?? "");
        const needed = new Set<string>();

        if (!read) complete = false;

        if (
            node.type === "ai" &&
            !isSpeech(node.data.provider) &&
            !parseObject(node.data.input_mapping)
        ) {
            models.push(label);
        }

        for (const field of read ?? []) {
            const { name, required = false } = field;

            if (name === "$") {
                complete = false;
                continue;
            }

            if (required) needed.add(name);

            const known = found.get(name);

            found.set(name, {
                ...field,
                // Any other type says more than a long text.
                ...(known && known.type !== "long_text" && known),
                example: known?.example ?? field.example,
                sendEmpty: known?.sendEmpty || field.sendEmpty,
                wanted: known?.wanted || required,
                nodes: [...new Set([...(known?.nodes ?? []), label])].filter(Boolean),
            });
        }

        // Only nodes that pass on what they got show the input to the next.
        if (
            !["trigger", "condition", "switch", "delay"].includes(node.type) ||
            parseObject(node.data.input_mapping) ||
            parseObject(node.data.output_mapping)
        ) {
            return needed;
        }

        const branches = new Map<string, Set<string>>();

        for (const { source, target, sourceHandle } of edges) {
            const next = nodes.find(({ id }) => id === target);

            if (source !== node.id || !next) continue;

            const parents = new Set(
                edges.filter((edge) => edge.target === target).map((edge) => edge.source)
            );

            // With several parents the input is a mix of their results.
            if (parents.size > 1) complete = false;

            const after = parents.size > 1 ? new Set<string>() : visit(next);
            const branch = branches.get(sourceHandle ?? "") ?? new Set();

            branches.set(sourceHandle ?? "", new Set([...branch, ...after]));
        }

        // Only one branch runs, so what they all need is needed for sure.
        const [first = new Set<string>(), ...others] = branches.values();

        for (const name of first) {
            if (others.every((branch) => branch.has(name))) needed.add(name);
        }

        return needed;
    }

    const trigger = nodes.find(({ type }) => type === "trigger");

    if (!trigger) return { fields: [], complete: false };

    const needed = visit(trigger);
    const paths = [...found.keys()];

    // The form can't give an item of a list, or both an object and its parts.
    if (
        paths.some(
            (path) =>
                path.split(".").some((part, index) => index > 0 && /^\d+$/.test(part)) ||
                paths.some((other) => other.startsWith(`${path}.`))
        )
    ) {
        return { fields: [], complete: false };
    }

    const fields = [...found.values()].map(
        ({ nodes: users, wanted, ...field }): FormField => {
            const required = needed.has(field.name);

            return {
                ...field,
                required,
                hint: !users.length
                    ? undefined
                    : wanted && !required
                      ? `Only needed if the run reaches ${names(users)}.`
                      : `Used by ${names(users)}.`,
            };
        }
    );

    // A model can answer its prompt alone, or together with any text.
    if (!fields.length && models.length) {
        const users = models.filter(Boolean);

        fields.push({
            name: "text",
            type: "long_text",
            required: false,
            hint: `Sent to ${users.length ? names(users) : "the AI model"} together with the prompt.`,
        });
    }

    return { fields, complete };
}
