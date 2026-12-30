import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { AxiosError, type AxiosResponse } from 'axios';
import { afterEach, expect, it, vi } from 'vitest';

import * as assistantApi from '../../../api/assistantApi';
import PromptManager from './PromptManager';

vi.mock('../../../api/assistantApi');

const api = vi.mocked(assistantApi);

const refused = (message: string) =>
    new AxiosError('failed', undefined, undefined, undefined, {
        status: 422,
        data: { message, errors: { name: [message] } },
    } as AxiosResponse);

const show = () => {
    const onChanged = vi.fn();

    render(
        <PromptManager
            organizationId="org"
            prompts={[
                { id: 'a', name: 'Short', version_id: 'a1', version: 1 },
                { id: 'b', name: 'Long', version_id: 'b1', version: 1 },
            ]}
            onChanged={onChanged}
        />,
    );

    return onChanged;
};

afterEach(() => {
    cleanup();
    vi.resetAllMocks();
});

it("never shows a preset's versions under another one", async () => {
    api.getPromptHistory
        .mockResolvedValueOnce({
            data: [{ id: 'a1', version: 1, created_at: '2026-12-30T10:00:00Z' }],
        })
        .mockRejectedValueOnce(new Error('offline'));
    show();

    const versions = screen.getAllByRole('button', { name: 'Versions' });

    fireEvent.click(versions[0]);
    expect(await screen.findByText('Short — version history')).toBeTruthy();

    fireEvent.click(versions[1]);
    expect(await screen.findByRole('alert')).toBeTruthy();
    expect(screen.queryByText(/version history/)).toBeNull();
});

it('says why a preset was not saved', async () => {
    api.createAssistantPrompt.mockRejectedValue(refused('The name is taken.'));
    const onChanged = show();

    fireEvent.change(screen.getByPlaceholderText('Preset name'), {
        target: { value: 'Short' },
    });
    fireEvent.change(screen.getByPlaceholderText(/reusable workflow/), {
        target: { value: 'Keep it short.' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Save preset' }));

    expect((await screen.findByRole('alert')).textContent).toBe(
        'The name is taken.',
    );
    expect(onChanged).not.toHaveBeenCalled();
});
