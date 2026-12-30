import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { AxiosError } from "axios";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

import { authService } from "../../services/authService";
import { useAuthStore } from "../auth/authStore";
import { applyTheme } from "./theme";
import ThemeMenu from "./ThemeMenu";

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
const open = () =>
    fireEvent.click(screen.getByRole("button", { name: /^Theme/ }));
const option = (name: string) =>
    screen.getByRole("radio", { name }) as HTMLInputElement;

beforeEach(() => {
    vi.resetAllMocks();
    useAuthStore.setState({ user });
});

afterEach(cleanup);

it("offers every theme and saves each choice", async () => {
    vi.mocked(authService.updateTheme).mockResolvedValue();
    render(<ThemeMenu />);
    open();

    expect(option("Light").checked).toBe(true);

    fireEvent.click(option("macOS Dark"));
    // At once, without waiting for the server.
    expect(theme()).toBe("mac-dark");
    expect(option("macOS Dark").checked).toBe(true);

    await vi.waitFor(() => {
        fireEvent.click(option("Dark"));
        expect(theme()).toBe("dark");
    });

    expect(vi.mocked(authService.updateTheme).mock.calls).toEqual([
        ["mac-dark"],
        ["dark"],
    ]);
});

it("goes back and says so when the choice can't be saved", async () => {
    vi.mocked(authService.updateTheme).mockRejectedValue(new AxiosError());
    render(<ThemeMenu />);
    open();

    fireEvent.click(option("Dark"));

    expect((await screen.findByRole("alert")).textContent).toBe(
        "Unable to save the theme."
    );
    expect(theme()).toBe("light");
});

it("shows a theme as light or dark, with the macOS design or without", () => {
    const { dataset } = document.documentElement;

    applyTheme("mac-dark");
    expect([dataset.theme, dataset.design]).toEqual(["dark", "mac"]);
    expect(localStorage.getItem("theme")).toBe("mac-dark");

    applyTheme("mac-light");
    expect([dataset.theme, dataset.design]).toEqual(["light", "mac"]);

    applyTheme("dark");
    expect([dataset.theme, dataset.design]).toEqual(["dark", undefined]);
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
