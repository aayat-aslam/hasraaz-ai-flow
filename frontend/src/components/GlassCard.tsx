import type { CSSProperties, HTMLAttributes } from "react";

import BlockSide from "./BlockSide";

interface Props extends HTMLAttributes<HTMLElement> {
    colour: string;
    // Replaces the usual shadow of the sides.
    shadow?: string;
    as?: "div" | "article";
    // Off when what is on the glass reacts to the pointer by itself.
    reacts?: boolean;
}

/** A block of coloured glass: the page and its own sides show through. */
export default function GlassCard({
    colour,
    shadow,
    as: Tag = "div",
    reacts = true,
    className = "",
    children,
    ...props
}: Props) {
    return (
        <Tag
            {...props}
            className={`${reacts ? "group" : ""} relative isolate ${className}`}
            style={{ "--glass": colour } as CSSProperties}
        >
            {/* Faded as one piece, so the layers don't add up. */}
            <span
                aria-hidden="true"
                className="pointer-events-none absolute inset-px -z-20 opacity-70"
            >
                <BlockSide colour={colour} shadow={shadow} />
            </span>

            <span
                aria-hidden="true"
                className="glass-front pointer-events-none absolute inset-0 -z-10 overflow-hidden rounded-xl"
            />

            {children}
        </Tag>
    );
}
