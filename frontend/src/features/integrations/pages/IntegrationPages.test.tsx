import {
    act,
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
import { askUser } from "../../../utils/dialog";
import { useAuthStore } from "../../auth/authStore";
import type { IntegrationConnection } from "../types/integration";
import { categories, services } from "../utils/services";
import IntegrationMarketplacePage from "./IntegrationMarketplacePage";
import OAuthCallbackPage from "./OAuthCallbackPage";

vi.mock("../../../utils/dialog", () => ({ askUser: vi.fn() }));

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

const show = () =>
    render(
        <MemoryRouter>
            <IntegrationMarketplacePage />
        </MemoryRouter>
    );

describe("integrations page", () => {
    const open = async () => {
        show();

        await screen.findByRole("article", { name: "Slack" });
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
        press("Save Connection");

        expect((await screen.findByRole("alert")).textContent).toBe(
            "A valid Discord webhook URL is required."
        );
        expect(
            (screen.getByLabelText("Discord webhook URL") as HTMLInputElement)
                .value
        ).toBe("wrong");

        vi.mocked(integrationApi.create).mockResolvedValueOnce(connection());
        type("Discord webhook URL", "right");
        press("Save Connection");

        await screen.findByRole("article", { name: "Alerts" });
        expect(screen.getByRole("status").textContent).toBe(
            '"Alerts" was connected.'
        );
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
        press("Save Connection");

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

    it("asks for each secret of an app without a sign-in", async () => {
        vi.mocked(integrationApi.catalog).mockResolvedValue({
            providers: [
                { id: "slack", name: "Slack", auth: "oauth", available: true },
                { id: "trello", name: "Trello", auth: "token", available: true },
            ],
            actions: [],
        });
        vi.mocked(integrationApi.create).mockResolvedValue(
            connection({ provider: "trello" })
        );
        await open();
        press("Connect: Trello");

        for (const label of ["API key", "Token"]) {
            expect(
                (screen.getByLabelText(label) as HTMLInputElement).type
            ).toBe("password");
        }

        type("API key", "key");
        type("Token", "secret");
        press("Save Connection");

        await waitFor(() =>
            expect(integrationApi.create).toHaveBeenCalledWith(
                "org",
                "trello",
                "Trello Connection",
                { api_key: "key", token: "secret" }
            )
        );
    });

    it("hides only what is secret", async () => {
        vi.mocked(integrationApi.catalog).mockResolvedValue({
            providers: [
                { id: "slack", name: "Slack", auth: "oauth", available: true },
                { id: "jira", name: "Jira", auth: "token", available: true },
            ],
            actions: [],
        });
        await open();
        press("Connect: Jira");

        expect(
            ["Jira site", "Email address", "API token"].map(
                (label) =>
                    (screen.getByLabelText(label) as HTMLInputElement).type
            )
        ).toEqual(["text", "text", "password"]);
    });

    it("remembers the attempt before leaving for the provider", async () => {
        vi.mocked(integrationApi.startOAuth).mockResolvedValue({
            authorization_url: "#provider",
            state: "state",
            browser_proof: "proof",
        });
        await open();
        press("Connect: Slack");
        press("Continue to Slack");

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
        vi.mocked(askUser).mockResolvedValueOnce(false).mockResolvedValueOnce(true);
        await open();

        expect(screen.getByText("1 connected")).toBeTruthy();
        // On the service and on the connection.
        expect(screen.getAllByText("Needs reconnecting")).toHaveLength(2);

        press("Disconnect Alerts");
        await act(async () => {});
        expect(vi.mocked(askUser).mock.calls[0][0].subject).toBe("Alerts");
        expect(integrationApi.disconnect).not.toHaveBeenCalled();

        press("Disconnect Alerts");
        await screen.findByText("Disconnected (1)");
        expect(integrationApi.disconnect).toHaveBeenCalledWith("org", "c1");
        expect(
            screen.queryByRole("button", { name: "Disconnect Alerts" })
        ).toBeNull();
    });

    it("says when every connection is disconnected", async () => {
        vi.mocked(integrationApi.connections).mockResolvedValue([
            connection({ status: "disconnected" }),
        ]);
        await open();

        expect(screen.getByText("No active connections")).toBeTruthy();
        expect(screen.queryByText("No connections yet")).toBeNull();
    });

    it("only offers what can be connected", async () => {
        vi.mocked(integrationApi.connections).mockResolvedValue([connection()]);
        await open();

        const offered = () =>
            screen
                .queryAllByRole("button")
                .map((button) => button.getAttribute("aria-label"));

        expect(offered()).toEqual([
            "Connect: Slack",
            "Add another: Discord",
            "Connect: HTTP API",
            "Disconnect Alerts",
        ]);
        expect(
            screen.getByRole("article", { name: "Gmail" }).textContent
        ).toContain("Needs setup");

        cleanup();
        signIn("integrations.view");
        await open();
        expect(offered()).toEqual([]);
    });

    it("reconnects with the same name", async () => {
        vi.mocked(integrationApi.connections).mockResolvedValue([
            connection({
                provider: "slack",
                name: "Team",
                status: "reconnect_required",
            }),
        ]);
        await open();
        expect(
            screen.getByRole("article", { name: "Slack" }).textContent
        ).toContain("Needs reconnecting");
        press("Reconnect Team");

        expect(
            (screen.getByLabelText("Connection name") as HTMLInputElement).value
        ).toBe("Team");
        expect(
            screen.getByRole("button", { name: "Continue to Slack" })
        ).toBeTruthy();
    });

    it("groups the services by category, the most used first", async () => {
        await open();

        expect(
            screen
                .getAllByRole("heading", { level: 3 })
                .map((heading) => heading.textContent)
        ).toEqual(["Email and messaging", "Developer tools"]);
        expect(
            screen
                .getAllByRole("article")
                .map((card) => card.getAttribute("aria-label"))
        ).toEqual(["Gmail", "Slack", "Discord", "HTTP API"]);
    });

    it("has every service in one category", () => {
        expect(categories.flatMap((item) => item.services).sort()).toEqual(
            Object.keys(services).sort()
        );
    });

    it("finds services by name", async () => {
        await open();
        const search = (value: string) => type("Search integrations", value);

        search(" DISC ");
        expect(
            screen
                .getAllByRole("article")
                .map((card) => card.getAttribute("aria-label"))
        ).toEqual(["Discord"]);

        // The name of a category finds all of its services.
        search("messaging");
        expect(screen.getAllByRole("article")).toHaveLength(3);

        search("nothing");
        expect(screen.getByText("No service matches your search.")).toBeTruthy();
    });

    it("does not say there are no connections when loading fails", async () => {
        vi.mocked(integrationApi.connections).mockRejectedValue(new Error());
        show();

        await screen.findByText("Unable to load integrations.");
        expect(screen.queryByText("No connections yet")).toBeNull();
    });

    it("needs permission", () => {
        signIn();
        show();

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

    const open = (
        query: string,
        saved: object | null = pending,
        service = "slack"
    ) => {
        const path = `/integrations/oauth/callback/${service}`;

        if (saved) sessionStorage.setItem(PENDING, JSON.stringify(saved));
        window.history.replaceState(null, "", path + query);

        render(
            <MemoryRouter initialEntries={[path]}>
                <Routes>
                    <Route
                        path="/integrations/oauth/callback/:provider"
                        element={<OAuthCallbackPage />}
                    />
                    <Route
                        path="/integrations"
                        element={<IntegrationMarketplacePage />}
                    />
                </Routes>
            </MemoryRouter>
        );
    };

    it("finishes the connection once and hides the code", async () => {
        vi.mocked(integrationApi.finishOAuth).mockResolvedValue(
            connection({ provider: "slack", name: "Team" })
        );
        open("?code=abc&state=state");
        expect(window.location.search).toBe("");

        press("Complete connection");

        await screen.findByText('"Team" was connected.');
        expect(integrationApi.finishOAuth).toHaveBeenCalledExactlyOnceWith(
            "org",
            "slack",
            { code: "abc", state: "state", browser_proof: "proof" }
        );
        expect(sessionStorage.getItem(PENDING)).toBeNull();
    });

    it("passes on the company that was chosen in QuickBooks", async () => {
        vi.mocked(integrationApi.finishOAuth).mockResolvedValue(
            connection({ provider: "quickbooks", name: "Books" })
        );
        open(
            "?code=abc&state=state&realmId=9130347",
            { ...pending, provider: "quickbooks" },
            "quickbooks"
        );
        press("Complete connection");

        await screen.findByText('"Books" was connected.');
        expect(integrationApi.finishOAuth).toHaveBeenCalledExactlyOnceWith(
            "org",
            "quickbooks",
            {
                code: "abc",
                state: "state",
                browser_proof: "proof",
                realm_id: "9130347",
            }
        );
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
