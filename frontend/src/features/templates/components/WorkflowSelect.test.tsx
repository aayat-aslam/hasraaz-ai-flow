import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, expect, it, vi } from 'vitest';

import { workflowApi } from '../../../api/workflowApi';
import WorkflowSelect from './WorkflowSelect';

vi.mock('../../../api/workflowApi', () => ({
    workflowApi: { list: vi.fn() },
}));

const list = vi.mocked(workflowApi.list);

const answer = (names: string[], last_page = 1) =>
    ({
        data: names.map((name) => ({
            id: `id-${name}`,
            name,
            status: name === 'New' ? 'draft' : 'published',
        })),
        meta: { last_page },
    }) as never;

const show = (value = '') => {
    const onChange = vi.fn();

    render(
        <MemoryRouter>
            <WorkflowSelect value={value} onChange={onChange} />
        </MemoryRouter>,
    );

    return onChange;
};

afterEach(() => {
    cleanup();
    vi.resetAllMocks();
});

it('offers the workflows by name', async () => {
    list.mockResolvedValue(answer(['Tickets', 'New']));
    const onChange = show();

    await screen.findByRole('option', { name: 'New (draft)' });
    fireEvent.change(screen.getByLabelText(/Source workflow/), {
        target: { value: 'id-Tickets' },
    });

    expect(onChange).toHaveBeenCalledWith('id-Tickets');
});

it('forgets the chosen workflow on another page', async () => {
    list.mockResolvedValueOnce(answer(['Tickets'], 2));
    list.mockResolvedValueOnce(answer(['Old'], 2));
    const onChange = show('id-Tickets');

    await screen.findByRole('option', { name: 'Tickets' });
    fireEvent.click(screen.getByRole('button', { name: /Next/ }));

    expect(await screen.findByRole('option', { name: 'Old' })).toBeTruthy();
    expect(onChange).toHaveBeenCalledWith('');
    expect(list).toHaveBeenLastCalledWith(2, 100);
});

it('explains an empty list and a failed one', async () => {
    list.mockResolvedValueOnce(answer([]));
    show();
    expect(await screen.findByText(/no workflows yet/)).toBeTruthy();
    cleanup();

    list.mockRejectedValueOnce(new Error('offline'));
    show();
    expect((await screen.findByRole('alert')).textContent).toBe(
        'Unable to load your workflows.',
    );
    expect(screen.queryByText(/no workflows yet/)).toBeNull();
});
