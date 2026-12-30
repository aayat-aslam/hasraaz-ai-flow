import type { ImageName } from "./images";

/**
 * Texts may contain **bold** for what is written on the screen, `code`, and
 * [links](/workflows) to pages of the app.
 */
export type Block =
    | { type: "text"; text: string }
    | { type: "steps"; items: string[] }
    | { type: "list"; items: string[] }
    | { type: "note" | "warning"; text: string }
    | { type: "code"; label: string; code: string }
    | { type: "table"; head: string[]; rows: string[][] }
    | { type: "image"; name: ImageName; alt: string }
    // A picture of a settings panel, next to what each setting means.
    | { type: "settings"; name: ImageName; alt: string; rows: string[][] };

export interface Section {
    title: string;
    blocks: Block[];
}

export interface Guide {
    slug: string;
    title: string;
    summary: string;
    // The slug of the guide it is listed under.
    parent?: string;
    sections: Section[];
}
