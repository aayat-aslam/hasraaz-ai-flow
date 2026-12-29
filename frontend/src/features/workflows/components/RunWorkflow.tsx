import { useRef, useState, type FormEvent } from "react";

import { isAxiosError } from "axios";
import { Play } from "lucide-react";
import { Link, useNavigate } from "react-router-dom";

import { workflowApi } from "../../../api/workflowApi";
import { PLAIN_BUTTON, PRIMARY_BUTTON } from "../../../utils/depth";
import { errorMessage } from "../../../utils/errorMessage";
import type { Workflow } from "../types/workflow";

interface Props {
    workflow: Workflow;
    disabled?: boolean;
    className: string;
}

function parseInput(text: string): Record<string, unknown> | null {
    try {
        const value: unknown = JSON.parse(text.trim() || "{}");

        return typeof value === "object" && value && !Array.isArray(value)
            ? (value as Record<string, unknown>)
            : null;
    } catch {
        return null;
    }
}

function runProblem(error: unknown) {
    const answer = isAxiosError<{ message?: string }>(error)
        ? error.response
        : undefined;

    // No plan, or a limit of the plan reached.
    if (answer?.status === 402 || answer?.status === 429) {
        return {
            text: answer.data?.message || "Your plan doesn't allow this run.",
            plan: answer.status === 402,
        };
    }

    if (answer?.status === 409) {
        return {
            text: "The published version is started by its webhook or schedule. To run it by hand, set its trigger to manual and publish it again.",
        };
    }

    return { text: errorMessage(error, "Unable to start the workflow.") };
}

/** Asks for the input, starts the published version and opens its monitor. */
export default function RunWorkflow({ workflow, disabled, className }: Props) {
    const navigate = useNavigate();
    const dialog = useRef<HTMLDialogElement>(null);

    // Kept while no answer came, so trying again can't start a second run.
    const attempt = useRef<{ key: string; input: string } | null>(null);

    const [input, setInput] = useState("{}");
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<{
        text: string;
        plan?: boolean;
    } | null>(null);

    if (!workflow.can.execute) return null;

    const published = workflow.published_version_id !== null;

    async function submit(event: FormEvent) {
        event.preventDefault();

        if (busy) return;

        const value = parseInput(input);

        if (!value) {
            setProblem({
                text: 'The input must be a JSON object, such as {"question": "Hi"}.',
            });

            return;
        }

        if (attempt.current?.input !== input) {
            attempt.current = { key: crypto.randomUUID(), input };
        }

        setBusy(true);
        setProblem(null);

        try {
            const execution = await workflowApi.run(
                workflow.id,
                value,
                attempt.current.key,
                workflow.organization_id
            );

            attempt.current = null;
            navigate(`/executions/${execution.id}/monitor`);
        } catch (error) {
            if (isAxiosError(error) && error.response) attempt.current = null;

            setProblem(runProblem(error));
            setBusy(false);
        }
    }

    return (
        <>
            <button
                type="button"
                disabled={disabled || !published}
                title={
                    published
                        ? "Run the published version"
                        : "Publish the workflow to run it"
                }
                onClick={() => {
                    setProblem(null);
                    dialog.current?.showModal();
                }}
                className={`inline-flex items-center gap-2 disabled:opacity-40 ${className}`}
            >
                <Play aria-hidden="true" size={16} />
                Run
            </button>

            <dialog
                ref={dialog}
                aria-label="Run workflow"
                onCancel={(event) => busy && event.preventDefault()}
                className="m-auto w-[min(32rem,calc(100vw-2rem))] rounded-xl border border-slate-200 bg-white p-6 text-slate-900 shadow-xl backdrop:bg-black/50"
            >
                <form onSubmit={submit} className="space-y-4">
                    <h2 className="text-lg font-semibold">Run workflow</h2>

                    <p className="text-sm text-gray-600">
                        This runs the published version. Later changes are not
                        part of it until you publish them.
                    </p>

                    <label className="block text-sm font-medium">
                        Input data (JSON)
                        <textarea
                            rows={6}
                            spellCheck={false}
                            value={input}
                            disabled={busy}
                            onChange={(event) => setInput(event.target.value)}
                            className="mt-2 w-full rounded-lg border border-slate-300 bg-white p-3 font-mono text-sm"
                        />
                    </label>

                    {problem && (
                        <p
                            role="alert"
                            className="rounded-lg bg-brand-red-light p-3 text-sm text-brand-red-dark"
                        >
                            {problem.text}{" "}
                            {problem.plan && (
                                <Link to="/pricing" className="underline">
                                    View plans
                                </Link>
                            )}
                        </p>
                    )}

                    <div className="flex justify-end gap-3 pb-1">
                        <button
                            type="button"
                            disabled={busy}
                            onClick={() => dialog.current?.close()}
                            className={`rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium disabled:opacity-50 ${PLAIN_BUTTON}`}
                        >
                            Close
                        </button>

                        <button
                            disabled={busy}
                            className={`rounded-lg bg-brand-blue px-4 py-2 text-sm font-medium text-white hover:bg-brand-blue-dark disabled:opacity-50 ${PRIMARY_BUTTON}`}
                        >
                            {busy ? "Starting..." : "Start run"}
                        </button>
                    </div>
                </form>
            </dialog>
        </>
    );
}
