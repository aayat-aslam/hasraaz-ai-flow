import type { ReactNode } from "react";

import { Link } from "react-router-dom";

const PARTS = /(\*\*[^*]+\*\*|`[^`]+`|\[[^\]]+\]\([^)]+\))/;

/** Shows the **bold**, `code` and [link](/page) parts of a text. */
export default function RichText({ text }: { text: string }): ReactNode {
    return text.split(PARTS).map((part, index) => {
        // Split puts the marked parts at the odd places.
        if (index % 2 === 0) return part;

        if (part.startsWith("**")) {
            return (
                <strong key={index} className="font-semibold">
                    {part.slice(2, -2)}
                </strong>
            );
        }

        if (part.startsWith("`")) {
            return (
                <code
                    key={index}
                    className="rounded border border-slate-200 bg-slate-100 px-1.5 py-0.5 font-mono text-[0.875em] break-words"
                >
                    {part.slice(1, -1)}
                </code>
            );
        }

        const [label, to] = part.slice(1, -1).split("](");

        return (
            <Link
                key={index}
                to={to}
                className="font-medium text-brand-blue underline underline-offset-2 hover:text-brand-blue-dark"
            >
                {label}
            </Link>
        );
    });
}
