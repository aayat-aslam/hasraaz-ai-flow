import {
    useRef,
    useState,
} from 'react';

import {
    applyGeneration,
} from '../../../api/assistantApi';

import {
    formatMicros,
} from '../../billing/utils/billingFormat';

import type {
    GenerationDetail,
} from '../types';

import { errorMessage } from '../../../utils/errorMessage';

import AssistantGraphPreview
    from './AssistantGraphPreview';

const failures: Record<string, string> = {
    PRE_SUBMISSION_REJECTED:
        'The request was not sent. Check the AI key, the model and your plan\'s AI limits, then try again.',
    INVALID_GENERATED_GRAPH:
        'The AI answer was not a usable workflow. Try again or describe it in more detail.',
    PROVIDER_OUTCOME_UNKNOWN:
        'The AI provider gave no usable answer.',
    WORKER_LEASE_EXPIRED:
        'The request was interrupted.',
    PROVIDER_HTTP_401:
        'The AI provider rejected the API key. Check it under AI Providers.',
    PROVIDER_HTTP_402:
        'Your account with the AI provider has no credit left, or its plan does not include this.',
    PROVIDER_LOCATION_MISSING:
        'The AI key has no valid Azure resource name or AWS region. Connect it again under AI Providers.',
    PROVIDER_HTTP_403:
        'The AI provider rejected the API key. Check it under AI Providers.',
    PROVIDER_HTTP_404:
        'The AI provider does not offer this model to your account.',
    PROVIDER_HTTP_429:
        'The AI provider\'s rate limit or quota was reached. Try again later.',
};

function failureMessage(code: string | null): string {
    return failures[code ?? ''] ?? 'The AI provider refused the request.';
}

interface Props {
    organizationId: string;

    generation: GenerationDetail;

    canApply: boolean;

    onApplied: (
        workflowId: string,
    ) => void;
}

