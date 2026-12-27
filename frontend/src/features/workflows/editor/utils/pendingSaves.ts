// Saves still running after their editor was closed. Pages wait for these
// before loading a workflow, so they never show the draft from before.
const pending = new Map<string, Promise<void>>();

export function trackSave(id: string, save: Promise<void>): void {
    const tracked = save.finally(() => {
        if (pending.get(id) === tracked) {
            pending.delete(id);
        }
    });

    pending.set(id, tracked);
}

export function waitForSave(id: string): Promise<void> {
    return pending.get(id) ?? Promise.resolve();
}
