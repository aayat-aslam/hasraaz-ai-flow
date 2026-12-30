// Copies of the card's shape, each a pixel further out, build one side that
// runs around the lower left corner.
const DEPTH = [6, 5, 4, 3, 2, 1];

// Cast by the furthest copy, away from the light at the upper right.
const SHADOW =
    "shadow-[-4px_8px_14px_rgb(0_0_0/0.2)] group-hover:shadow-[-7px_14px_22px_rgb(0_0_0/0.28)]";

interface Props {
    colour: string;
    shadow?: string;
}

/**
 * Makes a card look like a solid block seen from its lower left.
 *
 * The card must be `relative`, with a 1px border and `rounded-xl`. Something
 * around it must be `isolate`, or the side is drawn behind the page. The card
 * itself must not be, or the side is drawn over it.
 */
export default function BlockSide({ colour, shadow = SHADOW }: Props) {
    return DEPTH.map((offset, index) => (
        <span
            key={offset}
            aria-hidden="true"
            className={`block-side pointer-events-none absolute -inset-px -z-10 m-0 rounded-xl transition-shadow ${
                index > 0 ? "" : shadow
            }`}
            style={{
                // The left side is lit and the underside is in shade.
                background: `linear-gradient(to top, color-mix(in srgb, ${colour} var(--shade, 58%), black) 3px, ${colour} 14px)`,
                translate: `${-offset}px ${offset}px`,
            }}
        />
    ));
}
