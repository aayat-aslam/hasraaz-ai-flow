import type { PaymentProvider } from '../types';

export function formatMoney(
  amountMinor: number,
  currency: string,
  minimumFractionDigits = 2,
): string {
  return new Intl.NumberFormat('en-IN', {
    style: 'currency',
    currency,
    minimumFractionDigits,
    maximumFractionDigits: 2,
  }).format(amountMinor / 100);
}

export function formatMicros(micros: number): string {
  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 2,
    maximumFractionDigits: 4,
  }).format(micros / 1_000_000);
}

export function usagePercentage(
  used: number,
  limit: number,
): number {
  if (limit <= 0) {
    return used > 0 ? 100 : 0;
  }

  return Math.max(
    0,
    Math.min(100, (used / limit) * 100),
  );
}

function trustedUrl(value: string, hosts: string[]): URL {
  const url = new URL(value);

  if (
    url.protocol !== 'https:' ||
    !hosts.includes(url.hostname) ||
    url.username ||
    url.password ||
    (url.port && url.port !== '443')
  ) {
    throw new Error('Untrusted payment provider URL.');
  }

  return url;
}

const razorpayHosts = ['rzp.io', 'rzp.in', 'pay.razorpay.com'];

export function trustedCheckoutUrl(
  value: string,
  provider: PaymentProvider,
): URL {
  return trustedUrl(
    value,
    provider === 'stripe' ? ['checkout.stripe.com'] : razorpayHosts,
  );
}

export function trustedInvoiceUrl(
  value: string,
  provider: PaymentProvider,
): URL {
  return trustedUrl(
    value,
    provider === 'stripe'
      ? ['invoice.stripe.com', 'pay.stripe.com']
      : razorpayHosts,
  );
}

/** The link, or null when it must not be opened. */
export function linkOrNull(
  check: (value: string, provider: PaymentProvider) => URL,
  value: string | null | undefined,
  provider: PaymentProvider,
): string | null {
  try {
    return value ? check(value, provider).toString() : null;
  } catch {
    return null;
  }
}

export function formatBillingDate(
  value: string | null
): string {
  if (!value) {
    return '—';
  }

  // The database writes 2027-01-11 18:00:00+00, which Safari can't read.
  const date = new Date(
    value
      .replace(' ', 'T')
      .replace(/(:\d\d(?:\.\d+)?[+-]\d\d)$/, '$1:00')
  );

  if (Number.isNaN(date.getTime())) {
    return '—';
  }

  return date.toLocaleDateString('en-IN', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
  });
}

/** The month of a date such as 2026-12-01. */
export function formatBillingMonth(value: string): string {
  return new Date(value).toLocaleDateString('en-IN', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
  });
}

export const providerNames = {
  stripe: 'Stripe',
  razorpay: 'Razorpay',
};
