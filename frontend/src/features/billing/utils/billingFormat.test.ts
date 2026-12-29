import {
  describe,
  expect,
  it,
} from 'vitest';

import {
  linkOrNull,
  trustedCheckoutUrl,
  trustedInvoiceUrl,
  usagePercentage,
  formatMicros,
} from './billingFormat';

describe('Billing utilities', () => {
  it('calculates usage percentage', () => {
    expect(usagePercentage(50, 100)).toBe(50);
  });

  it('caps over-limit percentages at 100', () => {
    expect(usagePercentage(150, 100)).toBe(100);
  });

  it('handles zero quota', () => {
    expect(usagePercentage(0, 0)).toBe(0);
    expect(usagePercentage(1, 0)).toBe(100);
  });

  it('converts USD micros', () => {
    expect(formatMicros(2_000_000)).toBe('$2.00');
  });

  it('accepts a Stripe hosted checkout', () => {
    const url = trustedCheckoutUrl(
      'https://checkout.stripe.com/c/pay/test',
      'stripe',
    );

    expect(url.hostname).toBe('checkout.stripe.com');
  });

  it('accepts a Razorpay hosted checkout', () => {
    const url = trustedCheckoutUrl(
      'https://rzp.io/i/test',
      'razorpay',
    );

    expect(url.hostname).toBe('rzp.io');
  });

  it('rejects insecure HTTP URLs', () => {
    expect(() =>
      trustedCheckoutUrl(
        'http://checkout.stripe.com/test',
        'stripe',
      ),
    ).toThrow();
  });

  it('rejects impersonating domains', () => {
    expect(() =>
      trustedCheckoutUrl(
        'https://checkout.stripe.com.evil.example/test',
        'stripe',
      ),
    ).toThrow();
  });

  it('rejects credentials in checkout URLs', () => {
    expect(() =>
      trustedCheckoutUrl(
        'https://user@checkout.stripe.com/test',
        'stripe',
      ),
    ).toThrow();
  });

  it('shows small AI costs', () => {
    expect(formatMicros(2_500)).toBe('$0.0025');
  });

  it('opens invoices, but no other pages of the provider', () => {
    const open = (value: string) =>
      linkOrNull(trustedInvoiceUrl, value, 'stripe');

    expect(open('https://invoice.stripe.com/i/1')).toBe(
      'https://invoice.stripe.com/i/1',
    );
    expect(open('https://checkout.stripe.com/c/1')).toBeNull();
    expect(open('javascript:alert(1)')).toBeNull();
    expect(open('')).toBeNull();
  });
});
