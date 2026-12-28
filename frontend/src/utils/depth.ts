// Light from above: a bright upper rim and a darker lower one.
export const TILE_SHADOW =
    "inset 0 1px 0 rgb(255 255 255 / 0.45), inset 0 -3px 0 rgb(0 0 0 / 0.18), 0 2px 4px rgb(0 0 0 / 0.3)";

// A button with a solid lower edge, which sinks when pressed.
const BUTTON =
    "transition-[translate,box-shadow] not-disabled:active:translate-y-[3px] not-disabled:active:shadow-none";

export const PRIMARY_BUTTON = `${BUTTON} shadow-[0_4px_0_#0a1766,0_6px_8px_rgb(0_0_0/0.25)]`;

export const PUBLISH_BUTTON = `${BUTTON} shadow-[0_4px_0_#153a08,0_6px_8px_rgb(0_0_0/0.25)]`;

export const PLAIN_BUTTON = `${BUTTON} shadow-[0_3px_0_var(--color-slate-300),0_5px_7px_rgb(0_0_0/0.12)]`;
