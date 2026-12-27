import type { InputHTMLAttributes } from "react";
import type { LucideIcon } from "lucide-react";

import IconTile, { type Tone } from "./IconTile";

interface IconInputProps extends InputHTMLAttributes<HTMLInputElement> {
    icon: LucideIcon;
    tone: Tone;
}

export default function IconInput({ icon, tone, ...props }: IconInputProps) {
    return (
        <div className="relative">
            <span className="absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none">
                <IconTile icon={icon} tone={tone} />
            </span>

            <input
                aria-label={props.placeholder}
                {...props}
                className="w-full border border-slate-300 rounded-lg p-3 pl-12 outline-none focus:border-brand-blue focus:ring-2 focus:ring-brand-blue/30"
            />
        </div>
    );
}
