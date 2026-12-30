import {
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';

import { api } from '../services/api';

import {
    createGeneration,
    getGeneration,
} from './assistantApi';

vi.mock('../services/api', () => ({
    api: {
        post: vi.fn(),

        get: vi.fn(),
    },
}));

describe('Assistant API tenant isolation', () => {
    beforeEach(() => {
        vi.clearAllMocks();
    });

    it('sends organization and idempotency headers', async () => {
        vi.mocked(api.post).mockResolvedValue({
            data: {
                data: {
                    id: 'generation-1',

                    status: 'queued',

                    replayed: false,
                },
            },
        });

        await createGeneration(
            'organization-a',

            {
                mode: 'generate',

                prompt: 'Generate workflow.',

                model_id: 1,

                credential_id: 'credential-a',

                confirmed: true,
            },

            'test-idempotency-key',
        );

        expect(api.post).toHaveBeenCalledWith(
            '/assistant/generations',

            expect.any(Object),

            {
                headers: {
                    'X-Organization-Id': 'organization-a',

                    'Idempotency-Key':
                        'test-idempotency-key',
                },
            },
        );
    });

    it('scopes generation detail requests', async () => {
        vi.mocked(api.get).mockResolvedValue({
            data: {
                data: {
                    id: 'generation-1',

                    status: 'completed',
                },
            },
        });

        await getGeneration(
            'organization-b',

            'generation-1',
        );

        expect(api.get).toHaveBeenCalledWith(
            '/assistant/generations/generation-1',

            {
                headers: {
                    'X-Organization-Id':
                        'organization-b',
                },
            },
        );
    });
});