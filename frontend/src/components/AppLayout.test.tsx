import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { afterEach, beforeEach, expect, it } from "vitest";

import { useAuthStore } from "../features/auth/authStore";
import AppLayout from "./AppLayout";

const open = () =>
    screen.getByRole("button", { name: "Menu" }).getAttribute("aria-expanded");

beforeEach(() => {
    useAuthStore.setState({
        user: {
            id: 1,
            name: "Ann",
            email: "ann@example.com",
            theme: "light",
            current_organization_id: "o1",
            organizations: [{ id: "o1", permissions: ["workflows.view"] }],
        } as never,
    });

    render(
        <MemoryRouter initialEntries={["/dashboard"]}>
            <Routes>
                <Route element={<AppLayout />}>
                    <Route path="*" element={<p>Page</p>} />
                </Route>
            </Routes>
        </MemoryRouter>
    );
});

afterEach(cleanup);

it("shows only the links the member may use and marks the current one", () => {
    const names = screen
        .getByRole("navigation", { name: "Main" })
        .querySelectorAll("a");

    expect([...names].map((link) => link.textContent)).toEqual([
        "Dashboard",
        "Workflows",
        "Templates",
        "AI Assistant",
        "Monitoring",
        "Docs",
    ]);
    expect(names[0].getAttribute("aria-current")).toBe("page");
    expect(screen.getByRole("button", { name: "Profile" })).toBeTruthy();
    expect(screen.queryByRole("button", { name: "Logout" })).toBeNull();
    // It is in the profile menu.
    expect(screen.queryByRole("button", { name: /^Organization/ })).toBeNull();
});

it("shows the billing links with billing.view only", () => {
    expect(screen.queryByRole("link", { name: "Billing & Subscription" })).toBeNull();
    expect(screen.queryByRole("link", { name: "Pricing Plans" })).toBeNull();

    act(() =>
        useAuthStore.setState(({ user }) => ({
            user: {
                ...user,
                organizations: [{ id: "o1", permissions: ["billing.view"] }],
            } as never,
        }))
    );

    expect(
        screen
            .getByRole("link", { name: "Billing & Subscription" })
            .getAttribute("href")
    ).toBe("/billing");
    expect(
        screen.getByRole("link", { name: "Pricing Plans" }).getAttribute("href")
    ).toBe("/pricing");
});

it("closes the menu after a choice, a click elsewhere or Escape", () => {
    const menu = screen.getByRole("button", { name: "Menu" });

    fireEvent.click(menu);
    expect(open()).toBe("true");
    fireEvent.click(screen.getByRole("link", { name: "Workflows" }));
    expect(open()).toBe("false");

    fireEvent.click(menu);
    fireEvent.pointerDown(screen.getByText("Page"));
    expect(open()).toBe("false");

    fireEvent.click(menu);
    fireEvent.keyDown(document, { key: "Escape" });
    expect(open()).toBe("false");
    expect(document.activeElement).toBe(menu);
});
