import { useEffect, useEffectEvent, useRef, useState } from "react";

import { isAxiosError } from "axios";

import { createMonitoringEcho } from "../../../services/monitoringEcho";

/** Without a WebSocket connection. */
export const POLL_MS = 5_000;

/** While live, in case a message got lost. */
export const SAFETY_MS = 30_000;

/** Many changes can arrive at once, and one request covers them all. */
export const SETTLE_MS = 300;

export type Connection = "connecting" | "live" | "polling" | "stopped";

interface Options<T> {
    organizationId: string;
    // The private channel that says when something changed.
    channel: string;
    // What `load` loads, such as a page number. A new one loads at once.
    query?: string;
    load: (signal: AbortSignal) => Promise<T>;
    // True when the data will never change again.
    isFinished?: (data: T) => boolean;
}

/**
 * Keeps data up to date. Messages only say that something changed, so the data
 * always comes from the API, which also checks the permission each time.
 */
export function useLiveMonitoring<T>({
    organizationId,
    channel,
    query = "",
    load,
    isFinished,
}: Options<T>) {
    const [data, setData] = useState<T | null>(null);
    const [problem, setProblem] = useState<"failed" | "denied" | null>(null);
    const [socket, setSocket] = useState<Exclude<Connection, "stopped">>(
        "connecting"
    );
    const [stopped, setStopped] = useState(false);

    const live = useRef(false);
    const refresh = useRef<() => void>(() => {});

    const loadLatest = useEffectEvent(load);
    const finished = useEffectEvent((result: T) => isFinished?.(result));

    useEffect(() => {
        if (stopped) return;

        const connection = createMonitoringEcho(organizationId);

        // Turned off in the settings, so it only polls.
        if (!connection) return;

        const change = (now: "live" | "polling") => {
            live.current = now === "live";
            setSocket(now);
            // Catches up after a reconnection, or starts polling.
            refresh.current();
        };

        const { echo, client } = connection;

        // Pusher reconnects and joins the channel again by itself.
        client.connection.bind(
            "state_change",
            ({ current }: { current: string }) => {
                if (["unavailable", "failed", "disconnected"].includes(current)) {
                    change("polling");
                } else if (current === "connecting" && live.current) {
                    change("polling");
                }
            }
        );

        echo.private(channel)
            .subscribed(() => change("live"))
            .error(() => change("polling"))
            .listen(".execution.changed", () => refresh.current());

        return () => {
            live.current = false;
            client.connection.unbind("state_change");
            echo.disconnect();
        };
    }, [organizationId, channel, stopped]);

    useEffect(() => {
        if (stopped) return;

        const controller = new AbortController();
        const { signal } = controller;
        let timer: ReturnType<typeof setTimeout>;
        let loading = false;
        let changed = false;

        const wait = (ms: number) => {
            clearTimeout(timer);
            timer = setTimeout(() => void run(), ms);
        };

        const run = async () => {
            // Nobody is looking. Coming back loads it, see below.
            if (document.hidden && !changed) return;

            loading = true;
            changed = false;

            try {
                const result = await loadLatest(signal);

                if (signal.aborted) return;

                setData(result);
                setProblem(null);

                if (finished(result)) {
                    setStopped(true);

                    return;
                }
            } catch (error) {
                if (signal.aborted) return;

                const status = isAxiosError(error)
                    ? error.response?.status
                    : undefined;

                if (status === 403 || status === 404) {
                    // What was loaded before may no longer be shown either.
                    setData(null);
                    setProblem("denied");
                    setStopped(true);

                    return;
                }

                setProblem("failed");
            }

            loading = false;
            // Until the connection is there, it polls.
            setSocket(live.current ? "live" : "polling");

            if (changed) {
                wait(SETTLE_MS);
            } else {
                wait(live.current ? SAFETY_MS : POLL_MS);
            }
        };

        refresh.current = () => {
            changed = true;

            // Otherwise it runs again once this request is done.
            if (!loading) wait(SETTLE_MS);
        };

        const onVisible = () => {
            if (!document.hidden) refresh.current();
        };

        document.addEventListener("visibilitychange", onVisible);
        changed = true;
        void run();

        return () => {
            controller.abort();
            clearTimeout(timer);
            document.removeEventListener("visibilitychange", onVisible);
            refresh.current = () => {};
        };
    }, [organizationId, channel, query, stopped]);

    const connection: Connection = stopped ? "stopped" : socket;

    return { data, problem, connection };
}
