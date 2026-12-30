import {
    useEffect,
    useState,
} from 'react';

import {
    getGeneration,
} from '../../../api/assistantApi';

import type {
    GenerationDetail,
    GenerationStatus,
} from '../types';

export function isGenerationPending(
    status: GenerationStatus,
): boolean {
    return (
        status === 'queued' ||
        status === 'running'
    );
}

export function useGeneration(
    organizationId: string,
    generationId: string | null,
) {
    // Kept with its ID, so it isn't shown for another one.
    const [state, setState] = useState<{
        id: string;
        generation: GenerationDetail | null;
        error: string | null;
    } | null>(null);

    useEffect(() => {
        if (!generationId) return;

        const id = generationId;
        let active = true;
        let timer: number | undefined;

        async function poll() {
            try {
                const generation = await getGeneration(organizationId, id);

                if (!active) return;

                setState({ id, generation, error: null });

                if (isGenerationPending(generation.status)) {
                    timer = window.setTimeout(poll, 2000);
                }
            } catch {
                if (!active) return;

                // The connection may be back in a moment.
                setState((current) => ({
                    id,
                    generation:
                        current?.id === id ? current.generation : null,
                    error: 'Unable to load generation status. Trying again...',
                }));

                timer = window.setTimeout(poll, 5000);
            }
        }

        void poll();

        return () => {
            active = false;
            window.clearTimeout(timer);
        };
    }, [organizationId, generationId]);

    const current = state?.id === generationId ? state : null;

    return {
        generation: current?.generation ?? null,
        error: current?.error ?? null,
    };
}
