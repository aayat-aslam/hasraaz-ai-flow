export const themes = {
    light: { name: "Light", dark: false },
    dark: { name: "Dark", dark: true },
    "mac-light": { name: "macOS Light", dark: false },
    "mac-dark": { name: "macOS Dark", dark: true },
};

export type Theme = keyof typeof themes;

/**
 * Show a theme. It is also kept on this device, so index.html can show it
 * before the user is known. That does the same as this, and must keep doing so.
 */
export function applyTheme(theme: Theme) {
    const { dataset } = document.documentElement;

    dataset.theme = themes[theme].dark ? "dark" : "light";

    // The macOS themes are light or dark too, with a design on top: mac.css.
    if (theme.startsWith("mac-")) {
        dataset.design = "mac";
    } else {
        delete dataset.design;
    }

    localStorage.setItem("theme", theme);
}
