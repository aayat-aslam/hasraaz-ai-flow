import type { LucideIcon } from "lucide-react";
import { create } from "zustand";

export interface DialogOptions {
    title: string;
    // What it is about, such as the name of a connection.
    subject?: string;
    text: string;
    warning?: string;
    // The button that goes on.
    action: string;
    tone?: "danger" | "publish";
    icon?: LucideIcon;
}

export interface DialogRequest extends DialogOptions {
    id: number;
    // A notice has nothing to cancel.
    notice: boolean;
    answer: (accepted: boolean) => void;
}

/** The dialogs to show, one after another. AppDialog draws the first. */
export const useDialogs = create<{ dialogs: DialogRequest[] }>(() => ({
    dialogs: [],
}));

let lastId = 0;

function open(options: DialogOptions, notice: boolean): Promise<boolean> {
    return new Promise((resolve) => {
        const id = ++lastId;

        const answer = (accepted: boolean) => {
            useDialogs.setState(({ dialogs }) => ({
                dialogs: dialogs.filter((dialog) => dialog.id !== id),
            }));
            resolve(accepted);
        };

        useDialogs.setState(({ dialogs }) => ({
            dialogs: [...dialogs, { ...options, id, notice, answer }],
        }));
    });
}

/** Asks before something is done. False if the user cancels. */
export const askUser = (options: DialogOptions) => open(options, false);

/** Tells the user something that they must not miss. */
export const tellUser = (options: Omit<DialogOptions, "action">) =>
    open({ ...options, action: "OK" }, true);

/** A question belongs to its page, but a notice also matters on the next. */
export function cancelQuestions(): void {
    for (const dialog of useDialogs.getState().dialogs) {
        if (!dialog.notice) dialog.answer(false);
    }
}
