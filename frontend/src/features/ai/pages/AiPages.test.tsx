import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from "@testing-library/react";
import { AxiosError, type AxiosResponse } from "axios";
import { MemoryRouter } from "react-router-dom";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import { aiApi } from "../../../api/aiApi";
import { askUser } from "../../../utils/dialog";
import { useAuthStore } from "../../auth/authStore";
import {
    providerNames,
    type AiCredential,
    type AiModel,
    type AiProvider,
    type AiUsage,
} from "../types/ai";
import AiProvidersPage from "./AiProvidersPage";
import AiUsagePage from "./AiUsagePage";

vi.mock("../../../utils/dialog", () => ({ askUser: vi.fn() }));

vi.mock("../../../api/aiApi", () => ({
    aiApi: {
        credentials: vi.fn(),
        models: vi.fn(),
        createCredential: vi.fn(),
        rotateCredential: vi.fn(),
        disconnectCredential: vi.fn(),
        usage: vi.fn(),
    },
}));

const key = (id: string, name: string): AiCredential => ({
    id,
    provider: "openai",
    name,
    enabled: true,
    created_at: "2026-03-04T12:00:00Z",
    updated_at: "2026-05-06T12:00:00Z",
});

const model = (changes: Partial<AiModel>): AiModel => ({
    id: 1,
    provider: "openai",
    model: "gpt-x",
    name: "GPT X",
    supports_structured_output: true,
    max_output_tokens: 4096,
    input_price_micros_per_million: 2_000_000,
    output_price_micros_per_million: null,
    enabled: true,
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

const rejected = (status: number, message: string) =>
    new AxiosError("failed", undefined, undefined, undefined, {
        status,
        data: { message },
    } as AxiosResponse);

beforeEach(() => {
    vi.resetAllMocks();
    signIn("integrations.view", "integrations.manage", "billing.view");
    vi.mocked(aiApi.models).mockResolvedValue([]);
    vi.mocked(aiApi.credentials).mockResolvedValue([
        key("a", "Main key"),
        key("b", "Spare key"),
    ]);
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

describe("AI Providers", () => {
    const open = () =>
        render(
            <MemoryRouter>
                <AiProvidersPage />
            </MemoryRouter>
        );

    const keyField = () =>
        screen.getByLabelText("API key") as HTMLInputElement;

    const enterKey = (value: string) =>
        fireEvent.change(keyField(), { target: { value } });

    const save = () => fireEvent.click(screen.getByText("Save Credential"));

    it("names the key being rotated and rotates that one", async () => {
        vi.mocked(aiApi.rotateCredential).mockResolvedValue(
            key("b", "Spare key")
        );
        open();
        await screen.findByText("Spare key");

        fireEvent.click(screen.getAllByText("Rotate Key")[1]);

        expect(
            screen.getByText("Rotate API Key: Spare key (OpenAI)")
        ).toBeTruthy();
        expect(document.activeElement).toBe(keyField());

        enterKey("new-secret-key");
        save();

        await screen.findByText("Connect AI Provider");
        expect(aiApi.rotateCredential).toHaveBeenCalledWith(
            "org",
            "b",
            "new-secret-key"
        );
        expect(keyField().value).toBe("");
    });

    it("gives the reason when saving fails and keeps the key", async () => {
        const reason = "The api key field must be at least 10 characters.";
        vi.mocked(aiApi.createCredential).mockRejectedValue(
            rejected(422, reason)
        );
        open();
        await screen.findByText("Main key");

        fireEvent.change(screen.getByLabelText(/^Connection name/), {
            target: { value: "New" },
        });
        enterKey("short");
        save();

        expect((await screen.findByRole("alert")).textContent).toBe(reason);
        expect(keyField().value).toBe("short");
    });

    it("hides the details of a server error", async () => {
        vi.mocked(aiApi.createCredential).mockRejectedValue(
            rejected(500, "SQLSTATE secret")
        );
        open();
        await screen.findByText("Main key");
        fireEvent.change(screen.getByLabelText(/^Connection name/), {
            target: { value: "New" },
        });
        enterKey("long-enough-key");
        save();

        expect((await screen.findByRole("alert")).textContent).toBe(
            "Unable to save the AI credential."
        );
    });

    it("warns what disconnecting affects and respects Cancel", async () => {
        vi.mocked(askUser).mockResolvedValueOnce(false).mockResolvedValueOnce(true);
        open();
        await screen.findByText("Main key");

        fireEvent.click(screen.getAllByText("Disconnect")[0]);

        await act(async () => {});

        expect(vi.mocked(askUser).mock.calls[0][0]).toMatchObject({
            subject: "Main key",
            text: expect.stringContaining("will stop working"),
        });
        expect(aiApi.disconnectCredential).not.toHaveBeenCalled();

        fireEvent.click(screen.getAllByText("Disconnect")[0]);

        expect(await screen.findByText("Disconnected")).toBeTruthy();
        expect(aiApi.disconnectCredential).toHaveBeenCalledWith("org", "a");
    });

    it("explains empty lists", async () => {
        vi.mocked(aiApi.credentials).mockResolvedValue([]);
        open();

        expect(await screen.findByText(/^Add an API key, then/)).toBeTruthy();
        expect(screen.getByText(/No AI models are approved/)).toBeTruthy();
    });

    it("says which providers are ready and what is missing", async () => {
        vi.mocked(aiApi.models).mockResolvedValue([
            model({}),
            model({ id: 2, provider: "gemini", name: "Gem" }),
        ]);
        open();

        const card = async (name: string) =>
            (await screen.findByRole("article", { name })).textContent;

        expect(await card("OpenAI")).toContain("2 active keys · 1 modelReady");
        expect(await card("Google Gemini")).toContain("Needs a key");
        expect(await card("Anthropic Claude")).toContain("No models");
    });

    it("does not count a disconnected key as ready", async () => {
        vi.mocked(aiApi.models).mockResolvedValue([model({})]);
        vi.mocked(aiApi.credentials).mockResolvedValue([
            { ...key("a", "Old key"), enabled: false },
        ]);
        open();

        const card = await screen.findByRole("article", { name: "OpenAI" });
        expect(card.textContent).toContain("0 active keys · 1 modelNeeds a key");
        expect(screen.getByText("Add New Key")).toBeTruthy();
    });

    it("shows model limits and prices", async () => {
        vi.mocked(aiApi.models).mockResolvedValue([
            model({ description: "Everyday work." }),
        ]);
        open();

        const cells = Array.from(
            (await screen.findByText("GPT X")).closest("tr")!.cells,
            (cell) => cell.textContent
        );
        expect(cells.slice(2)).toEqual([
            "Everyday work.",
            "Text, JSON",
            (4096).toLocaleString(),
            "$2.00",
            "Not set",
        ]);
    });

    it("shows ten models per page and searches by provider", async () => {
        vi.mocked(aiApi.models).mockResolvedValue([
            ...Array.from({ length: 12 }, (_, index) =>
                model({ id: index + 1, name: `GPT ${index + 1}` })
            ),
            model({ id: 20, provider: "aws", name: "Bedrock model" }),
        ]);
        open();

        await screen.findByText("GPT 10");
        const rows = () => document.querySelectorAll("tbody tr").length;
        expect(rows()).toBe(10);
        expect(screen.queryByText("GPT 11")).toBeNull();
        expect(screen.getByText("1–10 of 13 models")).toBeTruthy();

        fireEvent.click(screen.getByText("Next"));
        expect(rows()).toBe(3);
        expect(screen.getByText("11–13 of 13 models")).toBeTruthy();

        // A search starts at its first page again.
        const search = (value: string) =>
            fireEvent.change(screen.getByLabelText("Search by provider"), {
                target: { value },
            });
        search(" amazon ");
        expect(rows()).toBe(1);
        expect(screen.getByText("Bedrock model")).toBeTruthy();
        expect(screen.queryByText("Next")).toBeNull();

        search("AWS");
        expect(rows()).toBe(1);

        search("nobody");
        expect(rows()).toBe(0);
        expect(
            screen.getByText("No provider matches your search.")
        ).toBeTruthy();
    });

    it("prepares the form from a provider's Add key, even mid-rotation", async () => {
        open();
        await screen.findByText("Main key");
        fireEvent.click(screen.getAllByText("Rotate Key")[0]);
        enterKey("typed-for-rotation");

        fireEvent.click(screen.getByLabelText("Add Google Gemini key"));

        const provider = screen.getByLabelText("Provider");
        expect((provider as HTMLSelectElement).value).toBe("gemini");
        expect(keyField().value).toBe("");
        expect(document.activeElement).toBe(
            screen.getByLabelText(/^Connection name/)
        );
        expect(
            screen.getByText(/Get a key from/).getAttribute("href")
        ).toContain("aistudio.google.com");
    });

    it("names the provider in the API key box", async () => {
        open();
        await screen.findByText("Main key");
        expect(keyField().placeholder).toBe("Enter OpenAI API key");

        fireEvent.change(screen.getByLabelText("Provider"), {
            target: { value: "anthropic" },
        });
        expect(keyField().placeholder).toBe("Enter Anthropic Claude API key");

        // A rotation uses the connection's provider, not the selected one.
        fireEvent.click(screen.getAllByText("Rotate Key")[0]);
        expect(keyField().placeholder).toBe("Enter OpenAI API key");
    });

    it.each([
        ["microsoft", /^Azure resource name/, "my-company-ai"],
        ["aws", /^AWS region/, "us-east-1"],
    ])("asks %s for its location", async (provider, label, location) => {
        vi.mocked(aiApi.createCredential).mockResolvedValue({
            ...key("c", "New"),
            provider: provider as AiProvider,
            location,
        });
        open();
        await screen.findByText("Main key");
        expect(screen.queryByLabelText(label)).toBeNull();

        fireEvent.change(screen.getByLabelText("Provider"), {
            target: { value: provider },
        });
        fireEvent.change(screen.getByLabelText(/^Connection name/), {
            target: { value: "New" },
        });
        fireEvent.change(screen.getByLabelText(label), {
            target: { value: ` ${location} ` },
        });
        enterKey("long-enough-key");
        save();

        await screen.findByRole("status");
        expect(aiApi.createCredential).toHaveBeenCalledWith(
            expect.anything(),
            { provider, name: "New", api_key: "long-enough-key", location }
        );
        // Shown on the new connection.
        expect(screen.getByText(location)).toBeTruthy();
    });

    it("shows a card with a logo for every provider", async () => {
        open();
        await screen.findByText("Main key");

        for (const name of Object.values(providerNames)) {
            const card = screen.getByRole("article", { name });
            expect(card.querySelector("img")?.getAttribute("src")).toBeTruthy();
        }
    });

    it("confirms a saved key", async () => {
        vi.mocked(aiApi.createCredential).mockResolvedValue(key("c", "New"));
        open();
        await screen.findByText("Main key");
        fireEvent.change(screen.getByLabelText(/^Connection name/), {
            target: { value: "New" },
        });
        enterKey("long-enough-key");
        save();

        expect((await screen.findByRole("status")).textContent).toBe(
            '"New" was connected.'
        );
    });

    it("does not call the lists empty when loading fails", async () => {
        vi.mocked(aiApi.credentials).mockRejectedValue(new Error("offline"));
        open();

        await screen.findByRole("alert");
        expect(screen.queryByText(/No connections yet/)).toBeNull();
    });

    it("shows members the keys only", async () => {
        signIn("integrations.view");
        open();
        await screen.findByText("Main key");

        expect(screen.queryByText("Usage History")).toBeNull();
        expect(screen.queryByText("Connect AI Provider")).toBeNull();
        expect(screen.queryByText("Rotate Key")).toBeNull();
        expect(screen.queryByText("Add key")).toBeNull();
        expect(screen.queryByText("Disconnect")).toBeNull();
    });

    it("links to usage for roles that may see it", async () => {
        open();

        expect(await screen.findByText("Usage History")).toBeTruthy();
    });
});

describe("AI Usage", () => {
    const row = (id: string, cost: number | null): AiUsage => ({
        id,
        execution_id: "e",
        node_execution_id: "n",
        provider: "openai",
        model: `model-${id}`,
        status: "completed",
        error_code: null,
        input_tokens: 1000,
        output_tokens: 50,
        cached_input_tokens: null,
        cache_creation_tokens: null,
        estimated_cost_micros: cost,
        latency_ms: 1500,
        created_at: "2026-03-04T12:00:00Z",
        workflow_name: `Flow ${id}`,
    });

    const openUsage = () =>
        render(
            <MemoryRouter>
                <AiUsagePage />
            </MemoryRouter>
        );

    const page = (rows: AiUsage[], current = 1, last = 1) => ({
        data: rows,
        current_page: current,
        last_page: last,
        total: rows.length && 1030,
        from: rows.length ? (current - 1) * 25 + 1 : null,
        to: rows.length ? (current - 1) * 25 + rows.length : null,
        summary: {
            calls: rows.length && 30,
            completed: rows.length && 27,
            input_tokens: 9000,
            output_tokens: 500,
            estimated_cost_micros: 1_250_000,
            without_cost: 2,
        },
    });

    it("shows calls with their cost and moves between pages", async () => {
        vi.mocked(aiApi.usage)
            .mockResolvedValueOnce(page([row("1", 2500)], 1, 2))
            .mockResolvedValueOnce(page([row("2", null)], 2, 2));
        openUsage();

        expect(screen.getByText("Loading...")).toBeTruthy();
        await screen.findByText("model-1");
        expect(screen.getByText("$0.0025")).toBeTruthy();

        fireEvent.click(screen.getByText("Next"));
        expect(screen.queryByText("model-1")).toBeNull();

        await screen.findByText("model-2");
        expect(screen.getByText("Unknown")).toBeTruthy();
        expect(
            screen.getByText(`Showing 26–26 of ${(1030).toLocaleString()} calls`)
        ).toBeTruthy();
        expect(aiApi.usage).toHaveBeenLastCalledWith("org", 2);
    });

    it("shows totals for all calls, also while a page loads", async () => {
        vi.mocked(aiApi.usage)
            .mockResolvedValueOnce(page([row("1", 2500)], 1, 2))
            .mockReturnValueOnce(new Promise(() => {}));
        openUsage();

        await screen.findByText("$1.25");
        fireEvent.click(screen.getByText("Next"));

        expect(screen.getByText("Loading...")).toBeTruthy();
        expect(screen.getByText("90%")).toBeTruthy();
        expect(screen.getByText("27 of 30 calls")).toBeTruthy();
        expect(screen.getByText((9500).toLocaleString())).toBeTruthy();
        expect(
            screen.getByText("Not counting 2 calls with an unknown cost")
        ).toBeTruthy();
    });

    it("explains calls that did not succeed", async () => {
        const failed = (
            id: string,
            status: AiUsage["status"],
            error_code: string
        ) => ({ ...row(id, null), input_tokens: null, status, error_code });

        vi.mocked(aiApi.usage).mockResolvedValue(
            page([
                failed("1", "rejected", "provider_http_401"),
                failed("2", "unknown", "provider_http_500"),
                failed("3", "failed", "some_new_code"),
            ])
        );
        openUsage();

        const cells = (await screen.findAllByRole("row"))
            .slice(1)
            .map((item) =>
                Array.from(
                    (item as HTMLTableRowElement).cells,
                    (cell) => cell.textContent
                )
            );

        expect(cells[0].slice(1, 7)).toEqual([
            "Flow 1",
            "RejectedThe provider rejected the API key.",
            "–",
            "–",
            "–",
            "1.5 s",
        ]);
        expect(cells[1][2]).toContain("Unconfirmed");
        expect(cells[1][2]).toContain("may still charge");
        expect(cells[1][5]).toBe("Unknown");
        expect(cells[2][2]).toBe("FailedThe call didn't succeed.");
    });

    it("says when there is no usage", async () => {
        vi.mocked(aiApi.usage).mockResolvedValue(page([]));
        openUsage();

        expect(await screen.findByText("No AI usage yet.")).toBeTruthy();
        expect(screen.queryByText(/^Showing/)).toBeNull();
    });

    it("does not call a failed load empty", async () => {
        vi.mocked(aiApi.usage).mockRejectedValue(new Error("offline"));
        openUsage();

        await waitFor(() => screen.getByRole("alert"));
        expect(screen.queryByText("No AI usage yet.")).toBeNull();
        expect(screen.queryByText("Loading...")).toBeNull();
    });
});
