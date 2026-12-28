import { useState } from "react";
import { Moon, Sun } from "lucide-react";

import { errorMessage } from "../../utils/errorMessage";
import { useAuthStore } from "../auth/authStore";

/** Switches between light and dark, and saves the choice for the user. */
export default function ThemeToggle({
    className = "border-slate-300 p-2.5",
}: {
    className?: string;
}) {
    const theme = useAuthStore((state) => state.user?.theme);
    const setTheme = useAuthStore((state) => state.setTheme);

    const [saving, setSaving] = useState(false);
    const [error, setError] = useState("");

    if (!theme) return null;

    const next = theme === "dark" ? "light" : "dark";
    const Icon = theme === "dark" ? Sun : Moon;
    const label = `Switch to ${next} theme`;

    async function change() {
        if (saving) return;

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
        <div className="relative">
            <button
                type="button"
                title={label}
                aria-label={label}
                onClick={change}
                className={`flex rounded-lg border text-slate-700 hover:bg-slate-100 ${className}`}
            >
                <Icon aria-hidden="true" size={18} />
            </button>

            {error && (
                <p
                    role="alert"
                    className="absolute top-full right-0 z-30 mt-2 w-max max-w-60 rounded-lg bg-brand-red-light p-3 text-sm text-brand-red-dark shadow-lg"
                >
                    {error}
                </p>
            )}
        </div>
    );
}
