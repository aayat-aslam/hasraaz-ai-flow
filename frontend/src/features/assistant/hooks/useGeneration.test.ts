import {
    describe,
    expect,
    it,
} from 'vitest';

import {
    isGenerationPending,
} from './useGeneration';

describe('Assistant generation status', () => {
    it('polls queued requests', () => {
        expect(
            isGenerationPending('queued'),
        ).toBe(true);
    });

    it('polls running requests', () => {
        expect(
            isGenerationPending('running'),
        ).toBe(true);
    });

    it('stops polling completed requests', () => {
        expect(
            isGenerationPending('completed'),
        ).toBe(false);
    });

    it('stops polling rejected requests', () => {
        expect(
            isGenerationPending('rejected'),
        ).toBe(false);
    });

    it('stops polling ambiguous requests', () => {
        expect(
            isGenerationPending('unknown'),
        ).toBe(false);
    });

    it('stops polling failed requests', () => {
        expect(
            isGenerationPending('failed'),
        ).toBe(false);
    });
});