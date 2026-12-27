import type { LucideIcon } from "lucide-react";

import { TILE_SHADOW } from "../utils/depth";

// Logo colours, and slate for anything inactive. Amber and green are light, so they take a dark icon.
const tones = {
    blue: "bg-brand-blue text-white",
    white: "bg-white text-brand-blue",
    amber: "bg-brand-amber text-slate-900",
    red: "bg-brand-red text-white",
    green: "bg-brand-green text-slate-900",
    slate: "bg-slate-500 text-white",
};

const sizes = {
    sm: { tile: "size-7 rounded-md", icon: "size-4" },
    lg: { tile: "size-11 rounded-lg", icon: "size-5" },
};

export type Tone = keyof typeof tones;

interface IconTileProps {
    icon: LucideIcon;
    tone: Tone;
    size?: keyof typeof sizes;
    raised?: boolean;
}

export default function IconTile({
    icon: Icon,
    tone,
    size = "sm",
    raised = false,
}: IconTileProps) {
    return (
        <span
            aria-hidden="true"
            className={`flex items-center justify-center shrink-0 ${sizes[size].tile} ${tones[tone]}`}
            style={raised ? { boxShadow: TILE_SHADOW } : undefined}
        >
            <Icon className={sizes[size].icon} />
        </span>
    );
}
