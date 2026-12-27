import { useId, useState, type InputHTMLAttributes } from "react";
import { Eye, EyeOff, type LucideIcon } from "lucide-react";

import IconTile, { type Tone } from "./IconTile";

interface IconInputProps extends InputHTMLAttributes<HTMLInputElement> {
    icon: LucideIcon;
    tone: Tone;
    // Shown above the field. Without one, the placeholder names it.
    label?: string;
}

export default function IconInput({
    icon,
    tone,
    label,
    type,
    ...props
}: IconInputProps) {
    const id = useId();
    const [visible, setVisible] = useState(false);

    const isPassword = type === "password";
    const Icon = visible ? EyeOff : Eye;

    return (
        <div>
            {label && (
                <label htmlFor={id} className="mb-2 block text-sm font-medium">
                    {label}
                </label>
            )}

            <div className="relative">
                <span className="absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none">
                    <IconTile icon={icon} tone={tone} raised />
                </span>

                <input
                    id={id}
                    aria-label={label ? undefined : props.placeholder}
                    {...props}
                    type={isPassword && visible ? "text" : type}
                    className={`w-full border border-slate-300 bg-white rounded-lg p-3 pl-12 shadow-[inset_0_2px_4px_rgb(0_0_0/0.1)] outline-none focus:border-brand-blue focus:ring-2 focus:ring-brand-blue/30 ${
                        isPassword ? "pr-12" : ""
                    }`}
                />

                {isPassword && (
                    <button
                        type="button"
                        aria-label={visible ? "Hide password" : "Show password"}
                        onClick={() => setVisible(!visible)}
                        className="absolute right-1.5 top-1/2 -translate-y-1/2 rounded-md p-2 text-gray-500 hover:text-slate-900"
                    >
                        <Icon aria-hidden="true" size={20} />
                    </button>
                )}
            </div>
        </div>
    );
}
