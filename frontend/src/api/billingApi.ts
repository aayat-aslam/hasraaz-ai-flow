import { api } from '../services/api';

import type {
    BillingInvoiceDetails,
    BillingPlan,
    BillingProvider,
    BillingSubscription,
    BillingSummary,
    PaginatedInvoices,
} from '../features/billing/types/billing';

const headers = (organizationId: string) => ({
    'X-Organization-Id': organizationId,
});

export const billingApi = {
    async plans(
        organizationId: string
    ): Promise<BillingPlan[]> {
        const response = await api.get('/billing/plans', {
            headers: headers(organizationId),
        });

        return response.data.data;
    },

    async summary(
        organizationId: string
    ): Promise<BillingSummary> {
        const response = await api.get('/billing', {
            headers: headers(organizationId),
        });

        return response.data.data;
    },

    async checkout(
        organizationId: string,
        plan: string,
        provider: BillingProvider,
        idempotencyKey: string
    ): Promise<BillingSubscription> {
        const response = await api.post(
            '/billing/checkout',
            { plan, provider },
            {
                headers: {
                    ...headers(organizationId),
                    'Idempotency-Key': idempotencyKey,
                },
            }
        );

        return response.data.data;
    },

    async cancel(organizationId: string): Promise<void> {
        await api.post(
            '/billing/cancel',
            {},
            {
                headers: headers(organizationId),
            }
        );
    },

    async invoices(
        organizationId: string,
        page = 1
    ): Promise<PaginatedInvoices> {
        const response = await api.get('/billing/invoices', {
            headers: headers(organizationId),
            params: { page },
        });

        return response.data;
    },

    async invoice(
        organizationId: string,
        id: string
    ): Promise<BillingInvoiceDetails> {
        const response = await api.get(`/billing/invoices/${id}`, {
            headers: headers(organizationId),
        });

        return response.data.data;
    },
};