export default function GenerationResult({
                                             organizationId,
                                             generation,
                                             canApply,
                                             onApplied,
                                         }: Props) {
    const [busy, setBusy] = useState(false);

    // Another workflow can already have the proposed name. The result comes
    // later than the card, so this is only what the user typed.
    const [typedName, setName] =
        useState<string | null>(null);

    const name = typedName ?? generation.result?.title ?? '';

    const [error, setError] =
        useState<string | null>(null);

    const busyRef = useRef(false);

    async function apply() {
        if (
            busyRef.current ||
            !canApply
        ) {
            return;
        }

        busyRef.current = true;

        setBusy(true);

        setError(null);

        try {
            const result = await applyGeneration(
                organizationId,

                generation.id,

                name.trim(),
            );

            onApplied(result.workflow_id);
        } catch (failure) {
            setError(
                errorMessage(
                    failure,
                    'Unable to create workflow draft.',
                ),
            );
        } finally {
            busyRef.current = false;

            setBusy(false);
        }
    }

    if (
        generation.status === 'queued' ||
        generation.status === 'running'
    ) {
        return (
            <div
                role="status"
                className="rounded-xl border border-slate-200 bg-white p-8 text-center"
            >
                <div className="mx-auto mb-4 h-8 w-8 animate-spin rounded-full border-4 border-brand-blue/20 border-t-brand-blue" />

                <p className="font-medium">
                    {generation.status === 'queued'
                        ? 'Waiting for AI worker...'
                        : 'Generating workflow proposal...'}
                </p>
            </div>
        );
    }

    if (generation.status !== 'completed') {
        return (
            <div className="rounded-xl border border-brand-amber bg-brand-amber/20 p-5">
                <h2 className="font-semibold">
                    Generation {generation.status}
                </h2>

                <p className="mt-2 text-sm">
                    {failureMessage(generation.error_code)}
                </p>

                {generation.status === 'unknown' && (
                    <p className="mt-2 text-sm">
                        The provider may have processed this
                        request. Usage remains reserved until
                        reconciled.
                    </p>
                )}
            </div>
        );
    }

    const result = generation.result;

    if (!result) {
        return (
            <p>Generation result is unavailable.</p>
        );
    }

    return (
        <section className="space-y-5 rounded-xl border border-slate-200 bg-white p-6">
            <div>
                <h2 className="text-xl font-semibold">
                    {result.title}
                </h2>

                <p className="mt-2 text-slate-500">
                    {result.summary}
                </p>
            </div>

            {generation.source_revision !== null && (
                <p className="text-xs text-slate-500">
                    Based on source workflow revision{' '}
                    {generation.source_revision}.
                </p>
            )}

            {result.definition && (
                <AssistantGraphPreview
                    graph={result.definition}
                />
            )}

            {Object.keys(
                result.configuration_hints,
            ).length > 0 && (
                <div>
                    <h3 className="mb-3 font-semibold">
                        Configuration guidance
                    </h3>

                    <div className="space-y-2">
                        {Object.entries(
                            result.configuration_hints,
                        ).map(([key, hint]) => (
                            <div
                                key={key}
                                className="rounded-lg border border-slate-200 p-3 text-sm"
                            >
                                <p className="font-medium">
                                    {result.definition?.nodes.find(
                                        node => node.id === key,
                                    )?.data.label as string ?? key}
                                </p>

                                <p className="mt-1 text-slate-500">
                                    {hint}
                                </p>
                            </div>
                        ))}
                    </div>
                </div>
            )}

            <div>
                <h3 className="mb-3 font-semibold">
                    Recommendations
                </h3>

                {result.recommendations.map(
                    (recommendation, index) => (
                        <div
                            key={index}
                            className="mb-2 rounded-lg bg-slate-50 p-3"
                        >
                            <p className="text-xs font-medium uppercase text-brand-blue">
                                {recommendation.category}
                            </p>

                            <p className="mt-1 text-sm">
                                {recommendation.message}
                            </p>
                        </div>
                    ),
                )}
            </div>

            <div className="grid gap-3 border-t border-slate-200 pt-4 md:grid-cols-3">
                <div>
                    <p className="text-sm text-slate-500">
                        Input tokens
                    </p>

                    <p className="font-semibold">
                        {generation.input_tokens ?? 'Unknown'}
                    </p>
                </div>

                <div>
                    <p className="text-sm text-slate-500">
                        Output tokens
                    </p>

                    <p className="font-semibold">
                        {generation.output_tokens ?? 'Unknown'}
                    </p>
                </div>

                <div>
                    <p className="text-sm text-slate-500">
                        Estimated cost
                    </p>

                    <p className="font-semibold">
                        {generation.estimated_cost_micros !== null
                            ? formatMicros(
                                generation.estimated_cost_micros,
                            )
                            : 'Unknown'}
                    </p>
                </div>
            </div>

            {result.definition && (
                <p className="rounded-lg bg-brand-amber/20 p-3 text-sm text-slate-900">
                    Review the graph and configure all required
                    nodes before publishing.
                </p>
            )}

            {result.definition && canApply && !generation.applied_workflow_id && (
                <label className="block text-sm font-medium">
                    Workflow name

                    <input
                        value={name}
                        maxLength={150}
                        onChange={event => setName(event.target.value)}
                        className="mt-1 w-full rounded-lg border border-slate-200 p-3"
                    />
                </label>
            )}

            {result.definition && canApply && (
                <button
                    onClick={apply}
                    disabled={busy}
                    className="rounded-lg bg-brand-blue hover:bg-brand-blue-dark px-5 py-3 font-medium text-white disabled:opacity-50"
                >
                    {busy
                        ? 'Creating draft...'
                        : generation.applied_workflow_id
                            ? 'Open created workflow'
                            : 'Create workflow draft'}
                </button>
            )}

            {error && (
                <p role="alert" className="text-brand-red-dark">
                    {error}
                </p>
            )}
        </section>
    );
}