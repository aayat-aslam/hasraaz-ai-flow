import { useEffect, useState } from "react";

/** The current time, which moves on every second while it is needed. */
export function useNow(active: boolean) {
    const [now, setNow] = useState(() => new Date().toISOString());

    useEffect(() => {
        if (!active) return;

        const timer = setInterval(
            () => setNow(new Date().toISOString()),
            1_000
        );

        return () => clearInterval(timer);
    }, [active]);

    return now;
}
