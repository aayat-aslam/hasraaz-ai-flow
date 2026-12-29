import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from "@testing-library/react";
import { AxiosError, type AxiosResponse } from "axios";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

import { getBillingInvoice } from "../../../api/billingApi";
import { useAuthStore } from "../../auth/authStore";
import type { BillingInvoiceDetails } from "../types";
import InvoicePage from "./InvoicePage";

vi.mock("../../../api/billingApi", () => ({
    getBillingInvoice: vi.fn(),
}));

const invoice = (
    changes: Partial<BillingInvoiceDetails> = {}
): BillingInvoiceDetails => ({
    id: 10_000,
    reference: "inv_1",
    provider: "razorpay",
    status: "paid",
    currency: "INR",
    amount_paid_minor: 9_900,
    total_minor: 9_900,
    plan_name: "Starter",
    period_start: "2026-12-29 03:38:22+00",
    period_end: "2027-01-28 18:30:00+00",
    issued_at: "2026-12-29 03:38:22+00",
    hosted_url: "https://rzp.io/rzp/abc",
    created_at: "2026-12-29 03:40:00+00",
    test: true,
    seller: { name: "Seller", address: null, email: null, tax_id: null },
    customer: { organization: "Company", name: "Ann", email: "a@example.com" },
    ...changes,
});

const show = (...permissions: string[]) => {
    useAuthStore.setState({
        user: {
            id: 1,
            name: "Ann",
            email: "a@example.com",
            theme: "light",
            current_organization_id: "org",
            organizations: [
                { id: "org", name: "Org", slug: "org", role: "", permissions },
            ],
        },
    });

    render(
        <MemoryRouter initialEntries={["/billing/invoices/10000"]}>
            <Routes>
                <Route path="/billing/invoices/:id" element={<InvoicePage />} />
            </Routes>
        </MemoryRouter>
    );
};

beforeEach(() => {
    vi.resetAllMocks();
    vi.mocked(getBillingInvoice).mockResolvedValue(invoice());
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

it("shows and prints the invoice", async () => {
    const print = vi.fn();
    vi.stubGlobal("print", print);
    document.title = "App";
    show("billing.view");

    await screen.findByText("Company");
    expect(getBillingInvoice).toHaveBeenCalledWith("org", "10000");
    expect(screen.getByText("Starter plan")).toBeTruthy();
    expect(screen.getByText("No. 10000")).toBeTruthy();
    expect(screen.getByText("inv_1")).toBeTruthy();
    expect(screen.getByText("29 Dec 2026 – 28 Jan 2027")).toBeTruthy();
    expect(screen.getAllByText("₹99.00")).toHaveLength(4);
    expect(screen.getByText(/No real money was charged/)).toBeTruthy();
    expect(screen.queryByText(/Tax ID/)).toBeNull();
    await waitFor(() => expect(document.title).toBe("Invoice 10000"));

    fireEvent.click(screen.getByText("Print or save as PDF"));
    expect(print).toHaveBeenCalledTimes(1);

    cleanup();
    expect(document.title).toBe("App");
});

it("shows the tax ID, but no unsafe link", async () => {
    vi.mocked(getBillingInvoice).mockResolvedValue(
        invoice({
            test: false,
            hosted_url: "https://example.com",
            seller: {
                name: "Seller",
                address: "Street 1",
                email: null,
                tax_id: "TAX1",
            },
        })
    );
    show("billing.view");

    await screen.findByText("Tax ID: TAX1");
    expect(screen.queryByText(/original/)).toBeNull();
    expect(screen.queryByText(/No real money/)).toBeNull();
});

it("doesn't call an open invoice paid", async () => {
    vi.mocked(getBillingInvoice).mockResolvedValue(
        invoice({ status: "past_due", amount_paid_minor: 0 })
    );
    show("billing.view");

    await screen.findByText("past due");
    expect(screen.queryByText("Paid")).toBeNull();
    expect(screen.queryByText(/Thank you/)).toBeNull();
    expect(screen.getAllByText("₹99.00")).toHaveLength(3);
    expect(screen.getByText("₹0.00")).toBeTruthy();
});

it("explains an invoice of another organization", async () => {
    vi.mocked(getBillingInvoice).mockRejectedValue(
        new AxiosError("", undefined, undefined, undefined, {
            status: 404,
        } as AxiosResponse)
    );
    show("billing.view");

    await screen.findByText(/doesn't belong to the current organization/);
});

it("needs billing.view", () => {
    show();

    expect(screen.getByText("Billing access denied.")).toBeTruthy();
    expect(getBillingInvoice).not.toHaveBeenCalled();
});
