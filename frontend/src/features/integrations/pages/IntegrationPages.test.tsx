import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from "@testing-library/react";
import { AxiosError, type AxiosResponse } from "axios";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import { integrationApi } from "../../../api/integrationApi";
import { useAuthStore } from "../../auth/authStore";
import type { IntegrationConnection } from "../types/integration";
import IntegrationMarketplacePage from "./IntegrationMarketplacePage";
import OAuthCallbackPage from "./OAuthCallbackPage";

vi.mock("../../../api/integrationApi", () => ({
    integrationApi: {
        catalog: vi.fn(),
        connections: vi.fn(),
        create: vi.fn(),
        startOAuth: vi.fn(),
        finishOAuth: vi.fn(),
        disconnect: vi.fn(),
    },
}));

const PENDING = "hasraaz:connector-oauth";

const connection = (
    changes: Partial<IntegrationConnection> = {}
): IntegrationConnection => ({
    id: "c1",
    provider: "discord",
    name: "Alerts",
    status: "active",
    scopes: [],
    expires_at: null,
    created_at: "2026-03-04T12:00:00Z",
    ...changes,
});

const signIn = (...permissions: string[]) =>
    useAuthStore.setState({
        user: {
            id: 1,
            name: "Ann",
            email: "ann@example.com",
            theme: "light",
            current_organization_id: "org",
            organizations: [
                { id: "org", name: "Org", slug: "org", role: "", permissions },
            ],
        },
    });

const rejected = (message: string) =>
    new AxiosError("failed", undefined, undefined, undefined, {
        status: 422,
        data: { message },
    } as AxiosResponse);

const type = (label: string, value: string) =>
    fireEvent.change(screen.getByLabelText(label), { target: { value } });

const press = (name: string) =>
    fireEvent.click(screen.getByRole("button", { name }));

beforeEach(() => {
    signIn("integrations.view", "integrations.manage");

    vi.mocked(integrationApi.catalog).mockResolvedValue({
        providers: [
            { id: "slack", name: "Slack", auth: "oauth", available: true },
            { id: "gmail", name: "Gmail", auth: "oauth", available: false },
            { id: "discord", name: "Discord", auth: "webhook", available: true },
            { id: "http", name: "HTTP API", auth: "credentials", available: true },
        ],
        actions: [],
    });
    vi.mocked(integrationApi.connections).mockResolvedValue([]);
});

afterEach(() => {
    cleanup();
    vi.resetAllMocks();
    vi.restoreAllMocks();
    sessionStorage.clear();
    window.history.replaceState(null, "", "/");
});

