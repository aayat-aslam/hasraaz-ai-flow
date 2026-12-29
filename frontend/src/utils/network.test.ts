import { afterEach, expect, it, vi } from "vitest";

import { copyText, reachable, uuid } from "./network";

afterEach(() => vi.unstubAllGlobals());

it("finds local addresses from another device", () => {
    const phone = "192.168.1.10";

    expect(reachable("http://localhost:8000/api/v1", phone)).toBe(
        "http://192.168.1.10:8000/api/v1"
    );
    expect(reachable("127.0.0.1", phone)).toBe(phone);
    expect(reachable("https://api.example.com/localhost", phone)).toBe(
        "https://api.example.com/localhost"
    );
    expect(reachable("localhost.example.com", phone)).toBe("localhost.example.com");
    expect(reachable("/api/v1", phone)).toBe("/api/v1");
    expect(reachable(undefined, phone)).toBeUndefined();
});

it("keeps addresses on the computer itself", () => {
    expect(reachable("http://127.0.0.1:8000", "localhost")).toBe("http://127.0.0.1:8000");
});

it("makes ids without HTTPS", () => {
    const { getRandomValues } = crypto;
    vi.stubGlobal("crypto", { getRandomValues: getRandomValues.bind(crypto) });

    const ids = [uuid(), uuid()];

    expect(ids[0]).toMatch(/^[\da-f]{8}-[\da-f]{4}-4[\da-f]{3}-[89ab][\da-f]{3}-[\da-f]{12}$/);
    expect(ids[0]).not.toBe(ids[1]);
});

it("copies without HTTPS", async () => {
    vi.stubGlobal("navigator", {});
    let copied = "";
    document.execCommand = vi.fn(() => {
        copied = document.querySelector("textarea")!.value;
        return true;
    });

    await copyText("Hello");
    expect(copied).toBe("Hello");
    expect(document.querySelector("textarea")).toBeNull();

    vi.mocked(document.execCommand).mockReturnValue(false);
    await expect(copyText("Hello")).rejects.toThrow();
});
