import { useCallback, useEffect, useRef, useState } from "react";

import { isAxiosError } from "axios";

import { getBillingSummary } from "../../../api/billingApi";
import type { BillingSubscription, BillingSummary } from "../types";

const REFRESH_MS = 5_000;

export const answerTo = (error: unknown) =>
    isAxiosError<{ message?: string }>(error) ? error.response : undefined;

/** The billing of one organization. Pages use a key to start over for another. */
export function useBilling(organizationId: string, refreshMs = REFRESH_MS) {
    const [billing, setBilling] = useState<BillingSummary | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const [denied, setDenied] = useState(false);

    const sequence = useRef(0);

    /** False once there is no access any more. */
    const refresh = useCallback(async (): Promise<boolean> => {
        const requestId = ++sequence.current;

        try {
            const data = await getBillingSummary(organizationId);

            if (requestId === sequence.current) {
                setBilling(data);
                setError(null);
                setLoading(false);
            }
        } catch (failure) {
            const refused = answerTo(failure)?.status === 403;

            if (requestId === sequence.current) {
                if (refused) {
                    // What was loaded before may no longer be shown either.
                    setBilling(null);
                }

                // Otherwise the last data stays while it is tried again.
                setDenied(refused);
                setError(
                    refused
                        ? "You don't have access to this organization's billing."
                        : "Unable to load the latest billing information. Trying again..."
                );
                setLoading(false);
            }

            return !refused;
        }

        return true;
    }, [organizationId]);

    useEffect(() => {
        let active = true;
        let timer: ReturnType<typeof setTimeout>;

        // Waits for each answer, or slow ones would always be overtaken.
        const poll = async () => {
            const goOn = await refresh();

            if (active && goOn) {
                timer = setTimeout(() => void poll(), refreshMs);
            }
        };

        void poll();

        return () => {
            active = false;
            sequence.current += 1;
            clearTimeout(timer);
        };
    }, [refresh, refreshMs]);

    /** Shown at once, so nothing can be sent twice until it is loaded again. */
    const showSubscription = useCallback(
        (changes: Partial<BillingSubscription>) => {
            // An answer on its way is older than this.
            sequence.current += 1;

            setBilling(
                (before) =>
                    before && {
                        ...before,
                        subscription: {
                            id: "",
                            plan_code: "",
                            provider: "stripe",
                            status: "creating",
                            paid_until: null,
                            cancel_state: "none",
                            checkout_url: null,
                            ...before.subscription,
                            ...changes,
                        },
                    }
            );
        },
        []
    );

    return { billing, loading, error, denied, refresh, showSubscription };
}
