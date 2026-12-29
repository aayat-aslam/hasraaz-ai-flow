import { api } from '../services/api';

import type {
  BillingInvoiceDetails,
  BillingPlan,
  BillingSummary,
  CheckoutResult,
  InvoicePage,
  PaymentProvider,
} from '../features/billing/types';

function organizationHeaders(organizationId: string) {
  return {
    'X-Organization-Id': organizationId,
  };
}

export async function getBillingPlans(
  organizationId: string,
): Promise<BillingPlan[]> {
  const response = await api.get('/billing/plans', {
    headers: organizationHeaders(organizationId),
  });

  return response.data.data;
}

export async function getBillingSummary(
  organizationId: string,
): Promise<BillingSummary> {
  const response = await api.get('/billing', {
    headers: organizationHeaders(organizationId),
  });

  return response.data.data;
}

export async function createBillingCheckout(
  organizationId: string,
  plan: string,
  provider: PaymentProvider,
  idempotencyKey: string,
): Promise<CheckoutResult> {
  const response = await api.post(
    '/billing/checkout',
    { plan, provider },
    {
      headers: {
        ...organizationHeaders(organizationId),
        'Idempotency-Key': idempotencyKey,
      },
    },
  );

  return response.data.data;
}

export async function getBillingInvoices(
  organizationId: string,
  page = 1,
): Promise<InvoicePage> {
  const response = await api.get('/billing/invoices', {
    params: { page },
    headers: organizationHeaders(organizationId),
  });

  return response.data;
}

export async function getBillingInvoice(
  organizationId: string,
  id: string,
): Promise<BillingInvoiceDetails> {
  const response = await api.get(`/billing/invoices/${id}`, {
    headers: organizationHeaders(organizationId),
  });

  return response.data.data;
}

export async function cancelBillingSubscription(
  organizationId: string,
): Promise<void> {
  await api.post(
    '/billing/cancel',
    {},
    {
      headers: organizationHeaders(organizationId),
    },
  );
}
