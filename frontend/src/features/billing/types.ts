export type PaymentProvider = 'stripe' | 'razorpay';

export type SubscriptionStatus =
  | 'creating'
  | 'pending'
  | 'unknown'
  | 'active'
  | 'past_due'
  | 'ended';

export interface BillingPrice {
  provider: PaymentProvider;
  currency: string;
  amount_minor: number;
}

export interface BillingPlan {
  code: string;
  name: string;
  execution_limit: number;
  ai_token_limit: number;
  ai_cost_limit_micros: number;
  prices?: BillingPrice[];
}

export interface BillingSubscription {
  id: string;
  plan_code: string;
  provider: PaymentProvider;
  status: SubscriptionStatus;
  paid_until: string | null;
  cancel_state:
    | 'none'
    | 'requested'
    | 'sending'
    | 'sent'
    | 'unknown'
    | 'completed';
  checkout_url: string | null;
}

export interface BillingUsage {
  period_start: string;
  period_end: string;

  execution_count: number;

  ai_tokens_used: number;
  ai_tokens_reserved: number;

  ai_cost_used_micros: number;
  ai_cost_reserved_micros: number;
}

export interface BillingSummary {
  entitlement_status:
    | 'trialing'
    | 'active'
    | 'restricted';

  trial_ends_at: string;

  plan: BillingPlan | null;

  subscription: BillingSubscription | null;

  usage: BillingUsage;
}

export interface BillingInvoice {
  // Also the invoice number that customers see.
  id: number;

  // The provider's own number or ID.
  reference: string;

  provider: PaymentProvider;
  status: string;
  currency: string;
  amount_paid_minor: number;
  period_start: string | null;
  period_end: string | null;
  hosted_url: string | null;
  created_at: string;
}

export interface InvoicePage {
  data: BillingInvoice[];
  current_page: number;
  last_page: number;
}

export interface CheckoutResult {
  id: string;
  provider: PaymentProvider;
  status: SubscriptionStatus;
  replayed: boolean;
  checkout_url: string | null;
}

export interface BillingInvoiceDetails extends BillingInvoice {
  plan_name: string;
  total_minor: number;
  issued_at: string;

  // Paid with a provider's test account, so without real money.
  test: boolean;

  seller: {
    name: string;
    address: string | null;
    email: string | null;
    tax_id: string | null;
  };

  customer: {
    organization: string;
    name: string | null;
    email: string | null;
  };
}
