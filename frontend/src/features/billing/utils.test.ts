import {
    describe,
    expect,
    it,
} from 'vitest';

import {
    formatMicrodollars,
    isSafeProviderUrl,
    usagePercentage,
} from './utils';

describe('Billing utilities', () => {
    it('calculates usage percentage', () => {
        expect(usagePercentage(500, 1000)).toBe(50);
    });

    it('reports usage above the limit', () => {
        expect(usagePercentage(1200, 1000)).toBe(120);
    });

    it('handles empty limits', () => {
        expect(usagePercentage(10, 0)).toBe(0);
    });

    it('formats estimated AI costs', () => {
        expect(formatMicrodollars(2500000)).toBe('$2.50');
        expect(formatMicrodollars(2500)).toBe('$0.0025');
    });

    it('accepts Stripe hosted checkout URLs', () => {
        expect(
            isSafeProviderUrl(
                'https://checkout.stripe.com/c/pay/test'
            )
        ).toBe(true);
    });

    it('accepts Razorpay payment links', () => {
        expect(
            isSafeProviderUrl('https://rzp.io/i/test')
        ).toBe(true);
    });

    it('rejects untrusted redirect hosts', () => {
        expect(
            isSafeProviderUrl(
                'https://checkout.stripe.com.evil.example'
            )
        ).toBe(false);
    });

    it('rejects insecure payment URLs', () => {
        expect(
            isSafeProviderUrl('http://rzp.io/i/test')
        ).toBe(false);
    });
});