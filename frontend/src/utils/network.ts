// Lets the app work on a phone or another computer in the same network. It is
// then opened at an address such as http://192.168.1.10:5173, where "localhost"
// is the phone itself, and where browsers turn off what needs HTTPS.

const LOCAL = /(^|\/\/)(localhost|127\.0\.0\.1)(?=[:/]|$)/;

/** A local host or URL as this device can reach it. Others stay the same. */
export function reachable(
    address: string | undefined,
    page = window.location.hostname
) {
    if (LOCAL.test(page)) return address;

    return address?.replace(LOCAL, `$1${page}`);
}

/** Like crypto.randomUUID(), which browsers only have with HTTPS. */
export function uuid(): string {
    if (typeof crypto.randomUUID === "function") return crypto.randomUUID();

    const bytes = crypto.getRandomValues(new Uint8Array(16));

    // Version 4, as the specification marks it.
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;

    return Array.from(bytes, (byte) => byte.toString(16).padStart(2, "0"))
        .join("")
        .replace(/^(.{8})(.{4})(.{4})(.{4})(.{12})$/, "$1-$2-$3-$4-$5");
}

/** Throws when the browser doesn't allow it. */
export async function copyText(text: string): Promise<void> {
    if (navigator.clipboard) return navigator.clipboard.writeText(text);

    const field = document.createElement("textarea");
    const focused = document.activeElement;

    field.value = text;
    field.readOnly = true;
    field.style.position = "fixed";
    field.style.opacity = "0";
    document.body.append(field);
    field.select();

    const copied = document.execCommand("copy");

    field.remove();
    if (focused instanceof HTMLElement) focused.focus();

    if (!copied) throw new Error("Copying is not allowed.");
}
