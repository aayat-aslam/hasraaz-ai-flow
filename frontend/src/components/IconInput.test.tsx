import { fireEvent, render, screen } from "@testing-library/react";
import { Lock } from "lucide-react";
import { expect, it } from "vitest";

import IconInput from "./IconInput";

it("shows and hides a password without submitting the form", () => {
    let submitted = false;

    render(
        <form onSubmit={() => (submitted = true)}>
            <IconInput icon={Lock} tone="red" type="password" label="Password" />
        </form>
    );

    const input = screen.getByLabelText("Password");
    expect(input.getAttribute("type")).toBe("password");

    fireEvent.click(screen.getByRole("button", { name: "Show password" }));
    expect(input.getAttribute("type")).toBe("text");

    fireEvent.click(screen.getByRole("button", { name: "Hide password" }));
    expect(input.getAttribute("type")).toBe("password");
    expect(submitted).toBe(false);
});

it("is named by its placeholder when it has no label", () => {
    render(<IconInput icon={Lock} tone="red" placeholder="Full name" />);

    expect(screen.getByRole("textbox", { name: "Full name" })).toBeTruthy();
});
