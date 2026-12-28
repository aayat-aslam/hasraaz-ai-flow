export function formatMoney(
    amountMinor: number,
    currency: string,
    minimumFractionDigits = 2
): string {
    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency,
        minimumFractionDigits,
        maximumFractionDigits: 2,
    }).format(amountMinor / 100);
}

export function formatMicrodollars(
    amount: number
): string {
    // Less than a cent would look like nothing.
    const digits = amount > 0 && amount < 10_000 ? 4 : 2;

    return `$${(amount / 1_000_000).toFixed(digits)}`;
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

export function usagePercentage(
    used: number,
    limit: number
): number {
    if (limit <= 0) {
        return 0;
    }

    return Math.round((used / limit) * 100);
}

export function isSafeProviderUrl(
    value: string
): boolean {
    try {
        const url = new URL(value);

        return (
            url.protocol === 'https:' &&
            !url.username &&
            !url.password &&
            (!url.port || url.port === '443') &&
            [
                'checkout.stripe.com',
                'invoice.stripe.com',
                'pay.stripe.com',
                'rzp.io',
                'rzp.in',
                'razorpay.com',
            ].includes(url.hostname)
        );
    } catch {
        return false;
    }
}

export const providerNames = {
    stripe: 'Stripe',
    razorpay: 'Razorpay',
};
