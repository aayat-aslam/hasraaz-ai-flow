import { useEffect, useState } from "react";

import { monitoringApi } from "../../../api/monitoringApi";
import CodeBlock from "../../../components/CodeBlock";
import { splitCode } from "../../../utils/codeBlocks";
import type { NodeData as Data } from "../types/monitoring";
import ConditionResult from "./ConditionResult";

const isEmpty = (value: unknown) =>
    value === null ||
    value === "" ||
    (typeof value === "object" && Object.keys(value).length === 0);

/** Data that is one field with a text, such as a summary, is shown as that text. */
function message(value: unknown) {
    if (typeof value !== "object" || value === null || Array.isArray(value)) {
        return value;
    }

    const fields = Object.values(value);

    return fields.length === 1 && typeof fields[0] === "string"
        ? fields[0]
        : value;
}

function Value({ label, value: data }: { label: string; value: unknown }) {
    const value = message(data);

    if (isEmpty(value)) {
        return <p className="text-sm text-gray-700">Empty</p>;
    }

    const parts = typeof value === "string" ? splitCode(value) : [];

    if (parts.some(({ language }) => language !== undefined)) {
        return (
            <div role="region" aria-label={label} className="space-y-3">
                {parts.map(({ text, language }, index) =>
                    language === undefined ? (
                        <p
                            key={index}
                            className="rounded-lg border border-slate-200 bg-white p-3 text-sm whitespace-pre-wrap [overflow-wrap:anywhere]"
                        >
                            {text}
                        </p>
                    ) : (
                        <CodeBlock key={index} code={text} language={language} />
                    )
                )}
            </div>
        );
    }

    return (
        <pre
            role="region"
            aria-label={label}
            tabIndex={0}
            className={`max-h-80 overflow-auto rounded-lg border border-slate-200 bg-white p-3 text-sm whitespace-pre-wrap [overflow-wrap:anywhere] ${
                // An answer in words reads better in the normal font.
                typeof value === "string" ? "font-sans" : "font-mono"
            }`}
        >
            {typeof value === "string"
                ? value
                : JSON.stringify(value, null, 2)}
        </pre>
    );
}

interface Props {
    organizationId: string;
    executionId: string;
    nodeId: string;
    name: string;
    showInput?: boolean;
    showResult?: boolean;
    // For an output node: what it returns is the result of the run.
    isFinal?: boolean;
}

/** What a node got and returned. Use a key to load it again after a change. */
export default function NodeData({
    organizationId,
    executionId,
    nodeId,
    name,
    showInput = false,
    showResult = false,
    isFinal = false,
}: Props) {
    const [data, setData] = useState<Data | null>(null);
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        const controller = new AbortController();
        const { signal } = controller;

        monitoringApi
            .nodeData(organizationId, executionId, nodeId, signal)
            .then((result) => {
                if (!signal.aborted) setData(result);
            })
            .catch(() => {
                if (!signal.aborted) setFailed(true);
            });

        return () => controller.abort();
    }, [organizationId, executionId, nodeId, attempt]);

    if (failed) {
        return (
            <p role="alert" className="text-sm text-brand-red-dark">
                Unable to load the data.{" "}
                <button
                    type="button"
                    onClick={() => {
                        setFailed(false);
                        setAttempt(attempt + 1);
                    }}
                    className="font-medium underline"
                >
                    Try again
                </button>
            </p>
        );
    }

    if (!data) {
        return (
            <p role="status" className="text-sm text-gray-700">
                Loading data...
            </p>
        );
    }

    // Triggers, conditions and outputs pass on what they got: shown once,
    // by an output as its result and by the others as their input.
    const repeats =
        showInput &&
        JSON.stringify(data.input) === JSON.stringify(data.output);
    const resultLabel = isFinal ? "Final result" : "Result";

    return (
        <div className="space-y-4">
            {showInput && !(isFinal && showResult && repeats) && (
                <div>
                    <h4 className="mb-1 text-sm font-medium">Input</h4>
                    <Value label={`Input of ${name}`} value={data.input} />
                </div>
            )}

            {showInput && data.condition && (
                <ConditionResult
                    condition={data.condition}
                    showFields={typeof message(data.input) !== "string"}
                />
            )}

            {showResult && (isFinal || !repeats) && (
                <div>
                    {showInput && (
                        <h4 className="mb-1 text-sm font-medium">
                            {resultLabel}
                        </h4>
                    )}
                    <Value
                        label={`${resultLabel} of ${name}`}
                        value={data.output}
                    />
                </div>
            )}
        </div>
    );
}
