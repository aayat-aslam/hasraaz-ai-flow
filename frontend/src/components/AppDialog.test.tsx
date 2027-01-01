import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import { MemoryRouter, useNavigate } from "react-router-dom";
import { afterEach, beforeEach, expect, it } from "vitest";

import { askUser, tellUser, useDialogs } from "../utils/dialog";
import AppDialog from "./AppDialog";

function Leave() {
    const navigate = useNavigate();

    return <button onClick={() => void navigate("/next")}>Leave</button>;
}

const question = { title: "Archive it?", text: "It disappears.", action: "Archive" };

/** Opens it and gives the promise in an object, so that act doesn't wait for it. */
function ask(options = question) {
    let answer!: Promise<boolean>;
    act(() => void (answer = askUser(options)));

    return { answer };
}

beforeEach(() => {
    // Missing in jsdom.
    HTMLDialogElement.prototype.showModal = function () {
        this.open = true;
    };
    HTMLDialogElement.prototype.close = function () {
        this.open = false;
    };
    render(
        <MemoryRouter>
            <Leave />
            <AppDialog />
        </MemoryRouter>
    );
});

afterEach(() => {
    cleanup();
    useDialogs.setState({ dialogs: [] });
});

it("answers with the button that was clicked", async () => {
    const first = ask();
    expect(screen.getByRole("dialog", { name: "Archive it?" })).toBeTruthy();
    fireEvent.click(screen.getByText("Archive"));
    expect(await first.answer).toBe(true);
    expect(screen.queryByRole("dialog")).toBeNull();

    const second = ask();
    fireEvent.click(screen.getByText("Cancel"));
    expect(await second.answer).toBe(false);
});

it("cancels with Escape and a click outside, but not inside", async () => {
    const first = ask();
    fireEvent.click(screen.getByText("It disappears."));
    expect(screen.getByRole("dialog")).toBeTruthy();
    fireEvent.click(screen.getByRole("dialog"));
    expect(await first.answer).toBe(false);

    const second = ask();
    fireEvent(screen.getByRole("dialog"), new Event("close"));
    expect(await second.answer).toBe(false);
});

it("cancels a question when the page changes, but keeps a notice", async () => {
    const { answer } = ask();
    act(() => void tellUser({ title: "Not saved", text: "Try again." }));
    expect(screen.getByRole("dialog", { name: "Archive it?" })).toBeTruthy();

    fireEvent.click(screen.getByText("Leave"));

    expect(await answer).toBe(false);
    expect(screen.getByRole("dialog", { name: "Not saved" })).toBeTruthy();
    expect(screen.queryByText("Cancel")).toBeNull();

    fireEvent.click(screen.getByText("OK"));
    expect(screen.queryByRole("dialog")).toBeNull();
});
