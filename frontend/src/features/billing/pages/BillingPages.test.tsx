import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from "@testing-library/react";
import { AxiosError, type AxiosResponse } from "axios";
import { MemoryRouter, useLocation } from "react-router-dom";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

import * as billingApi from "../../../api/billingApi";
import { askUser } from "../../../utils/dialog";
import { useAuthStore } from "../../auth/authStore";
import type {
    BillingPlan,
    BillingSubscription,
    BillingSummary,
} from "../types";
import BillingPage from "./BillingPage";
import PricingPage from "./PricingPage";

vi.mock("../../../utils/dialog", () => ({ askUser: vi.fn() }));

vi.mock("../../../api/billingApi", () => ({
    getBillingSummary: vi.fn(),
    getBillingPlans: vi.fn(),
    getBillingInvoices: vi.fn(),
    createBillingCheckout: vi.fn(),
    cancelBillingSubscription: vi.fn(),
}));

const plan = (changes: Partial<BillingPlan>): BillingPlan => ({
    code: "trial",
    name: "Free Trial",
    execution_limit: 100,
    ai_token_limit: 100_000,
    ai_cost_limit_micros: 2_000_000,
    prices: [],
    ...changes,
});

const subscription = (
    changes: Partial<BillingSubscription>
): BillingSubscription => ({
    id: "s1",
    plan_code: "starter",
    provider: "stripe",
    status: "active",
    paid_until: null,
    cancel_state: "none",
    checkout_url: null,
    ...changes,
});

const summary = (changes: Partial<BillingSummary> = {}): BillingSummary => ({
    trial_ends_at: "2027-01-11 18:00:00+00",
    entitlement_status: "trialing",
    plan: plan({}),
    subscription: null,
    usage: {
        period_start: "2026-12-01",
        period_end: "2027-01-01",
        execution_count: 25,
        ai_tokens_used: 1_000,
        ai_tokens_reserved: 500,
        ai_cost_used_micros: 0,
        ai_cost_reserved_micros: 0,
    },
    ...changes,
});

const failure = (status: number, message: string) =>
    new AxiosError("failed", undefined, undefined, undefined, {
        status,
        data: { message },
    } as AxiosResponse);

const signIn = (...permissions: string[]) =>
    useAuthStore.setState({
        user: {
            id: 1,
            name: "Ann",
            email: "ann@example.com",
            theme: "light",
            current_organization_id: "org",
            organizations: [
                { id: "org", name: "Org", slug: "org", role: "", permissions },
            ],
        },
    });

const show = (page: React.ReactNode) =>
    render(<MemoryRouter>{page}</MemoryRouter>);

const subscribe = () =>
    screen.findByRole<HTMLButtonElement>("button", {
        name: "Start Subscription: Starter",
    });

