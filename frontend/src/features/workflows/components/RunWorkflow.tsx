import { useRef, useState, type FormEvent } from "react";

import { isAxiosError } from "axios";
import { Play } from "lucide-react";
import { Link, useNavigate } from "react-router-dom";

import { workflowApi } from "../../../api/workflowApi";
import { PLAIN_BUTTON, PRIMARY_BUTTON } from "../../../utils/depth";
import { errorMessage } from "../../../utils/errorMessage";
import { shrinkImage } from "../../../utils/shrinkImage";
import type { Workflow } from "../types/workflow";
import {
    fieldLabel,
    guessFields,
    parseFields,
    type InputField,
} from "../utils/inputFields";
import RunField, { isKept, type FieldValue } from "./RunField";
import { uuid } from "../../../utils/network";

interface Props {
    workflow: Workflow;
    disabled?: boolean;
    className: string;
    label?: string;
    // The input to start from, such as that of an earlier run.
    loadInput?: () => Promise<unknown>;
}

const isObject = (value: unknown): value is Record<string, unknown> =>
    typeof value === "object" && value !== null && !Array.isArray(value);

/** An input as the values of the form. What doesn't fit is left empty. */
function toValues(fields: InputField[], input: Record<string, unknown>) {
    const values: Record<string, FieldValue | undefined> = {};

    for (const { name, type } of fields) {
        const value = input[name];

        if (value === undefined || value === null || value === "") continue;

        if (type === "image" ? isObject(value) : type === "text_file") {
            values[name] = { kept: value };
        } else if (type === "yes_no") {
            values[name] = value === true;
        } else if (type !== "image" && typeof value !== "object") {
            values[name] = String(value);
        }
    }

    return values;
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

interface Form {
    fields: InputField[];
    // Not set up on the trigger, but found in what the nodes read.
    guessed: boolean;
}

const NO_FORM: Form = { fields: [], guessed: false };

// The whole input can be 64 KiB.
const MAX_TEXT_FILE = 50 * 1024;

/** A problem to show as it is. */
class InputProblem extends Error {}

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
export default function RunWorkflow({
    workflow,
    disabled,
    className,
    label = "Run",
    loadInput,
}: Props) {
    const navigate = useNavigate();
    const dialog = useRef<HTMLDialogElement>(null);

    // Kept while no answer came, so trying again can't start a second run.
    const attempt = useRef<{ key: string; input: string } | null>(null);

    // What was changed in the form must survive closing it.
    const filled = useRef(false);

    // An image is uploaded once, or trying again would be a different run.
    const uploads = useRef(new WeakMap<File, Record<string, string>>());

    // The form of the published version. Null while it loads.
    const [form, setForm] = useState<Form | null>(null);
    const [values, setValues] = useState<Record<string, FieldValue | undefined>>(
        {}
    );
    const [asJson, setAsJson] = useState(false);
    const [input, setInput] = useState("{}");
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<{
        text: string;
        plan?: boolean;
    } | null>(null);

    if (!workflow.can.execute) return null;

    const published = workflow.published_version_id !== null;

    const showForm = !asJson && !!form?.fields.length;

    // A file box is empty when it is shown again, so its file must go too.
    const forgetFiles = () =>
        setValues((before) =>
            Object.fromEntries(
                Object.entries(before).filter(
                    ([, value]) => !(value instanceof File)
                )
            )
        );

    async function open() {
        setProblem(null);
        setForm(null);
        forgetFiles();
        dialog.current?.showModal();

        try {
            const [{ published_version: version }, last] = await Promise.all([
                workflowApi.get(workflow.id, workflow.organization_id),
                // Without it, the form is just empty.
                filled.current ? null : loadInput?.().catch(() => null),
            ]);

            if (isObject(last)) setInput(JSON.stringify(last, null, 2));

            if (!version) return setForm(NO_FORM);

            const trigger = version.definition.nodes.find(
                ({ type }) => type === "trigger"
            );
            const saved = parseFields(trigger?.data.input_fields);

            const next = saved.length
                ? { fields: saved, guessed: false }
                : { fields: guessFields(version.definition), guessed: true };

            if (isObject(last)) {
                filled.current = true;
                setValues(toValues(next.fields, last));
            }

            setForm(next);
        } catch {
            // The input can still be typed.
            setForm(NO_FORM);
        }
    }

    async function upload(file: File) {
        const known = uploads.current.get(file);

        if (known) return known;

        let image: Blob;

        try {
            image = await shrinkImage(file);
        } catch {
            throw new InputProblem(`"${file.name}" can't be read as an image.`);
        }

        const saved = await workflowApi
            .uploadImage(workflow.id, image, file.name, workflow.organization_id)
            .catch((error: unknown) => {
                throw new InputProblem(
                    errorMessage(error, "Unable to upload the image. Try again.")
                );
            });

        uploads.current.set(file, saved);

        return saved;
    }

    async function readForm({ fields, guessed }: Form) {
        const result: Record<string, unknown> = {};

        for (const { name, type } of fields) {
            const value = values[name];

            if (type === "yes_no") {
                result[name] = value === true;
            } else if (value instanceof File) {
                if (type === "image") {
                    result[name] = await upload(value);
                } else if (value.size > MAX_TEXT_FILE) {
                    throw new InputProblem(
                        `The file for ${fieldLabel(name)} must not be larger than 50 KB.`
                    );
                } else {
                    result[name] = await value.text();
                }
            } else if (isKept(value)) {
                result[name] = value.kept;
            } else if (value) {
                result[name] = type === "number" ? Number(value) : value;
            } else if (!guessed) {
                // Sent empty, as a mapping fails on a field that is missing.
                // A guessed one is optional only if a condition looks for it.
                result[name] =
                    type === "number" || type === "image" ? null : "";
            }
        }

        return result;
    }

    async function submit(event: FormEvent) {
        event.preventDefault();

        if (busy || !form) return;

        setBusy(true);
        setProblem(null);

        let value: Record<string, unknown> | null;

        try {
            value = showForm ? await readForm(form) : parseInput(input);

            if (!value) {
                throw new InputProblem(
                    'The input must be a JSON object, such as {"question": "Hi"}.'
                );
            }
        } catch (error) {
            setProblem({
                text:
                    error instanceof InputProblem
                        ? error.message
                        : "Unable to read the file. Choose it again.",
            });
            setBusy(false);

            return;
        }

        const sent = JSON.stringify(value);

        if (attempt.current?.input !== sent) {
            attempt.current = { key: uuid(), input: sent };
        }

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
                onClick={open}
                className={`inline-flex items-center gap-2 disabled:opacity-40 ${className}`}
            >
                <Play aria-hidden="true" size={16} />
                {label}
            </button>

            <dialog
                ref={dialog}
                aria-label="Run workflow"
                onCancel={(event) => busy && event.preventDefault()}
                className="surface m-auto w-[min(32rem,calc(100vw-2rem))] rounded-xl border border-slate-200 bg-white p-6 text-slate-900 shadow-xl backdrop:bg-black/50"
            >
                <form onSubmit={submit} className="space-y-4">
                    <h2 className="text-lg font-semibold">Run workflow</h2>

                    <p className="text-sm text-gray-600">
                        This runs the published version. Later changes are not
                        part of it until you publish them.
                    </p>

                    {!form && (
                        <p role="status" className="text-sm text-gray-600">
                            Loading the form...
                        </p>
                    )}

                    {showForm &&
                        form.fields.map((field) => (
                            <RunField
                                key={field.name}
                                field={field}
                                value={values[field.name]}
                                disabled={busy}
                                onChange={(value) =>
                                    setValues((before) => ({
                                        ...before,
                                        [field.name]: value,
                                    }))
                                }
                            />
                        ))}

                    {form && !showForm && (
                        <>
                            <label className="block text-sm font-medium">
                                Input data (JSON)
                                <textarea
                                    rows={6}
                                    spellCheck={false}
                                    value={input}
                                    disabled={busy}
                                    onChange={(event) =>
                                        setInput(event.target.value)
                                    }
                                    className="mt-2 w-full rounded-lg border border-slate-300 bg-white p-3 font-mono text-sm"
                                />
                            </label>

                            {!form.fields.length && (
                                <p className="text-sm text-gray-600">
                                    To get a form here, add input fields to the
                                    trigger and publish the workflow.
                                </p>
                            )}
                        </>
                    )}

                    {!!form?.fields.length && (
                        <button
                            type="button"
                            disabled={busy}
                            onClick={() => {
                                setProblem(null);
                                forgetFiles();
                                setAsJson(!asJson);
                            }}
                            className="text-sm font-medium text-brand-blue hover:text-brand-blue-dark"
                        >
                            {asJson ? "Use the form" : "Enter JSON instead"}
                        </button>
                    )}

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
                            disabled={busy || !form}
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
