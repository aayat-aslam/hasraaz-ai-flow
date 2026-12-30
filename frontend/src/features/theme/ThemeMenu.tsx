import { useRef, useState } from "react";
import { Check, Moon, Sun } from "lucide-react";

import { errorMessage } from "../../utils/errorMessage";
import { useDismiss } from "../../utils/useDismiss";
import { useAuthStore } from "../auth/authStore";
import { themes, type Theme } from "./theme";

// A small picture of each theme, in its own colours whatever theme is on.
const previews: Record<Theme, { page: string; card: string }> = {
    light: {
        page: "bg-[#dfe5f5]",
        card: "rounded-[3px] bg-[white] shadow-[-2px_2px_0_#162ec7]",
    },
    dark: {
        page: "bg-[#0b1120]",
        card: "rounded-[3px] bg-[#243149] shadow-[-2px_2px_0_#7c8dff]",
    },
    "mac-light": {
        page: "bg-linear-to-br from-[#8f9dff] via-[#bfe6ff] to-[#ffd08a]",
        card: "rounded-[7px] border border-[white] bg-[white]/50",
    },
    "mac-dark": {
        page: "bg-linear-to-br from-[#2a3aa8] via-[#0b1120] to-[#7a3330]",
        card: "rounded-[7px] border border-[white]/50 bg-[white]/15",
    },
};

/** Lets the user choose a theme, and saves the choice for them. */
export default function ThemeMenu({
    className = "border-slate-300 p-2.5",
}: {
    className?: string;
}) {
    const theme = useAuthStore((state) => state.user?.theme);
    const setTheme = useAuthStore((state) => state.setTheme);

    const [open, setOpen] = useState(false);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState("");

    const menu = useRef<HTMLDivElement>(null);
    const button = useRef<HTMLButtonElement>(null);

    useDismiss(open, setOpen, menu, button);

    if (!theme) return null;

    const Icon = themes[theme].dark ? Moon : Sun;

    async function change(next: Theme) {
        if (saving || next === theme) return;

        setSaving(true);
        setError("");

        try {
            await setTheme(next);
        } catch (error) {
            setError(errorMessage(error, "Unable to save the theme."));
        } finally {
            setSaving(false);
        }
    }

    return (
        <div ref={menu} className="sm:relative">
            <button
                ref={button}
                type="button"
                title="Theme"
                aria-label={`Theme: ${themes[theme].name}`}
                aria-expanded={open}
                aria-controls="theme-menu"
                onClick={() => {
                    setOpen(!open);
                    setError("");
                }}
                className={`flex rounded-lg border text-slate-700 hover:bg-slate-100 ${className}`}
            >
                <Icon aria-hidden="true" size={18} />
            </button>

            {open && (
                <div
                    id="theme-menu"
                    className="surface absolute right-4 top-full z-30 mt-3 w-48 rounded-xl border border-slate-200 bg-white p-3 text-xs shadow-xl sm:-right-13 sm:mt-6"
                >
                    <fieldset>
                        <legend className="mb-2 font-semibold">Theme</legend>

                        <div className="grid grid-cols-2 gap-2.5">
                            {(Object.keys(themes) as Theme[]).map((id) => (
                                <label
                                    key={id}
                                    className="group cursor-pointer rounded-lg text-center has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand-blue"
                                >
                                    <input
                                        type="radio"
                                        name="theme"
                                        value={id}
                                        checked={id === theme}
                                        onChange={() => void change(id)}
                                        className="sr-only"
                                    />

                                    <span
                                        aria-hidden="true"
                                        className={`relative flex h-10 items-center justify-center rounded-lg outline-brand-blue ${
                                            id === theme
                                                ? "outline-2 outline-offset-2"
                                                : "ring-1 ring-slate-300"
                                        } ${previews[id].page}`}
                                    >
                                        <span
                                            className={`h-5 w-3/5 ${previews[id].card}`}
                                        />

                                        {id === theme && (
                                            <span className="absolute right-1 bottom-1 rounded-full bg-brand-blue p-0.5 text-[white]">
                                                <Check size={9} strokeWidth={3} />
                                            </span>
                                        )}
                                    </span>

                                    <span
                                        className={`mt-1.5 block ${
                                            id === theme ? "font-semibold" : ""
                                        }`}
                                    >
                                        {themes[id].name}
                                    </span>
                                </label>
                            ))}
                        </div>
                    </fieldset>

                    {error && (
                        <p
                            role="alert"
                            className="mt-3 rounded-lg bg-brand-red-light p-2 text-brand-red-dark"
                        >
                            {error}
                        </p>
                    )}
                </div>
            )}
        </div>
    );
}
