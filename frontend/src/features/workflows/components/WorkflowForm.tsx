import { useState, type FormEvent } from "react";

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
        } catch {
            setError("Unable to save workflow.");
        } finally {
            setLoading(false);
        }
    }

    return (
        <form
            onSubmit={handleSubmit}
            className="space-y-5 rounded-xl border bg-white p-6"
        >
            <div>
                <label className="mb-2 block text-sm font-medium">
                    Workflow name
                </label>

                <input
                    value={name}
                    onChange={(event) =>
                        setName(event.target.value)
                    }
                    minLength={3}
                    maxLength={150}
                    required
                    className="w-full rounded-lg border px-4 py-3 outline-none focus:ring-2 focus:ring-blue-500"
                    placeholder="Customer Support AI"
                />
            </div>

            <div>
                <label className="mb-2 block text-sm font-medium">
                    Description
                </label>

                <textarea
                    value={description}
                    onChange={(event) =>
                        setDescription(event.target.value)
                    }
                    maxLength={2000}
                    rows={4}
                    className="w-full rounded-lg border px-4 py-3 outline-none focus:ring-2 focus:ring-blue-500"
                    placeholder="Describe what this workflow does..."
                />
            </div>

            {error && (
                <p className="text-sm text-red-600">
                    {error}
                </p>
            )}

            <button
                disabled={loading}
                className="rounded-lg bg-blue-600 px-5 py-3 text-sm font-medium text-white disabled:opacity-50"
            >
                {loading ? "Saving..." : submitLabel}
            </button>
        </form>
    );
}
