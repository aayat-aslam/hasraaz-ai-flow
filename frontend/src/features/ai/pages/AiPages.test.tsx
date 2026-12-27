import {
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
import { useAuthStore } from "../../auth/authStore";
import type { AiCredential, AiUsage } from "../types/ai";
import AiProvidersPage from "./AiProvidersPage";
import AiUsagePage from "./AiUsagePage";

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
    created_at: "",
    updated_at: "",
});

const signIn = (...permissions: string[]) =>
    useAuthStore.setState({
        user: {
            id: 1,
            name: "Ann",
            email: "ann@example.com",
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
        screen.getByPlaceholderText(
            "Enter provider API key"
        ) as HTMLInputElement;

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

        fireEvent.change(screen.getByPlaceholderText("Connection name"), {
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
        fireEvent.change(screen.getByPlaceholderText("Connection name"), {
            target: { value: "New" },
        });
        enterKey("long-enough-key");
        save();

        expect((await screen.findByRole("alert")).textContent).toBe(
            "Unable to save the AI credential."
        );
    });

    it("warns what disconnecting affects and respects Cancel", async () => {
        const confirm = vi.fn().mockReturnValueOnce(false).mockReturnValue(true);
        vi.stubGlobal("confirm", confirm);
        open();
        await screen.findByText("Main key");

        fireEvent.click(screen.getAllByText("Disconnect")[0]);

        expect(confirm.mock.calls[0][0]).toContain('Disconnect "Main key"?');
        expect(confirm.mock.calls[0][0]).toContain("will stop working");
        expect(aiApi.disconnectCredential).not.toHaveBeenCalled();

        fireEvent.click(screen.getAllByText("Disconnect")[0]);

        expect(await screen.findByText("Disconnected")).toBeTruthy();
        expect(aiApi.disconnectCredential).toHaveBeenCalledWith("org", "a");
    });

    it("explains empty lists", async () => {
        vi.mocked(aiApi.credentials).mockResolvedValue([]);
        open();

        expect(await screen.findByText(/Add an API key above/)).toBeTruthy();
        expect(screen.getByText(/No AI models are approved/)).toBeTruthy();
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
        latency_ms: 1,
        created_at: "",
    });

    const page = (rows: AiUsage[], current = 1, last = 1) => ({
        data: rows,
        current_page: current,
        last_page: last,
        total: rows.length,
    });

    it("shows calls with their cost and moves between pages", async () => {
        vi.mocked(aiApi.usage)
            .mockResolvedValueOnce(page([row("1", 2500)], 1, 2))
            .mockResolvedValueOnce(page([row("2", null)], 2, 2));
        render(<AiUsagePage />);

        expect(screen.getByText("Loading...")).toBeTruthy();
        await screen.findByText("model-1");
        expect(screen.getByText("$0.002500")).toBeTruthy();

        fireEvent.click(screen.getByText("Next"));
        expect(screen.queryByText("model-1")).toBeNull();

        await screen.findByText("model-2");
        expect(screen.getByText("Unknown")).toBeTruthy();
        expect(aiApi.usage).toHaveBeenLastCalledWith("org", 2);
    });

    it("says when there is no usage", async () => {
        vi.mocked(aiApi.usage).mockResolvedValue(page([]));
        render(<AiUsagePage />);

        expect(await screen.findByText("No AI usage yet.")).toBeTruthy();
    });

    it("does not call a failed load empty", async () => {
        vi.mocked(aiApi.usage).mockRejectedValue(new Error("offline"));
        render(<AiUsagePage />);

        await waitFor(() => screen.getByRole("alert"));
        expect(screen.queryByText("No AI usage yet.")).toBeNull();
        expect(screen.queryByText("Loading...")).toBeNull();
    });
});
