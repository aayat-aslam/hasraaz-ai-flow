import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, expect, it } from "vitest";

import FormattedText from "./FormattedText";

afterEach(cleanup);

const open = (text: string) => {
    render(<FormattedText text={text} label="Answer" />);
    return screen.getByRole("region", { name: "Answer" });
};

it("shows lists, bold text and line breaks", () => {
    const answer = open(
        "Subject: Notice\n\nDear Team,\nplease read:\n\n*   **System Audits:** Check & fix.\n*   **Awareness:** Don't click.\n\nThanks"
    );

    expect(
        Array.from(answer.querySelectorAll("li"), (item) => item.textContent)
    ).toEqual(["System Audits: Check & fix.", "Awareness: Don't click."]);
    expect(answer.querySelector("li strong")!.textContent).toBe("System Audits:");
    expect(answer.querySelectorAll("p")[1].textContent).toBe(
        "Dear Team,\nplease read:"
    );
    expect(answer.textContent).not.toContain("*");
});

it("shows headings, numbered lists, tables and inline code", () => {
    const answer = open(
        "# Plan\n\n3. Third\n4. Fourth\n\n| A | B |\n| - | - |\n| 1 | `x<y` |"
    );

    expect(screen.getByRole("heading", { name: "Plan" })).toBeTruthy();
    expect(answer.querySelector("ol")!.start).toBe(3);
    expect(answer.querySelectorAll("td")[1].textContent).toBe("x<y");
});

it("never runs what is in the text", () => {
    const answer = open(
        "<img src=x onerror=alert(1)>\n\n[bad](javascript:alert(1)) [good](https://example.com/?a=1&b=2) ![pic](https://example.com/p.png)"
    );

    expect(answer.querySelector("img")).toBeNull();
    expect(answer.textContent).toContain("<img src=x onerror=alert(1)>");
    expect(
        Array.from(answer.querySelectorAll("a"), (link) => link.href)
    ).toEqual(["https://example.com/?a=1&b=2", "https://example.com/p.png"]);
});

it("shows code between the texts around it, also without an end", () => {
    const answer = open("Intro\n\n```JS title\na();\n```\n\nEnd\n\n```sql\nselect 1");

    expect(answer.children).toHaveLength(4);
    expect(screen.getByRole("region", { name: "Code in JavaScript" })).toBeTruthy();
    expect(screen.getByRole("region", { name: "Code in SQL" })).toBeTruthy();
    expect(answer.textContent).not.toContain("```");
});
