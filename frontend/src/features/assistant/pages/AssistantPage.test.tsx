import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import { AxiosError, type AxiosResponse } from 'axios';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';

import * as assistantApi from '../../../api/assistantApi';
import { useAuthStore } from '../../auth/authStore';
import type { GenerationDetail } from '../types';
import AssistantPage from './AssistantPage';

vi.mock('../../../api/assistantApi');

// The canvas needs a real browser.
vi.mock('../components/AssistantGraphPreview', () => ({
    default: () => <div>Preview</div>,
}));

const api = vi.mocked(assistantApi);

const generation = (
    changes: Partial<GenerationDetail> = {},
): GenerationDetail => ({
    id: 'gen',
    status: 'completed',
    mode: 'generate',
    provider: 'anthropic',
    model: 'claude',
    input_tokens: 10,
    output_tokens: 5,
    estimated_cost_micros: 1000,
    applied_workflow_id: null,
    error_code: null,
    created_at: '2026-12-30T10:00:00Z',
    prompt: 'Sort my letters',
    source_workflow_id: null,
    source_revision: null,
    latency_ms: 100,
    result: {
        title: 'Letter sorter',
        summary: 'Sorts letters.',
        definition: { nodes: [], edges: [] } as never,
        configuration_hints: {},
        recommendations: [],
    },
    ...changes,
});

const page = <T,>(data: T[]) =>
    ({ data, current_page: 1, last_page: 1, total: data.length }) as never;

function show(...permissions: string[]) {
    useAuthStore.setState({
        user: {
            id: 1,
            name: 'Ann',
            email: 'a@example.com',
            theme: 'light',
            current_organization_id: 'org',
            organizations: [
                { id: 'org', name: 'Org', slug: 'org', role: '', permissions },
            ],
        },
    });

    render(
        <MemoryRouter initialEntries={['/assistant']}>
            <Routes>
                <Route path="/assistant" element={<AssistantPage />} />
                <Route path="*" element={<p>Another page</p>} />
            </Routes>
        </MemoryRouter>,
    );
}

async function submit() {
    await screen.findByRole('option', { name: /Claude/ });

    fireEvent.change(screen.getByLabelText('AI model'), {
        target: { value: '7' },
    });
    fireEvent.change(screen.getByLabelText('Organization AI credential'), {
        target: { value: 'key' },
    });
    fireEvent.change(screen.getByLabelText('Describe your requirements'), {
        target: { value: 'Sort my letters' },
    });
    fireEvent.click(screen.getByRole('checkbox'));
    fireEvent.click(
        screen.getByRole('button', { name: 'Generate AI proposal' }),
    );
}

const all = [
    'workflows.view',
    'workflows.create',
    'workflows.update',
    'workflows.execute',
    'integrations.view',
];

beforeEach(() => {
    api.getAssistantOptions.mockResolvedValue({
        models: [
            {
                id: 7,
                provider: 'anthropic',
                model: 'claude',
                name: 'Claude',
                max_output_tokens: 1000,
            },
        ],
        credentials: [{ id: 'key', provider: 'anthropic', name: 'My key' }],
        node_catalog: {},
    });
    api.getAssistantPrompts.mockResolvedValue(page([]));
    api.getAssistantWorkflows.mockResolvedValue(page([]));
    api.getGenerationHistory.mockResolvedValue(page([]));
    api.getAssistantUsage.mockResolvedValue({
        requests: 0,
        completed: 0,
        unknown: 0,
        input_tokens: 0,
        output_tokens: 0,
        estimated_cost_micros: 0,
    });
    api.createGeneration.mockResolvedValue({
        id: 'gen',
        status: 'queued',
        replayed: false,
    });
});

afterEach(() => {
    vi.useRealTimers();
    cleanup();
    vi.resetAllMocks();
    useAuthStore.setState({ user: null });
});

it('needs the permission to view workflows', () => {
    show('billing.view');

    expect(
        screen.getByText('You do not have access to the AI assistant.'),
    ).toBeTruthy();
    expect(api.getAssistantOptions).not.toHaveBeenCalled();
});

it('waits for the result and proposes its title as the name', async () => {
    api.getGeneration
        .mockResolvedValueOnce(generation({ status: 'queued', result: null }))
        .mockResolvedValue(generation());
    api.applyGeneration.mockResolvedValue({
        workflow_id: 'wf',
        replayed: false,
    });

    show(...all);
    await submit();

    expect(await screen.findByText('Waiting for AI worker...')).toBeTruthy();
    expect(api.createGeneration.mock.calls[0][1]).toMatchObject({
        mode: 'generate',
        model_id: 7,
        credential_id: 'key',
        prompt: 'Sort my letters',
        confirmed: true,
    });

    const name = await screen.findByLabelText<HTMLInputElement>(
        'Workflow name',
        {},
        { timeout: 4000 },
    );

    expect(name.value).toBe('Letter sorter');

    fireEvent.change(name, { target: { value: ' Post room ' } });
    fireEvent.click(
        screen.getByRole('button', { name: 'Create workflow draft' }),
    );

    expect(await screen.findByText('Another page')).toBeTruthy();
    expect(api.applyGeneration).toHaveBeenCalledWith('org', 'gen', 'Post room');
});

it('explains why the draft was not created', async () => {
    api.getGeneration.mockResolvedValue(generation());
    api.applyGeneration.mockRejectedValue(
        new AxiosError('failed', undefined, undefined, undefined, {
            status: 422,
            data: {
                message: 'The name is taken.',
                errors: { name: ['The name is taken.'] },
            },
        } as AxiosResponse),
    );

    show(...all);
    await submit();
    fireEvent.click(
        await screen.findByRole('button', { name: 'Create workflow draft' }),
    );

    expect((await screen.findByRole('alert')).textContent).toContain(
        'The name is taken.',
    );
});

it('keeps checking after the connection fails', async () => {
    api.getGeneration
        .mockRejectedValueOnce(new Error('offline'))
        .mockResolvedValue(generation());

    show(...all);
    await screen.findByRole('option', { name: /Claude/ });
    vi.useFakeTimers({ shouldAdvanceTime: true });
    await submit();

    expect(await screen.findByText(/Trying again/)).toBeTruthy();

    await act(() => vi.advanceTimersByTimeAsync(5000));

    await waitFor(() =>
        expect(screen.getByText('Sorts letters.')).toBeTruthy(),
    );
    expect(screen.queryByText(/Trying again/)).toBeNull();
});
