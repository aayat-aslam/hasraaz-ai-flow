import {
    useState,
} from 'react';

import {
    archiveAssistantPrompt,
    createAssistantPrompt,
    createPromptVersion,
    getPromptHistory,
} from '../../../api/assistantApi';

import { askUser } from '../../../utils/dialog';
import { errorMessage } from '../../../utils/errorMessage';

import type {
    AssistantPrompt,
} from '../types';

interface Props {
    organizationId: string;

    prompts: AssistantPrompt[];

    onChanged: () => void;
}

export default function PromptManager({
                                          organizationId,
                                          prompts,
                                          onChanged,
                                      }: Props) {
    const [selected, setSelected] =
        useState<AssistantPrompt | null>(null);

    const [name, setName] = useState('');

    const [instructions, setInstructions] =
        useState('');

    const [history, setHistory] =
        useState<Array<{
            id: string;

            version: number;

            created_at: string;
        }> | null>(null);

    const [busy, setBusy] = useState(false);

    const [error, setError] =
        useState<string | null>(null);

    async function operation(
        callback: () => Promise<void>,
    ) {
        setBusy(true);

        setError(null);

        try {
            await callback();
        } catch (failure) {
            setError(
                errorMessage(
                    failure,
                    'Unable to complete prompt operation.',
                ),
            );
        } finally {
            setBusy(false);
        }
    }

    return (
        <section className="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
            <h2 className="text-lg font-semibold">
                Prompt presets
            </h2>

            {prompts.map(prompt => (
                <div
                    key={prompt.id}
                    className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 p-3"
                >
                    <div>
                        <p className="font-medium">
                            {prompt.name}
                        </p>

                        <p className="text-xs text-slate-500">
                            Version {prompt.version}
                        </p>
                    </div>

                    <div className="flex gap-3 text-sm">
                        <button
                            disabled={busy}
                            onClick={() => {
                                setSelected(prompt);

                                // It belongs to the preset chosen before.
                                setHistory(null);

                                setInstructions('');

                                void operation(async () => {
                                    const result = await getPromptHistory(
                                        organizationId,

                                        prompt.id,
                                    );

                                    setHistory(result.data);
                                });
                            }}
                            className="text-brand-blue"
                        >
                            Versions
                        </button>

                        <button
                            disabled={busy}
                            onClick={async () => {
                                if (!(await askUser({
                                    title: 'Archive this prompt preset?',
                                    subject: prompt.name,
                                    text: 'It can no longer be chosen in the AI Assistant.',
                                    action: 'Archive',
                                    tone: 'danger',
                                }))) {
                                    return;
                                }

                                void operation(async () => {
                                    await archiveAssistantPrompt(
                                        organizationId,

                                        prompt.id,
                                    );

                                    setSelected(null);

                                    setHistory(null);

                                    onChanged();
                                });
                            }}
                            className="text-brand-red-dark"
                        >
                            Archive
                        </button>
                    </div>
                </div>
            ))}

            {selected && history && (
                <div className="rounded-lg bg-slate-50 p-3">
                    <p className="font-medium">
                        {selected.name} — version history
                    </p>

                    {history.map(item => (
                        <p
                            key={item.id}
                            className="mt-1 text-sm"
                        >
                            v{item.version} ·{' '}
                            {new Date(
                                item.created_at,
                            ).toLocaleString()}
                        </p>
                    ))}
                </div>
            )}

            <h3 className="font-medium">
                {selected
                    ? 'Create new prompt version'
                    : 'Create prompt preset'}
            </h3>

            {!selected && (
                <input
                    value={name}
                    maxLength={150}
                    placeholder="Preset name"
                    onChange={event =>
                        setName(event.target.value)
                    }
                    className="w-full rounded-lg border border-slate-200 p-3"
                />
            )}

            <textarea
                value={instructions}
                maxLength={3000}
                rows={5}
                placeholder="Provide reusable workflow design guidance..."
                onChange={event =>
                    setInstructions(event.target.value)
                }
                className="w-full rounded-lg border border-slate-200 p-3"
            />

            <div className="flex gap-3">
                <button
                    disabled={
                        busy ||
                        !instructions.trim() ||
                        (!selected && !name.trim())
                    }
                    onClick={() =>
                        void operation(async () => {
                            if (selected) {
                                await createPromptVersion(
                                    organizationId,

                                    selected.id,

                                    selected.version,

                                    instructions,
                                );
                            } else {
                                await createAssistantPrompt(
                                    organizationId,

                                    name,

                                    instructions,
                                );
                            }

                            setSelected(null);

                            setHistory(null);

                            setInstructions('');

                            setName('');

                            onChanged();
                        })
                    }
                    className="rounded-lg bg-brand-blue hover:bg-brand-blue-dark px-4 py-2 text-white disabled:opacity-50"
                >
                    Save preset
                </button>

                {selected && (
                    <button
                        onClick={() => {
                            setSelected(null);

                            setHistory(null);

                            setInstructions('');
                        }}
                    >
                        Cancel
                    </button>
                )}
            </div>

            {error && (
                <p role="alert" className="text-brand-red-dark">
                    {error}
                </p>
            )}
        </section>
    );
}
