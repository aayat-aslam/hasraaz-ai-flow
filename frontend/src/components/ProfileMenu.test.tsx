import { act, cleanup, fireEvent, render, screen, within } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import { afterEach, expect, it, vi } from "vitest";

import { useAuthStore } from "../features/auth/authStore";
import { authService } from "../services/authService";
import { squarePhoto } from "../utils/avatar";
import ProfileMenu from "./ProfileMenu";

vi.mock("../services/authService", () => ({
    authService: { uploadAvatar: vi.fn(), deleteAvatar: vi.fn() },
}));

// jsdom has no canvas.
vi.mock("../utils/avatar", () => ({
    avatarUrl: (avatar: string) => `/avatars/${avatar}`,
    squarePhoto: vi.fn(),
}));

const logout = vi.fn();

const show = (name = "Ann Mary Lee") => {
    useAuthStore.setState({
        logout,
        user: {
            id: 1, name, email: "ann@example.com", theme: "light",
            current_organization_id: "two",
            organizations: [
                { id: "one", name: "Acme", slug: "", role: "owner", permissions: [] },
                { id: "two", name: "Second", slug: "", role: "viewer", permissions: [] },
            ],
        },
    });
    render(<ProfileMenu />, { wrapper: MemoryRouter });

    return screen.getByRole("button", { name: "Profile" });
};

const profile = () => screen.queryByRole("region", { name: "Profile" });

afterEach(() => {
    cleanup();
    vi.resetAllMocks();
});

it("shows the profile and logs out from it", () => {
    const button = show();

    expect(button.textContent).toBe("AL");
    expect(profile()).toBeNull();
    expect(screen.queryByRole("button", { name: "Logout" })).toBeNull();

    fireEvent.click(button);
    const opened = within(profile()!);
    expect(opened.getByText("Ann Mary Lee")).toBeTruthy();
    expect(opened.getByText("ann@example.com")).toBeTruthy();
    expect(opened.getByText("Second")).toBeTruthy();
    expect(opened.getByText("viewer")).toBeTruthy();

    fireEvent.click(opened.getByRole("button", { name: "Logout" }));
    expect(logout).toHaveBeenCalledOnce();
});

it("closes with the button, a click elsewhere or Escape", () => {
    const button = show();

    fireEvent.click(button);
    fireEvent.click(button);
    expect(profile()).toBeNull();

    fireEvent.click(button);
    fireEvent.pointerDown(profile()!);
    expect(profile()).toBeTruthy();
    fireEvent.pointerDown(document.body);
    expect(profile()).toBeNull();

    fireEvent.click(button);
    fireEvent.keyDown(document, { key: "Escape" });
    expect(profile()).toBeNull();
    expect(document.activeElement).toBe(button);
});

it("uses one letter for a single name", () => {
    expect(show("élise").textContent).toBe("É");
});

const choose = () =>
    act(async () => {
        fireEvent.change(screen.getByLabelText("Photo"), {
            target: { files: [new File(["x"], "me.png")] },
        });
    });

const photo = new Blob(["small"]);
const image = () => screen.getByRole("button", { name: "Profile" }).querySelector("img");

it("adds a photo, and removes it again", async () => {
    vi.mocked(squarePhoto).mockResolvedValue(photo);
    vi.mocked(authService.uploadAvatar).mockResolvedValue("new.jpg");
    const button = show();
    fireEvent.click(button);
    expect(screen.queryByRole("button", { name: "Remove photo" })).toBeNull();

    await choose();
    expect(authService.uploadAvatar).toHaveBeenCalledWith(photo);
    expect(image()?.getAttribute("src")).toBe("/avatars/new.jpg");
    expect(screen.getByRole("button", { name: "Change photo" })).toBeTruthy();

    await act(async () => {
        fireEvent.click(screen.getByRole("button", { name: "Remove photo" }));
    });
    expect(authService.deleteAvatar).toHaveBeenCalledOnce();
    expect(image()).toBeNull();
    expect(button.textContent).toBe("AL");
});

it("explains a file that is no photo and a failed upload", async () => {
    fireEvent.click(show());

    vi.mocked(squarePhoto).mockRejectedValueOnce(new Error());
    await choose();
    expect(screen.getByRole("alert").textContent).toContain("can't be used");
    expect(authService.uploadAvatar).not.toHaveBeenCalled();

    vi.mocked(squarePhoto).mockResolvedValue(photo);
    vi.mocked(authService.uploadAvatar).mockRejectedValue(new Error());
    await choose();
    expect(screen.getByRole("alert").textContent).toBe("Unable to save the photo.");
    expect(image()).toBeNull();
    expect(screen.getByRole("button", { name: "Add photo" })).toBeTruthy();
});

it("shows the initials when the photo can't be loaded", () => {
    const button = show();
    act(() =>
        useAuthStore.setState(({ user }) => ({
            user: user && { ...user, avatar: "gone.jpg" },
        }))
    );

    fireEvent.error(image()!);
    expect(button.textContent).toBe("AL");
});
