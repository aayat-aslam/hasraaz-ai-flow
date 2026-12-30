import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { AxiosError, type AxiosResponse } from "axios";
import { MemoryRouter, useLocation } from "react-router-dom";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

import { useAuthStore } from "../features/auth/authStore";
import { authService } from "../services/authService";
import ProfileMenu from "./ProfileMenu";

const organization = (id: string, name: string, role = "owner") => ({
    id,
    name,
    slug: id,
    role,
    permissions: [],
});

const user = {
    id: 1,
    name: "Ann",
    email: "ann@example.com",
    theme: "light" as const,
    current_organization_id: "a",
    organizations: [
        organization("a", "Alpha"),
        organization("b", "Beta", "viewer"),
    ],
};

const Address = () => <output>{useLocation().pathname}</output>;

const saved = () => localStorage.getItem("current_organization_id");

const refused = new AxiosError("failed", undefined, undefined, undefined, {
    status: 403,
    data: { message: "Organization access denied." },
} as AxiosResponse);

const openMenu = () =>
    fireEvent.click(screen.getByRole("button", { name: "Profile" }));

beforeEach(() => {
    localStorage.setItem("current_organization_id", "a");
    useAuthStore.setState({
        user,
        authenticated: true,
        connectionError: false,
    });

    render(
        <MemoryRouter initialEntries={["/workflows/1/edit"]}>
            <ProfileMenu />
            <Address />
        </MemoryRouter>
    );

    openMenu();
    fireEvent.click(screen.getByRole("button", { name: "Organization: Alpha" }));
});

afterEach(() => {
    cleanup();
    vi.restoreAllMocks();
    localStorage.clear();
});

const create = (name: string) => {
    fireEvent.click(screen.getByText("Create organization"));
    fireEvent.change(screen.getByLabelText("Organization name"), {
        target: { value: name },
    });
    fireEvent.click(screen.getByRole("button", { name: "Create" }));
};

it("switches the organization and leaves the page of the old one", async () => {
    const send = vi
        .spyOn(authService, "switchOrganization")
        .mockResolvedValue({} as never);

    fireEvent.click(screen.getByRole("button", { name: /Beta/ }));

    await screen.findByText("/dashboard");
    // The whole menu closes, and shows the new one when opened again.
    expect(screen.queryByRole("region", { name: "Profile" })).toBeNull();
    openMenu();
    screen.getByRole("button", { name: "Organization: Beta" });
    expect(send).toHaveBeenCalledWith("b");
    expect(saved()).toBe("b");
    expect(screen.queryByText("Your organizations")).toBeNull();
});

it("stays with the old one when switching fails", async () => {
    vi.spyOn(authService, "switchOrganization").mockRejectedValue(refused);

    fireEvent.click(screen.getByRole("button", { name: /Beta/ }));

    await screen.findByText("Organization access denied.");
    screen.getByRole("button", { name: "Organization: Alpha" });
    screen.getByText("/workflows/1/edit");
    expect(saved()).toBe("a");
});

it("creates an organization and switches to it", async () => {
    const send = vi
        .spyOn(authService, "createOrganization")
        .mockResolvedValue();
    vi.spyOn(authService, "me").mockResolvedValue({
        ...user,
        current_organization_id: "c",
        organizations: [...user.organizations, organization("c", "Gamma")],
    });

    create("  Gamma ");

    await screen.findByText("/dashboard");
    openMenu();
    screen.getByRole("button", { name: "Organization: Gamma" });
    expect(send).toHaveBeenCalledWith("Gamma");
    expect(saved()).toBe("c");
});

it("does not offer to create it again when only loading failed", async () => {
    vi.spyOn(authService, "createOrganization").mockResolvedValue();
    vi.spyOn(authService, "me").mockRejectedValue(new AxiosError("offline"));

    create("Gamma");

    await screen.findByText("/dashboard");
    expect(useAuthStore.getState().connectionError).toBe(true);
    expect(screen.queryByText("Create")).toBeNull();
});

it("closes the list with its button", () => {
    fireEvent.click(screen.getByRole("button", { name: "Organization: Alpha" }));

    expect(screen.queryByText("Your organizations")).toBeNull();
    expect(screen.getByRole("region", { name: "Profile" })).toBeTruthy();
});
