import { expect, it } from "vitest";

import { splitCode } from "./codeBlocks";
import { codeLanguage } from "./codeLanguages";
import { highlight } from "./highlight";

it.each([
    ["only text", "Use `a` here", [{ text: "Use `a` here" }]],
    ["only code", "```php\n<?php\n```", [{ text: "<?php", language: "php" }]],
    [
        "both",
        "Intro\n\n```JS title\n  a();\n\nb();\n```\n\nEnd\n",
        [
            { text: "Intro" },
            { text: "  a();\n\nb();", language: "js" },
            { text: "End" },
        ],
    ],
    ["no language", "```\nx\n```", [{ text: "x", language: "" }]],
    ["no end", "```sql\nselect 1", [{ text: "select 1", language: "sql" }]],
    [
        "a fence inside a longer one",
        "````md\n```js\na\n```\n````",
        [{ text: "```js\na\n```", language: "md" }],
    ],
])("splits an answer with %s", (_, answer, parts) => {
    expect(splitCode(answer)).toEqual(parts);
});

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
