import type { ConditionRule } from "../types/monitoring";

// What is true when the rule matched, and when it did not.
const wording: Record<string, [string, string]> = {
    equals: ["is", "is not"],
    not_equals: ["is not", "must not be"],
    contains: ["contains", "doesn't contain"],
    gt: ["is more than", "is not more than"],
    gte: ["is at least", "is not at least"],
    lt: ["is less than", "is not less than"],
    lte: ["is at most", "is not at most"],
};

/** What a rule found, such as: text doesn't contain "invoice". */
export function conditionText(rule: ConditionRule, showField: boolean): string {
    const { field, operator, value, found, met } = rule;
    const subject = field === "$" ? "The input" : field;

    if (!found) return `${subject} is not in the input`;
    if (!wording[operator]) return `${subject} is in the input`;

    const result = `${wording[operator][met ? 0 : 1]} ${JSON.stringify(value)}`;

    return showField
        ? `${subject} ${result}`
        : result[0].toUpperCase() + result.slice(1);
}