describe("integrations page", () => {
    const open = async () => {
        render(<IntegrationMarketplacePage />);

        await screen.findByText("Send messages to Slack channels.");
    };

    it("moves the focus to the form, which is above the services", async () => {
        await open();
        press("Connect: Discord");

        const name = screen.getByLabelText("Connection name");
        const card = screen.getByRole("heading", { name: "Slack" });

        expect(document.activeElement).toBe(name);
        expect(
            name.compareDocumentPosition(card) &
            Node.DOCUMENT_POSITION_FOLLOWING
        ).toBeTruthy();

        // Also when another service is chosen while the form is open.
        press("Connect: HTTP API");
        expect(document.activeElement).toBe(
            screen.getByLabelText("Connection name")
        );
    });

    it("shows the reason and keeps the form when connecting fails", async () => {
        vi.mocked(integrationApi.create).mockRejectedValueOnce(
            rejected("A valid Discord webhook URL is required.")
        );
        await open();
        press("Connect: Discord");
        type("Discord webhook URL", "wrong");
        press("Continue");

        expect((await screen.findByRole("alert")).textContent).toBe(
            "A valid Discord webhook URL is required."
        );
        expect(
            (screen.getByLabelText("Discord webhook URL") as HTMLInputElement)
                .value
        ).toBe("wrong");

        vi.mocked(integrationApi.create).mockResolvedValueOnce(connection());
        type("Discord webhook URL", "right");
        press("Continue");

        await screen.findByRole("heading", { name: "Alerts" });
        expect(integrationApi.create).toHaveBeenLastCalledWith(
            "org",
            "discord",
            "Discord Connection",
            expect.objectContaining({ webhook_url: "right" })
        );
        expect(screen.queryByRole("alert")).toBeNull();
        expect(screen.queryByLabelText("Connection name")).toBeNull();
    });

    it("asks for the fields of the chosen HTTP authentication", async () => {
        await open();
        press("Connect: HTTP API");
        type("Token or API key", "secret");
        type("Authentication type", "basic");

        expect(screen.queryByLabelText("Token or API key")).toBeNull();
        type("Approved HTTPS URL", "https://api.example.com");
        type("Username", "ann");
        type("Password", "pass");

        vi.mocked(integrationApi.create).mockResolvedValue(
            connection({ provider: "http" })
        );
        press("Continue");

        // The token of the other choice is not sent.
        await waitFor(() =>
            expect(integrationApi.create).toHaveBeenCalledWith(
                "org",
                "http",
                "HTTP API Connection",
                {
                    url: "https://api.example.com",
                    method: "GET",
                    auth_type: "basic",
                    username: "ann",
                    password: "pass",
                }
            )
        );
    });

    it("remembers the attempt before leaving for the provider", async () => {
        vi.mocked(integrationApi.startOAuth).mockResolvedValue({
            authorization_url: "#provider",
            state: "state",
            browser_proof: "proof",
        });
        await open();
        press("Connect: Slack");
        press("Continue");

        await waitFor(() => expect(window.location.hash).toBe("#provider"));
        expect(JSON.parse(sessionStorage.getItem(PENDING)!)).toEqual({
            provider: "slack",
            organizationId: "org",
            state: "state",
            browser_proof: "proof",
        });
    });

    it("names the service and status, and disconnects after asking", async () => {
        vi.mocked(integrationApi.connections).mockResolvedValue([
            connection(),
            connection({
                id: "c2",
                provider: "slack",
                name: "Team",
                status: "reconnect_required",
            }),
        ]);
        const confirm = vi.spyOn(window, "confirm").mockReturnValue(false);
        await open();

        expect(screen.getByText("1 connected")).toBeTruthy();
        expect(screen.getByText("Needs reconnecting")).toBeTruthy();

        press("Disconnect Alerts");
        expect(integrationApi.disconnect).not.toHaveBeenCalled();

        confirm.mockReturnValue(true);
        press("Disconnect Alerts");
        await screen.findByText("Disconnected");
        expect(integrationApi.disconnect).toHaveBeenCalledWith("org", "c1");
        expect(
            screen.queryByRole("button", { name: "Disconnect Alerts" })
        ).toBeNull();
    });

    it("only offers what can be connected", async () => {
        await open();

        const disabled = () =>
            screen
                .getAllByRole<HTMLButtonElement>("button")
                .filter((button) => button.disabled)
                .map((button) => button.getAttribute("aria-label"));

        expect(disabled()).toEqual(["Connect: Gmail"]);

        cleanup();
        signIn("integrations.view");
        await open();
        expect(disabled()).toHaveLength(4);
    });

    it("does not say there are no connections when loading fails", async () => {
        vi.mocked(integrationApi.connections).mockRejectedValue(new Error());
        render(<IntegrationMarketplacePage />);

        await screen.findByText("Unable to load integrations.");
        expect(screen.queryByText("No integrations connected yet.")).toBeNull();
    });

    it("needs permission", () => {
        signIn();
        render(<IntegrationMarketplacePage />);

        expect(
            screen.getByText("Integration access is unavailable.")
        ).toBeTruthy();
        expect(integrationApi.catalog).not.toHaveBeenCalled();
    });
});

describe("OAuth callback page", () => {
    const pending = {
        provider: "slack",
        organizationId: "org",
        state: "state",
        browser_proof: "proof",
    };

    const open = (query: string, saved: object | null = pending) => {
        const path = "/integrations/oauth/callback/slack";

        if (saved) sessionStorage.setItem(PENDING, JSON.stringify(saved));
        window.history.replaceState(null, "", path + query);

        render(
            <MemoryRouter initialEntries={[path]}>
                <Routes>
                    <Route
                        path="/integrations/oauth/callback/:provider"
                        element={<OAuthCallbackPage />}
                    />
                    <Route path="/integrations" element={<p>All integrations</p>} />
                </Routes>
            </MemoryRouter>
        );
    };

    it("finishes the connection once and hides the code", async () => {
        open("?code=abc&state=state");
        expect(window.location.search).toBe("");

        press("Complete connection");

        await screen.findByText("All integrations");
        expect(integrationApi.finishOAuth).toHaveBeenCalledExactlyOnceWith(
            "org",
            "slack",
            { code: "abc", state: "state", browser_proof: "proof" }
        );
        expect(sessionStorage.getItem(PENDING)).toBeNull();
    });

    it("shows why the connection failed", async () => {
        vi.mocked(integrationApi.finishOAuth).mockRejectedValue(
            rejected("This provider installation is already connected.")
        );
        open("?code=abc&state=state");
        press("Complete connection");

        expect((await screen.findByRole("alert")).textContent).toBe(
            "This provider installation is already connected."
        );
        expect(
            screen.queryByRole("button", { name: "Complete connection" })
        ).toBeNull();
    });

    it.each<[string, string, object | null]>([
        ["denied by the user", "?error=access_denied&state=state", pending],
        ["without a code", "?state=state", pending],
        ["with another state", "?code=abc&state=other", pending],
        ["not started here", "?code=abc&state=state", null],
        ["for another service", "?code=abc&state=state", { ...pending, provider: "teams" }],
        ["for another organization", "?code=abc&state=state", { ...pending, organizationId: "other" }],
    ])("refuses an attempt %s", (_, query, saved) => {
        open(query, saved);

        expect(screen.getByRole("alert").textContent).toContain(
            "Authorization was denied"
        );
        expect(screen.queryByRole("button")).toBeNull();
    });
});
