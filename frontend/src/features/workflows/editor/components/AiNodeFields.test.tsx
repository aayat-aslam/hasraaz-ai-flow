import {
    cleanup,
    fireEvent,
    render,
    screen,
} from "@testing-library/react";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

import { aiApi } from "../../../../api/aiApi";
import AiNodeFields from "./AiNodeFields";

vi.mock("../../../../api/aiApi", () => ({
    aiApi: { credentials: vi.fn(), models: vi.fn() },
}));

const model = (provider: string, id: string) => ({
    provider,
    model: id,
    name: id.toUpperCase(),
    supports_structured_output: true,
    max_output_tokens: 1000,
});

const key = (provider: string, id: string, enabled = true) => ({
    id,
    provider,
    name: `Key ${id}`,
    enabled,
});

beforeEach(() => {
    vi.mocked(aiApi.models).mockResolvedValue([
        model("openai", "o1"),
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
        <AiNodeFields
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

it("offers only active keys and models of the provider", async () => {
    const onChange = show({ provider: "openai", model: "" });

    await screen.findByText("Key a");

    expect(options("API Key")).toEqual(["Choose an API key", "Key a"]);
    expect(options("Model")).toEqual(["Choose a model", "O1"]);

    fireEvent.change(screen.getByLabelText("API Key"), {
        target: { value: "a" },
    });

    expect(onChange).toHaveBeenCalledWith(
        { credential_id: "a" },
        "credential_id"
    );
});

it("clears the key and model when the provider changes", () => {
    const onChange = show({
        provider: "openai",
        model: "o1",
        credential_id: "a",
    });

    fireEvent.change(screen.getByLabelText("AI Provider"), {
        target: { value: "gemini" },
    });

    expect(onChange).toHaveBeenCalledWith(
        { provider: "gemini", model: "", credential_id: null },
        "provider"
    );
});

it("shows a saved model that is no longer approved", async () => {
    show({ provider: "openai", model: "old" });

    expect(await screen.findByText("old (unavailable)")).toBeTruthy();
});

it("says when the provider has no key or model", async () => {
    show({ provider: "anthropic" });

    expect(await screen.findByText(/No Anthropic API key yet/)).toBeTruthy();
    expect(screen.getByText(/No Anthropic model is approved/)).toBeTruthy();
});

it("sends the token limit as a number, or null when empty", () => {
    const onChange = show({ provider: "openai", max_output_tokens: 5 });
    const field = screen.getByLabelText("Output Token Limit");

    fireEvent.change(field, { target: { value: "300" } });
    fireEvent.change(field, { target: { value: "" } });

    expect(onChange.mock.calls.map(([changes]) => changes)).toEqual([
        { max_output_tokens: 300 },
        { max_output_tokens: null },
    ]);
});

it("asks for the fields of a JSON answer only", () => {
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
