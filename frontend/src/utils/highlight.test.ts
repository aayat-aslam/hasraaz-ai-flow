import { expect, it } from "vitest";

import { codeLanguage } from "./codeLanguages";
import { highlight } from "./highlight";

it("colours known languages without changing the code", async () => {
    const code = '<?php\n\nfunction a(string $b): bool {\n    return "x" === $b;\n}';
    const lines = await highlight(code, "php");

    expect(
        lines!.map((line) => line.map(({ content }) => content).join("")).join("\n")
    ).toBe(code);

    for (const theme of ["--code-light", "--code-dark"]) {
        const colours = lines!.flat().map(({ htmlStyle }) => htmlStyle?.[theme]);
        expect(new Set(colours).size).toBeGreaterThan(3);
    }

    expect(await highlight("a", "plaintext")).toBeNull();
});

it("knows a language by its other names", () => {
    expect(codeLanguage("py")).toMatchObject({ id: "python", extension: "py" });
    expect(codeLanguage("constructor")).toMatchObject({
        id: "plaintext", name: "constructor", extension: "txt",
    });
    expect(codeLanguage("").name).toBe("Plain Text");
});
