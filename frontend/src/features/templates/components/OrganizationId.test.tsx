import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';

import { copyText } from '../../../utils/network';
import OrganizationId from './OrganizationId';

vi.mock('../../../utils/network', () => ({
    copyText: vi.fn().mockResolvedValue(undefined),
}));

afterEach(cleanup);

it('shows and copies the ID that others share a template with', () => {
    render(<OrganizationId id="org-1" name="Demo Company" />);

    expect(screen.getByText('org-1')).toBeTruthy();
    expect(screen.getByText(/with Demo Company/)).toBeTruthy();

    fireEvent.click(screen.getByRole('button'));
    expect(copyText).toHaveBeenCalledWith('org-1');
});
