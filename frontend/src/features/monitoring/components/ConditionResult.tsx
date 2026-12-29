import { Fragment } from "react";

import { CircleCheck, CircleX } from "lucide-react";

import type { ConditionOutcome } from "../types/monitoring";
import { conditionText } from "../utils/conditionText";

function Names({ names }: { names: string[] }) {
    return names.map((name, index) => (
        <Fragment key={index}>
            {index > 0 && " and "}
            <strong className="font-semibold">{name}</strong>
        </Fragment>
    ));
}

interface Props {
    condition: ConditionOutcome;
    // Off when the input is one text, so it is clear what was checked.
    showFields: boolean;
}

/** Whether a condition was met, and why. */
export default function ConditionResult({ condition, showFields }: Props) {
    const { met, mode, rules, next, skipped } = condition;

    return (
        <div>
            <h4 className="mb-1 text-sm font-medium">
                {met ? "Condition met" : "Condition not met"}
                {rules.length > 1 &&
                    (mode === "any"
                        ? " (any rule is enough)"
                        : " (all rules must match)")}
            </h4>

            <ul className="space-y-1 text-sm">
                {rules.map((rule, index) => {
                    const Icon = rule.met ? CircleCheck : CircleX;

                    return (
                        <li key={index} className="flex gap-2">
                            <Icon
                                aria-hidden="true"
                                className={`mt-0.5 size-4 shrink-0 ${
                                    rule.met
                                        ? "text-brand-green-dark"
                                        : "text-brand-red-dark"
                                }`}
                            />

                            <span className="min-w-0 [overflow-wrap:anywhere]">
                                {conditionText(rule, showFields)}
                            </span>
                        </li>
                    );
                })}
            </ul>

            {(next.length > 0 || skipped.length > 0) && (
                <div className="mt-1 flex gap-2 text-sm">
                    <CircleCheck
                        aria-hidden="true"
                        className="mt-0.5 size-4 shrink-0 text-brand-green-dark"
                    />

                    <p className="min-w-0 [overflow-wrap:anywhere]">
                        {skipped.length > 0 && (
                            <>
                                So, I will not run <Names names={skipped} />.
                            </>
                        )}
                        {next.length > 0 && (
                            <>
                                {skipped.length > 0
                                    ? " Instead, I will run "
                                    : "So, I will run "}
                                <Names names={next} />.
                            </>
                        )}
                    </p>
                </div>
            )}
        </div>
    );
}
