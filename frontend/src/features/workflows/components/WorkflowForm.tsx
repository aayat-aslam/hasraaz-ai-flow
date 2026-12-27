import { useState, type FormEvent } from "react";

import { errorMessage } from "../../../utils/errorMessage";

interface Props {
    initialName?: string;
    initialDescription?: string;
    submitLabel: string;
    onSubmit: (
        name: string,
        description: string
    ) => Promise<void>;
}

export default function WorkflowForm({
                                         initialName = "",
                                         initialDescription = "",
                                         submitLabel,
                                         onSubmit,
                                     }: Props) {
    const [name, setName] = useState(initialName);
    const [description, setDescription] =
        useState(initialDescription);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState("");

    async function handleSubmit(
        event: FormEvent<HTMLFormElement>
    ) {
        event.preventDefault();

        setError("");
        setLoading(true);

        try {
            await onSubmit(name, description);
        } catch (error) {
            setError(
                errorMessage(error, "Unable to save workflow.")
            );
        } finally {
            setLoading(false);
        }
    }

    return (
        <form
            onSubmit={handleSubmit}
            className="space-y-5 rounded-xl border border-slate-200 bg-white p-6"
        >
            <div>
                <label
                    htmlFor="workflow-name"
                    className="mb-2 block text-sm font-medium"
                >
                    Workflow name
                </label>

                <input
                    id="workflow-name"
                    value={name}
                    onChange={(event) =>
                        setName(event.target.value)
                    }
                    minLength={3}
                    maxLength={150}
                    required
                    className="w-full rounded-lg border border-slate-300 px-4 py-3 outline-none focus:ring-2 focus:ring-brand-blue"
                    placeholder="Customer Support AI"
                />
            </div>

            <div>
                <label
                    htmlFor="workflow-description"
                    className="mb-2 block text-sm font-medium"
                >
                    Description
                </label>

                <textarea
                    id="workflow-description"
                    value={description}
                    onChange={(event) =>
                        setDescription(event.target.value)
                    }
                    maxLength={2000}
                    rows={4}
                    className="w-full rounded-lg border border-slate-300 px-4 py-3 outline-none focus:ring-2 focus:ring-brand-blue"
                    placeholder="Describe what this workflow does..."
                />
            </div>

            {error && (
                <p className="text-sm text-brand-red-dark">
                    {error}
                </p>
            )}

            <button
                disabled={loading}
                className="rounded-lg bg-brand-blue px-5 py-3 text-sm font-medium text-white disabled:opacity-50"
            >
                {loading ? "Saving..." : submitLabel}
            </button>
        </form>
    );
}
