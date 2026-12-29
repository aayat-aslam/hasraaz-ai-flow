import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";

import type { BillingProvider } from "../types/billing";
import PlanCard from "./PlanCard";

afterEach(cleanup);

it.each<[BillingProvider[], string[]]>([
    [["razorpay"], ["Start Subscription"]],
    [
        ["stripe", "razorpay"],
        [
            "Start Subscription with Stripe",
            "Start Subscription with Razorpay",
        ],
    ],
])("names the provider only when there is a choice: %s", (providers, labels) => {
    render(
        <PlanCard
            plan={{
                code: "starter",
                name: "Starter",
                execution_limit: 2_000,
                ai_token_limit: 1_000_000,
                ai_cost_limit_micros: 5_000_000,
                amount_minor: 9_900,
                currency: "INR",
                providers,
            }}
            current={false}
            disabled={false}
            onSubscribe={vi.fn()}
        />
    );

    expect(
        screen.getAllByRole("button").map((button) => button.textContent)
    ).toEqual(labels);
});