beforeEach(() => {
    vi.resetAllMocks();
    signIn("billing.view", "billing.manage");
    vi.mocked(billingApi.getBillingPlans).mockResolvedValue([
        plan({}),
        plan({
            code: "starter",
            name: "Starter",
            prices: [
                { provider: "stripe", currency: "INR", amount_minor: 9_900 },
            ],
        }),
    ]);
    vi.mocked(billingApi.getBillingInvoices).mockResolvedValue({
        data: [],
        current_page: 1,
        last_page: 1,
    });
    vi.mocked(billingApi.getBillingSummary).mockResolvedValue(summary());
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

it("needs billing.view", () => {
    signIn("workflows.view");
    show(
        <>
            <BillingPage />
            <PricingPage />
        </>
    );

    expect(screen.getAllByText("Billing access denied.")).toHaveLength(2);
    expect(billingApi.getBillingSummary).not.toHaveBeenCalled();
});

it("shows the plan and its usage", async () => {
    show(<BillingPage />);

    await screen.findByText("Free Trial");
    screen.getByText("11 Jan 2027", { exact: false });
    screen.getByText("of 100");
    screen.getByText("500 held for calls without a result yet");
    screen.getByText("December 2026", { exact: false });
    screen.getByText("No invoices yet");
});

it("offers checkout only with billing.manage", async () => {
    signIn("billing.view");
    show(<PricingPage />);

    expect((await subscribe()).disabled).toBe(true);
    screen.getByText(/Only members who manage billing/);
});

it("uses a new key after an answer, and the same one without", async () => {
    vi.mocked(billingApi.createBillingCheckout)
        .mockRejectedValueOnce(new AxiosError("Network Error"))
        .mockRejectedValueOnce(failure(502, "Please try again."))
        .mockResolvedValue({
            id: "s1",
            provider: "stripe",
            status: "unknown",
            replayed: false,
            checkout_url: null,
        });
    show(<PricingPage />);

    const messages = [/could not be confirmed/, "Please try again.", /Contact support/];

    for (const message of messages) {
        const button = await subscribe();
        await waitFor(() => expect(button.disabled).toBe(false));
        if (message === messages[2]) {
            // The next refresh takes its time.
            vi.mocked(billingApi.getBillingSummary).mockReturnValue(new Promise(() => {}));
        }
        fireEvent.click(button);
        await screen.findByText(message);
    }

    const keys = vi.mocked(billingApi.createBillingCheckout).mock.calls.map((call) => call[3]);
    expect(keys[1]).toBe(keys[0]);
    expect(keys[2]).not.toBe(keys[1]);

    // Nothing more can be sent, even before it is loaded again.
    expect((await subscribe()).disabled).toBe(true);
});

it("keeps the page when a refresh fails, and goes on trying", async () => {
    vi.useFakeTimers();
    const wait = (ms: number) => act(() => vi.advanceTimersByTimeAsync(ms));
    show(<BillingPage />);
    await wait(0);

    vi.mocked(billingApi.getBillingSummary).mockRejectedValueOnce(failure(500, ""));
    await wait(5_000);
    screen.getByText(/Trying again/);
    screen.getByText("Free Trial");

    await wait(5_000);
    expect(screen.queryByText(/Trying again/)).toBeNull();
    expect(billingApi.getBillingSummary).toHaveBeenCalledTimes(3);
});

it("shows nothing any more once access is taken away", async () => {
    vi.useFakeTimers();
    const wait = (ms: number) => act(() => vi.advanceTimersByTimeAsync(ms));
    show(<BillingPage />);
    await wait(0);

    vi.mocked(billingApi.getBillingSummary).mockRejectedValue(failure(403, ""));
    await wait(5_000);
    screen.getByText(/don't have access/);
    expect(screen.queryByText("Free Trial")).toBeNull();

    await wait(60_000);
    expect(billingApi.getBillingSummary).toHaveBeenCalledTimes(2);
});

const Address = () => <output>{useLocation().search}</output>;

const comeBack = () =>
    render(
        <MemoryRouter initialEntries={["/billing?checkout=returned"]}>
            <BillingPage />
            <Address />
        </MemoryRouter>
    );

it("says that a payment was received only once it is confirmed", async () => {
    vi.useFakeTimers();
    const wait = (ms: number) => act(() => vi.advanceTimersByTimeAsync(ms));
    vi.mocked(billingApi.getBillingSummary)
        .mockResolvedValueOnce(
            summary({
                subscription: subscription({
                    status: "pending",
                    checkout_url: "https://checkout.stripe.com/pay/1",
                }),
            })
        )
        .mockResolvedValue(
            summary({
                entitlement_status: "active",
                plan: plan({ code: "starter", name: "Starter" }),
                subscription: subscription({}),
            })
        );
    comeBack();
    await wait(0);

    screen.getByText(/We are confirming your payment/);
    expect(screen.queryByText(/Payment received/)).toBeNull();
    // Nobody should pay twice.
    expect(screen.queryByText("Continue checkout")).toBeNull();
    screen.getByText("?checkout=returned");

    await wait(5_000);
    screen.getByText("Payment received. Your Starter plan is active.");
    expect(screen.queryByText(/We are confirming/)).toBeNull();
    // A reload doesn't say it again.
    expect(screen.queryByText("?checkout=returned")).toBeNull();
});

it("claims no payment without a subscription or a checkout", async () => {
    comeBack();
    await screen.findByText("Free Trial");
    expect(screen.queryByText(/payment/i)?.textContent ?? "").not.toMatch(
        /received|confirming/
    );
    cleanup();

    vi.mocked(billingApi.getBillingSummary).mockResolvedValue(
        summary({ subscription: subscription({}) })
    );
    show(<BillingPage />);
    await screen.findByText("Cancel renewal");
    expect(screen.queryByText(/Payment received/)).toBeNull();
});

it("cancels the renewal once", async () => {
    vi.mocked(askUser).mockResolvedValue(true);
    vi.mocked(billingApi.cancelBillingSubscription).mockResolvedValue();
    vi.mocked(billingApi.getBillingSummary)
        .mockResolvedValueOnce(summary({ subscription: subscription({}) }))
        .mockResolvedValue(
            summary({ subscription: subscription({ cancel_state: "sent" }) })
        );
    show(<BillingPage />);

    fireEvent.click(await screen.findByText("Cancel renewal"));

    await screen.findByText("Ends with the paid period");
    expect(screen.queryByText("Cancel renewal")).toBeNull();
    expect(billingApi.cancelBillingSubscription).toHaveBeenCalledTimes(1);
});

it("hides the cancellation message once the plan has ended", async () => {
    vi.mocked(askUser).mockResolvedValue(true);
    vi.mocked(billingApi.cancelBillingSubscription).mockResolvedValue();
    vi.mocked(billingApi.getBillingSummary).mockResolvedValue(
        summary({ subscription: subscription({}) })
    );
    vi.useFakeTimers();
    show(<BillingPage />);
    await act(() => vi.advanceTimersByTimeAsync(0));

    fireEvent.click(screen.getByText("Cancel renewal"));
    await act(() => vi.advanceTimersByTimeAsync(0));
    expect(screen.getByText("Your cancellation was requested.")).toBeTruthy();

    vi.mocked(billingApi.getBillingSummary).mockResolvedValue(summary());
    await act(() => vi.advanceTimersByTimeAsync(5_000));
    expect(screen.queryByText("Your cancellation was requested.")).toBeNull();
});
