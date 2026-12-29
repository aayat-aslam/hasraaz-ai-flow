export type BillingProvider = 'stripe' | 'razorpay';

export type BillingPlanCode =
    | 'trial'
    | 'starter'
    | 'pro'
    | 'business';

export interface BillingPlan {
    code: BillingPlanCode;
    name: string;
    execution_limit: number;
    ai_token_limit: number;
    ai_cost_limit_micros: number;
    amount_minor: number;
    currency: string;
    providers: BillingProvider[];
}

export interface BillingUsage {
    period: string;

    execution_count: number;

    ai_used_tokens: number;
    ai_reserved_tokens: number;

    ai_used_cost_micros: number;
    ai_reserved_cost_micros: number;
}

export interface BillingSubscription {
    id: string;
    plan_code: BillingPlanCode;
    provider: BillingProvider;

    status:
        | 'creating'
        | 'unknown'
        | 'pending'
        | 'active'
        | 'past_due'
        | 'ended';

    provider_status: string | null;
    currency: string;
    amount_minor: number;

    paid_until: string | null;

    cancel_state:
        | 'none'
        | 'requested'
        | 'sending'
        | 'sent'
        | 'unknown';

    checkout_url: string | null;
}

export interface BillingSummary {
    trial_ends_at: string;

    entitlement: {
        status: 'trialing' | 'active' | 'inactive';
        plan: BillingPlan | null;
        expires_at: string | null;
    };

    subscription: BillingSubscription | null;
    usage: BillingUsage;
}

export interface BillingInvoice {
    // Also the invoice number that customers see.
    id: number;

    // The provider's own number or ID.
    reference: string;
    provider: BillingProvider;
    status: string;
    currency: string;
    amount_paid_minor: number;
    period_start: string | null;
    period_end: string | null;
    hosted_url: string | null;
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

export interface PaginatedInvoices {
    data: BillingInvoice[];
    current_page: number;
    last_page: number;
    total: number;
}