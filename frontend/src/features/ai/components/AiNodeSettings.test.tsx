import {
    cleanup,
    fireEvent,
    render,
    screen,
} from "@testing-library/react";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

import { aiApi } from "../../../api/aiApi";
import type { AiCredential, AiModel, AiProvider } from "../types/ai";
import AiNodeSettings from "./AiNodeSettings";

vi.mock("../../../api/aiApi", () => ({
    aiApi: { credentials: vi.fn(), models: vi.fn() },
}));

let nextId = 1;

const model = (
    provider: AiProvider,
    id: string,
    changes: Partial<AiModel> = {}
): AiModel => ({
    id: nextId++,
    provider,
    model: id,
    name: id.toUpperCase(),
    supports_structured_output: true,
    max_output_tokens: 1000,
    input_price_micros_per_million: null,
    output_price_micros_per_million: null,
    enabled: true,
    ...changes,
});

const key = (
    provider: AiProvider,
    id: string,
    enabled = true
): AiCredential => ({
    id,
    provider,
    name: `Key ${id}`,
    enabled,
    created_at: "",
    updated_at: "",
});

beforeEach(() => {
    vi.mocked(aiApi.models).mockResolvedValue([
        model("openai", "o1"),
        model("openai", "o2", {
            supports_structured_output: false,
            max_output_tokens: 200,
        }),
        model("gemini", "g1"),
    ]);
    vi.mocked(aiApi.credentials).mockResolvedValue([
        key("openai", "a"),
        key("openai", "b", false),
        key("gemini", "c"),
    ]);
});

afterEach(cleanup);

const show = (data: Record<string, unknown>) => {
    const onChange = vi.fn();

    render(
        <AiNodeSettings
            organizationId="org"
            data={data}
            readOnly={false}
            onChange={onChange}
        />
    );

    return onChange;
};

const options = (label: string) =>
    Array.from(
        (screen.getByLabelText(label) as HTMLSelectElement).options,
        (option) => option.text
    );

const change = (label: string, value: string) =>
    fireEvent.change(screen.getByLabelText(label), { target: { value } });

it("offers only active connections and models of the provider", async () => {
    show({ provider: "openai" });
    await screen.findByText("Key a");

    expect(aiApi.credentials).toHaveBeenCalledWith("org");
    expect(options("API Connection")).toEqual(["Select connection", "Key a"]);
    expect(options("AI Model")).toEqual(["Select model", "O1", "O2"]);
});

it("names the changed field, so undo keeps fields apart", async () => {
    const onChange = show({ provider: "openai", label: "Reply" });
    await screen.findByText("Key a");

    change("API Connection", "a");
    change("AI Model", "o1");
    change("Prompt", "Hi");
    change("Provider", "gemini");

    expect(onChange.mock.calls.map(([, field]) => field)).toEqual([
        "credential_id",
        "model",
        "prompt",
        "provider",
    ]);
    expect(onChange.mock.calls[0][0]).toEqual({
        provider: "openai",
        label: "Reply",
        credential_id: "a",
    });
});

it("clears the connection and model when the provider changes", () => {
    const onChange = show({
        provider: "openai",
        model: "o1",
        credential_id: "a",
    });

    change("Provider", "gemini");

    expect(onChange.mock.calls[0][0]).toMatchObject({
        provider: "gemini",
        model: "",
        credential_id: "",
    });
});

it("keeps settings the new model allows and resets the others", async () => {
    const onChange = show({
        provider: "openai",
        response_format: "json",
        max_output_tokens: 500,
    });
    await screen.findByText("O1");

    change("AI Model", "o1");
    change("AI Model", "o2");

    // The field is controlled, so each change starts from the same data.
    expect(onChange.mock.calls.map(([data]) => data)).toMatchObject([
        { model: "o1", response_format: "json", max_output_tokens: 500 },
        { model: "o2", response_format: "text", max_output_tokens: null },
    ]);
});

it("leaves the token limit to the server unless one is entered", () => {
    const onChange = show({ provider: "openai" });
    const field = screen.getByLabelText(
        "Maximum Output Tokens"
    ) as HTMLInputElement;

    expect(field.value).toBe("");
    change("Maximum Output Tokens", "300");
    cleanup();

    const onClear = show({ provider: "openai", max_output_tokens: 300 });
    change("Maximum Output Tokens", "");

    expect(onChange.mock.calls[0][0].max_output_tokens).toBe(300);
    expect(onClear.mock.calls[0][0].max_output_tokens).toBeNull();
});

it("shows saved choices that are no longer available", async () => {
    show({ provider: "openai", model: "old", credential_id: "b" });

    expect(await screen.findByText("old (unavailable)")).toBeTruthy();
    expect(screen.getByText("Key b (unavailable)")).toBeTruthy();
});

it("asks for JSON fields only for a JSON answer", () => {
    show({ provider: "openai" });
    expect(screen.queryByLabelText("JSON Fields")).toBeNull();
    cleanup();

    show({ provider: "openai", response_format: "json" });
    expect(screen.getByLabelText("JSON Fields")).toBeTruthy();
});

it("says when the lists can't be loaded", async () => {
    vi.mocked(aiApi.models).mockRejectedValue(new Error("offline"));
    show({ provider: "openai" });

    expect(await screen.findByRole("alert")).toBeTruthy();
});

it("asks ElevenLabs for a voice instead of a prompt", async () => {
    const onChange = show({ provider: "elevenlabs", voice_id: "" });
    await screen.findByText("Select model");

    expect(screen.queryByLabelText("Prompt")).toBeNull();
    expect(screen.queryByLabelText("Response Format")).toBeNull();
    expect(screen.queryByLabelText("Maximum Output Tokens")).toBeNull();

    fireEvent.change(screen.getByLabelText(/^Voice ID/), {
        target: { value: " abc123DEF456 " },
    });
    expect(onChange).toHaveBeenCalledWith(
        { provider: "elevenlabs", voice_id: "abc123DEF456" },
        "voice_id"
    );
});
