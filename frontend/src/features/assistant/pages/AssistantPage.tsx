import { providerNames, type AiProvider } from '../../ai/types/ai';

import {
    useEffect,
    useRef,
    useState,
} from 'react';

import {
    useNavigate,
} from 'react-router-dom';

import {
    Sparkles,
} from 'lucide-react';

import {
    useAuthStore,
} from '../../auth/authStore';

import {
    createGeneration,
    getAssistantOptions,
    getAssistantPrompts,
    getAssistantUsage,
    getAssistantWorkflows,
    getGenerationHistory,
} from '../../../api/assistantApi';

import {
    formatMicros,
} from '../../billing/utils/billingFormat';

import {
    isGenerationPending,
    useGeneration,
} from '../hooks/useGeneration';

import { errorMessage } from '../../../utils/errorMessage';

import { uuid } from '../../../utils/network';

import GenerationResult
    from '../components/GenerationResult';

import PromptManager
    from '../components/PromptManager';

import type {
    AssistantMode,
    AssistantOptions,
    AssistantPrompt,
    AssistantUsage,
    GenerationRequest,
    GenerationSummary,
    SourceWorkflow,
} from '../types';

const modes: AssistantMode[] = [
    'generate',
    'review',
    'optimize',
];

function AssistantContent({
                              organizationId,

                              permissions,
                          }: {
    organizationId: string;

    permissions: string[];
}) {
    const navigate = useNavigate();

    const [mode, setMode] =
        useState<AssistantMode>('generate');

    const [prompt, setPrompt] = useState('');

    const [options, setOptions] =
        useState<AssistantOptions | null>(null);

    const [prompts, setPrompts] =
        useState<AssistantPrompt[]>([]);

    const [workflows, setWorkflows] =
        useState<SourceWorkflow[]>([]);

    const [modelId, setModelId] =
        useState<number | ''>('');

    const [credentialId, setCredentialId] =
        useState('');

    const [promptVersionId, setPromptVersionId] =
        useState('');

    const [workflowId, setWorkflowId] =
        useState('');

    const [confirmed, setConfirmed] =
        useState(false);

    const [generationId, setGenerationId] =
        useState<string | null>(null);

    const [history, setHistory] =
        useState<GenerationSummary[]>([]);

    const [usage, setUsage] =
        useState<AssistantUsage | null>(null);

    const [historyPage, setHistoryPage] =
        useState(1);

    const [lastPage, setLastPage] =
        useState(1);

    const [sourcePage, setSourcePage] =
        useState(1);

    const [sourceLastPage, setSourceLastPage] =
        useState(1);

    const [promptPage, setPromptPage] =
        useState(1);

    const [promptLastPage, setPromptLastPage] =
        useState(1);

    const [busy, setBusy] = useState(false);

    const [error, setError] =
        useState<string | null>(null);

    const [reload, setReload] = useState(0);

    const busyRef = useRef(false);

    const mounted = useRef(true);

    const requestKey = useRef<{
        hash: string;

        key: string;
    } | null>(null);

    const {
        generation,

        error: generationError,
    } = useGeneration(
        organizationId,

        generationId,
    );

    const canApply =
        permissions.includes('workflows.create');

    const canGenerate =
        permissions.includes('workflows.execute')
        && (mode === 'review' || canApply);

    useEffect(() => {
        mounted.current = true;

        return () => {
            mounted.current = false;
        };
    }, []);

    useEffect(() => {
        let active = true;

        getAssistantOptions(
            organizationId,
        )
            .then(data => {
                if (active) {
                    setOptions(data);
                }
            })
            .catch(() => {
                if (active) {
                    setError(
                        'Unable to load AI assistant options.',
                    );
                }
            });

        return () => {
            active = false;
        };
    }, [organizationId]);

    useEffect(() => {
        let active = true;

        Promise.all([
            getAssistantWorkflows(
                organizationId,

                sourcePage,
            ),

            getAssistantPrompts(
                organizationId,

                promptPage,
            ),
        ])
            .then(([sources, presets]) => {
                if (active) {
                    setWorkflows(sources.data);

                    setSourceLastPage(
                        sources.last_page,
                    );

                    setPrompts(presets.data);

                    setPromptLastPage(
                        presets.last_page,
                    );
                }
            })
            .catch(() => {
                if (active) {
                    setError(
                        'Unable to load workflows or prompt presets.',
                    );
                }
            });

        return () => {
            active = false;
        };
    }, [
        organizationId,

        reload,

        sourcePage,

        promptPage,
    ]);

    const status = generation?.status;

    useEffect(() => {
        let active = true;

        Promise.all([
            getGenerationHistory(organizationId, historyPage),
            getAssistantUsage(organizationId),
        ])
            .then(([records, currentUsage]) => {
                if (!active) return;

                setHistory(records.data);
                setLastPage(records.last_page);
                setUsage(currentUsage);
            })
            .catch(() => {
                if (active) {
                    setError('Unable to load generation history.');
                }
            });

        return () => {
            active = false;
        };
    }, [organizationId, historyPage, generationId, status]);

    const selectedModel =
        options?.models.find(
            model => Number(model.id) === modelId,
        );

    const availableCredentials =
        options?.credentials.filter(
            credential =>
                credential.provider
                === selectedModel?.provider,
        ) ?? [];

    async function submit() {
        if (
            busyRef.current ||
            !canGenerate ||
            !confirmed ||
            !prompt.trim() ||
            !modelId ||
            !credentialId
        ) {
            return;
        }

        const workflow = workflows.find(
            item => item.id === workflowId,
        );

        if (
            mode !== 'generate' &&
            !workflow
        ) {
            setError(
                'Select a source workflow.',
            );

            return;
        }

        const request: GenerationRequest = {
            mode,

            prompt,

            model_id: modelId,

            credential_id: credentialId,

            confirmed: true,

            ...(promptVersionId
                ? {
                    prompt_version_id:
                    promptVersionId,
                }
                : {}),

            ...(mode !== 'generate' && workflow
                ? {
                    workflow_id: workflow.id,

                    expected_revision:
                    workflow.revision,
                }
                : {}),
        };

        const hash = JSON.stringify(request);

        if (
            requestKey.current?.hash !== hash
        ) {
            requestKey.current = {
                hash,

                key: uuid(),
            };
        }

        busyRef.current = true;

        setBusy(true);

        setError(null);

        try {
            const result = await createGeneration(
                organizationId,

                request,

                requestKey.current.key,
            );

            if (mounted.current) {
                setGenerationId(result.id);

                requestKey.current = null;
            }
        } catch (failure) {
            if (mounted.current) {
                setError(
                    errorMessage(
                        failure,
                        'Generation request failed. Check your configuration and available AI budget.',
                    ),
                );
            }
        } finally {
            busyRef.current = false;

            setBusy(false);
        }
    }

    function workflowCreated(id: string) {
        if (mounted.current) {
            navigate(`/workflows/${id}/edit`);
        }
    }

    return (
        <main className="mx-auto max-w-7xl space-y-6 p-6">
            <header className="flex items-center gap-4">
                <div className="rounded-xl bg-brand-blue/10 p-3 text-brand-blue">
                    <Sparkles size={28} />
                </div>

                <div>
                    <h1 className="text-3xl font-bold">
                        AI Workflow Assistant
                    </h1>

                    <p className="text-slate-500">
                        Generate, review and improve your automations.
                    </p>
                </div>
            </header>

            {usage && (
                <div className="grid gap-3 md:grid-cols-3">
                    {[
                        [
                            'Monthly requests',

                            usage.requests.toLocaleString(),
                        ],

                        [
                            'AI tokens',

                            (
                                usage.input_tokens +
                                usage.output_tokens
                            ).toLocaleString(),
                        ],

                        [
                            'Estimated AI cost',

                            formatMicros(
                                usage.estimated_cost_micros,
                            ),
                        ],
                    ].map(([label, value]) => (
                        <div
                            key={label}
                            className="rounded-xl border border-slate-200 bg-white p-4"
                        >
                            <p className="text-sm text-slate-500">
                                {label}
                            </p>

                            <p className="mt-1 text-2xl font-semibold">
                                {value}
                            </p>
                        </div>
                    ))}
                </div>
            )}

            {error && (
                <p
                    role="alert"
                    className="rounded-lg bg-brand-red-light p-4 text-brand-red-dark"
                >
                    {error}
                </p>
            )}

            <section className="space-y-4 rounded-xl border border-slate-200 bg-white p-6">
                <div className="flex flex-wrap gap-2">
                    {modes.map(item => (
                        <button
                        key={item}
                     onClick={() => {
                         setMode(item);

                         setConfirmed(false);
                     }}
                     className={`rounded-lg px-4 py-2 capitalize ${
                         mode === item
                             ? 'bg-brand-blue text-white'
                             : 'bg-slate-100 text-slate-700'
                     }`}
                >
                    {item}
                </button>
                ))}
            </div>

            {mode !== 'generate' && (
                <div className="space-y-2">
                    <label className="text-sm font-medium">
                        Source workflow
                    </label>

                    <select
                        value={workflowId}
                        onChange={event =>
                            setWorkflowId(event.target.value)
                        }
                        className="w-full rounded-lg border border-slate-200 p-3"
                    >
                        <option value="">
                            Select workflow
                        </option>

                        {workflows.map(workflow => (
                            <option
                                key={workflow.id}
                                value={workflow.id}
                            >
                                {workflow.name} — revision{' '}
                                {workflow.revision}
                            </option>
                        ))}
                    </select>

                    <div className="flex gap-3 text-sm">
                        <button
                            className="disabled:opacity-40"
                            disabled={sourcePage <= 1}
                            onClick={() => {
                                setSourcePage(sourcePage - 1);

                                setWorkflowId('');
                            }}
                        >
                            Previous
                        </button>

                        <span>
                {sourcePage}/{sourceLastPage}
              </span>

                        <button
                            className="disabled:opacity-40"
                            disabled={sourcePage >= sourceLastPage}
                            onClick={() => {
                                setSourcePage(sourcePage + 1);

                                setWorkflowId('');
                            }}
                        >
                            Next
                        </button>
                    </div>
                </div>
            )}

            <div className="grid gap-3 md:grid-cols-2">
                <label className="text-sm font-medium">
                    AI model

                    <select
                        value={modelId}
                        onChange={event => {
                            setModelId(
                                event.target.value
                                    ? Number(event.target.value)
                                    : '',
                            );

                            setCredentialId('');
                        }}
                        className="mt-1 w-full rounded-lg border border-slate-200 p-3"
                    >
                        <option value="">
                            Select AI model
                        </option>

                        {options?.models.map(model => (
                            <option
                                key={model.id}
                                value={model.id}
                            >
                                {providerNames[model.provider as AiProvider] ?? model.provider} — {model.name}
                            </option>
                        ))}
                    </select>
                </label>

                <label className="text-sm font-medium">
                    Organization AI credential

                    <select
                        value={credentialId}
                        onChange={event =>
                            setCredentialId(
                                event.target.value,
                            )
                        }
                        className="mt-1 w-full rounded-lg border border-slate-200 p-3"
                    >
                        <option value="">
                            Select credential
                        </option>

                        {availableCredentials.map(item => (
                            <option
                                key={item.id}
                                value={item.id}
                            >
                                {item.name}
                            </option>
                        ))}
                    </select>
                </label>
            </div>

            <label className="block text-sm font-medium">
                Prompt preset

                <select
                    value={promptVersionId}
                    onChange={event =>
                        setPromptVersionId(
                            event.target.value,
                        )
                    }
                    className="mt-1 w-full rounded-lg border border-slate-200 p-3"
                >
                    <option value="">
                        Default assistant guidance
                    </option>

                    {prompts.map(item => (
                        <option
                            key={item.version_id}
                            value={item.version_id}
                        >
                            {item.name} — v{item.version}
                        </option>
                    ))}
                </select>
            </label>

            <div className="flex gap-3 text-sm">
                <button
                    className="disabled:opacity-40"
                    disabled={promptPage <= 1}
                    onClick={() => {
                        setPromptPage(promptPage - 1);

                        setPromptVersionId('');
                    }}
                >
                    Previous presets
                </button>

                <span>
            {promptPage}/{promptLastPage}
          </span>

                <button
                    className="disabled:opacity-40"
                    disabled={promptPage >= promptLastPage}
                    onClick={() => {
                        setPromptPage(promptPage + 1);

                        setPromptVersionId('');
                    }}
                >
                    Next presets
                </button>
            </div>

            <label className="block text-sm font-medium">
                Describe your requirements

                <textarea
                    value={prompt}
                    maxLength={6000}
                    rows={7}
                    onChange={event => {
                        setPrompt(event.target.value);

                        setConfirmed(false);
                    }}
                    placeholder="Create an automation that analyzes feedback and notifies the support team..."
                    className="mt-2 w-full rounded-lg border border-slate-200 p-4"
                />
            </label>

            <p className="text-right text-xs text-slate-500">
                {prompt.length}/6000
            </p>

            <label className="flex items-start gap-2 text-sm text-slate-500">
                <input
                    type="checkbox"
                    checked={confirmed}
                    onChange={event =>
                        setConfirmed(event.target.checked)
                    }
                />

                I understand that this request will be sent to
                the selected AI provider and may consume AI usage.
                I have not included passwords or API keys.
            </label>

            <button
                disabled={
                    busy ||
                    !canGenerate ||
                    !confirmed ||
                    !prompt.trim() ||
                    !modelId ||
                    !credentialId ||
                    (
                        generation !== null &&
                        isGenerationPending(
                            generation.status,
                        )
                    )
                }
                onClick={submit}
                className="rounded-lg bg-brand-blue hover:bg-brand-blue-dark px-5 py-3 font-medium text-white disabled:opacity-50"
            >
                {busy
                    ? 'Submitting...'
                    : 'Generate AI proposal'}
            </button>
        </section>

{generationError && (
        <p role="alert" className="text-brand-red-dark">
            {generationError}
        </p>
    )}

{generation && (
        <GenerationResult
            key={generation.id}
            organizationId={organizationId}
            generation={generation}
            canApply={canApply}
            onApplied={workflowCreated}
        />
    )}

    <section className="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <h2 className="border-b border-slate-200 p-5 text-lg font-semibold">
            Generation history
        </h2>

        <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
                <thead className="bg-slate-50">
                <tr>
                    <th className="p-3">Mode</th>

                    <th className="p-3">Model</th>

                    <th className="p-3">Status</th>

                    <th className="p-3">Cost</th>

                    <th className="p-3">Date</th>

                    <th className="p-3">Action</th>
                </tr>
                </thead>

                <tbody>
                {history.map(item => (
                    <tr
                        key={item.id}
                        className="border-t border-slate-200"
                    >
                        <td className="p-3 capitalize">
                            {item.mode}
                        </td>

                        <td className="p-3">
                            {item.model}
                        </td>

                        <td className="p-3 capitalize">
                            {item.status}
                        </td>

                        <td className="p-3">
                            {item.estimated_cost_micros !== null
                                ? formatMicros(
                                    item.estimated_cost_micros,
                                )
                                : '—'}
                        </td>

                        <td className="p-3">
                            {new Date(
                                item.created_at,
                            ).toLocaleString()}
                        </td>

                        <td className="p-3">
                            <button
                                onClick={() =>
                                    setGenerationId(item.id)
                                }
                                className="text-brand-blue"
                            >
                                View
                            </button>
                        </td>
                    </tr>
                ))}

                {!history.length && (
                    <tr>
                        <td
                            colSpan={6}
                            className="p-6 text-center text-slate-500"
                        >
                            No generation requests yet.
                        </td>
                    </tr>
                )}
                </tbody>
            </table>
        </div>

        <div className="flex justify-center gap-4 border-t border-slate-200 p-4">
            <button
                className="disabled:opacity-40"
                disabled={historyPage <= 1}
                onClick={() =>
                    setHistoryPage(historyPage - 1)
                }
            >
                Previous
            </button>

            <span>
            {historyPage}/{lastPage}
          </span>

            <button
                className="disabled:opacity-40"
                disabled={historyPage >= lastPage}
                onClick={() =>
                    setHistoryPage(historyPage + 1)
                }
            >
                Next
            </button>
        </div>
    </section>

{permissions.includes('workflows.update') && (
        <PromptManager
            organizationId={organizationId}
            prompts={prompts}
            onChanged={() => {
                setPromptVersionId('');

                setReload(
                    value => value + 1,
                );
            }}
        />
    )}
</main>
);
}

export default function AssistantPage() {
    const user = useAuthStore(
        state => state.user,
    );

    const organizationId =
        user?.current_organization_id ??
        user?.organizations?.[0]?.id;

    const organization =
        user?.organizations?.find(
            item => item.id === organizationId,
        );

    const permissions =
        organization?.permissions ?? [];

    if (
        !organizationId ||
        !permissions.includes('workflows.view')
    ) {
        return (
            <p>You do not have access to the AI assistant.</p>
        );
    }

    return (
        <AssistantContent
            key={organizationId}
            organizationId={organizationId}
            permissions={permissions}
        />
    );
}