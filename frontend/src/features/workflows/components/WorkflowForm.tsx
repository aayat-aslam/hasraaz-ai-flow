import { useState, type FormEvent } from "react";

import GlassCard from "../../../components/GlassCard";
import { PRIMARY_BUTTON } from "../../../utils/depth";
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
        <GlassCard colour="var(--color-brand-blue)" className="p-6">
            <form onSubmit={handleSubmit} className="space-y-5">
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
                        className="w-full rounded-lg border border-slate-300 bg-white px-4 py-3 shadow-[inset_0_2px_4px_rgb(0_0_0/0.1)] outline-none focus:ring-2 focus:ring-brand-blue"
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
                        className="w-full rounded-lg border border-slate-300 bg-white px-4 py-3 shadow-[inset_0_2px_4px_rgb(0_0_0/0.1)] outline-none focus:ring-2 focus:ring-brand-blue"
                        placeholder="Describe what this workflow does..."
                    />
                </div>

                {error && (
                    <div
                        role="alert"
                        className="rounded-lg bg-brand-red-light p-3 text-sm text-brand-red-dark"
                    >
                        {error}
                    </div>
                )}

                <button
                    disabled={loading}
                    className={`rounded-lg bg-brand-blue px-5 py-3 text-sm font-medium text-white hover:bg-brand-blue-dark disabled:opacity-50 ${PRIMARY_BUTTON}`}
                >
                    {loading ? "Saving..." : submitLabel}
                </button>
            </form>
        </GlassCard>
    );
}
