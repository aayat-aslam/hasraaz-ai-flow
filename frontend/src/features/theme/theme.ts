export type Theme = "light" | "dark";

/**
 * Show a theme. It is also kept on this device, so index.html can show it
 * before the user is known.
 */
export function applyTheme(theme: Theme) {
    document.documentElement.dataset.theme = theme;
    localStorage.setItem("theme", theme);
}
