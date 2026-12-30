import { cleanup, fireEvent, render, screen, within } from "@testing-library/react";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

import app from "../../App.tsx?raw";
import { NODE_REGISTRY } from "../workflows/editor/utils/graph";
import { guides } from "./guides";
import { devices, docsImage } from "./images";
import DocsPage from "./pages/DocsPage";

const show = (path: string) =>
    render(
        <MemoryRouter initialEntries={[path]}>
            <Routes>
                <Route path="/docs/:slug?" element={<DocsPage />} />
            </Routes>
        </MemoryRouter>
    );

const blocks = guides.flatMap(({ sections }) =>
    sections.flatMap((section) => section.blocks)
);

beforeEach(() => {
    window.scrollTo = vi.fn() as never;
    window.innerWidth = 1280;
});

afterEach(cleanup);

it.each(guides.map(({ slug, title }) => [slug, title]))(
    "shows the guide %s without leftover marks",
    (slug, title) => {
        const { container } = show(`/docs/${slug}`);

        expect(screen.getByRole("heading", { level: 1 }).textContent).toBe(title);
        container.querySelectorAll("pre, code").forEach((code) => code.remove());
        expect(container.textContent).not.toMatch(/\*\*|`|\]\(/);
        expect(
            new Set([...container.querySelectorAll("[id]")].map(({ id }) => id)).size
        ).toBe(container.querySelectorAll("[id]").length);
    }
);

it("starts with the first guide and leads to the next", () => {
    show("/docs");

    for (const link of screen.getAllByRole("link", { current: "page" })) {
        expect(link.textContent).toBe(guides[0].title);
    }

    expect(screen.getByRole("heading", { level: 1 }).textContent).toBe(
        guides[0].title
    );
    expect(
        screen
            .getByRole("navigation", { name: "Previous and next guide" })
            .querySelector("a")
            ?.getAttribute("href")
    ).toBe(`/docs/${guides[1].slug}`);
});

it("explains every node of the editor with its settings and an example", () => {
    const pages = guides.filter(({ parent }) => parent === "nodes");

    expect(pages.map(({ title }) => title).sort()).toEqual(
        Object.values(NODE_REGISTRY)
            .map(({ label }) => label)
            .sort()
    );

    for (const { title, sections } of pages) {
        expect(
            sections.some(({ blocks }) =>
                blocks.some(({ type }) => type === "settings")
            ),
            title
        ).toBe(true);
        expect(
            sections.some((section) => section.title.startsWith("Example")),
            title
        ).toBe(true);
    }
});

it("offers the guides when there is none at the address", () => {
    show("/docs/unknown");

    expect(screen.getByText("Guide not found")).toBeTruthy();
    expect(screen.getAllByRole("link")).toHaveLength(
        guides.filter(({ parent }) => !parent).length
    );
});

it("has a file for every picture on every device, and uses every file", () => {
    const used = blocks.flatMap((block) =>
        block.type === "image" || block.type === "settings"
            ? [block.name] : []
    );

    for (const name of used) {
        for (const device of devices) {
            expect(docsImage(name, device).src, `${device}/${name}`).toBeTruthy();
        }
    }

    expect(
        Object.keys(import.meta.glob("./images/**/*.webp")).filter(
            (file) => !used.some((name) => file.endsWith(`/${name}.webp`))
        )
    ).toEqual([]);
});

it("shows the pictures of the chosen device, also in the next guide", () => {
    window.innerWidth = 390;
    const { container } = show("/docs/first-workflow");
    const pictures = () =>
        [...container.querySelectorAll("article img")].map(
            (img) => img.getAttribute("src")?.match(/images\/(\w+)\//)?.[1]
        );

    expect(new Set(pictures())).toEqual(new Set(["mobile"]));

    fireEvent.click(screen.getByRole("button", { name: "Tablet" }));
    expect(new Set(pictures())).toEqual(new Set(["tablet"]));

    fireEvent.click(
        within(
            screen.getByRole("navigation", { name: "Previous and next guide" })
        ).getAllByRole("link")[1]
    );
    expect(new Set(pictures())).toEqual(new Set(["tablet"]));
    expect(
        screen.getByRole("button", { name: "Tablet" }).getAttribute("aria-pressed")
    ).toBe("true");
});

it("links only to pages and guides that exist", () => {
    const links = [...JSON.stringify(guides).matchAll(/\]\((\/[^)]*)\)/g)].map(
        ([, to]) => to
    );

    expect(links.length).toBeGreaterThan(20);

    for (const to of links) {
        const slug = to.match(/^\/docs\/(.+)$/)?.[1];

        if (slug) expect(guides.map((guide) => guide.slug)).toContain(slug);
        else expect(app).toContain(`path="${to}"`);
    }
});

it("shows JSON examples that can be used as they are", () => {
    for (const block of blocks) {
        if (block.type === "code" && /^[{[]/.test(block.code)) {
            expect(() => JSON.parse(block.code), block.label).not.toThrow();
        }
    }
});

it("opens and closes the list of nodes in the menu", () => {
    show("/docs/roles");

    const menu = within(screen.getByRole("navigation", { name: "Guides" }));
    const button = menu.getByRole("button", { name: "Pages of All nodes explained" });

    expect(menu.queryByRole("link", { name: "Delay" })).toBeNull();

    fireEvent.click(button);
    expect(button.getAttribute("aria-expanded")).toBe("true");

    // Stays open on a page of the list, until it is closed.
    fireEvent.click(menu.getByRole("link", { name: "Delay" }));
    expect(
        menu.getByRole("link", { name: "Delay" }).getAttribute("aria-current")
    ).toBe("page");

    fireEvent.click(button);
    expect(menu.queryByRole("link", { name: "Delay" })).toBeNull();

    // Another guide, and back again.
    fireEvent.click(menu.getByRole("link", { name: "Templates" }));
    fireEvent.click(menu.getByRole("link", { name: "All nodes explained" }));
    expect(menu.getByRole("link", { name: "Delay" })).toBeTruthy();
});
