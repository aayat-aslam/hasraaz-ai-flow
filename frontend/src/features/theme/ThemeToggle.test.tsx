import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { AxiosError } from "axios";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

import { authService } from "../../services/authService";
import { useAuthStore } from "../auth/authStore";
import ThemeToggle from "./ThemeToggle";

vi.mock("../../services/authService", () => ({
    authService: { updateTheme: vi.fn() },
}));

const user = {
    id: 1,
    name: "Ann",
    email: "ann@example.com",
    theme: "light" as const,
    current_organization_id: null,
    organizations: [],
};

const theme = () => useAuthStore.getState().user?.theme;
const button = (name: string) => screen.findByRole("button", { name });

beforeEach(() => {
    vi.resetAllMocks();
    useAuthStore.setState({ user });
});

afterEach(cleanup);

it("switches there and back, and saves each choice", async () => {
    vi.mocked(authService.updateTheme).mockResolvedValue();
    render(<ThemeToggle />);

    fireEvent.click(await button("Switch to dark theme"));
    // At once, without waiting for the server.
    expect(theme()).toBe("dark");

    await vi.waitFor(() => {
        fireEvent.click(
            screen.getByRole("button", { name: "Switch to light theme" })
        );
        expect(theme()).toBe("light");
    });

    expect(vi.mocked(authService.updateTheme).mock.calls).toEqual([
        ["dark"],
        ["light"],
    ]);
});

it("goes back and says so when the choice can't be saved", async () => {
    vi.mocked(authService.updateTheme).mockRejectedValue(new AxiosError());
    render(<ThemeToggle />);

    fireEvent.click(await button("Switch to dark theme"));

    expect((await screen.findByRole("alert")).textContent).toBe(
        "Unable to save the theme."
    );
    expect(theme()).toBe("light");
});

it("does not change the theme of someone who logged in meanwhile", async () => {
    let fail = () => {};

    vi.mocked(authService.updateTheme).mockReturnValue(
        new Promise((_, reject) => {
            fail = () => reject(new AxiosError());
        })
    );

    const saving = useAuthStore.getState().setTheme("dark");

    useAuthStore.setState({ user: { ...user, id: 2, theme: "dark" } });
    fail();

    await expect(saving).rejects.toThrow();
    expect(theme()).toBe("dark");
});
