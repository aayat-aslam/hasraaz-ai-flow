import { useEffect, type RefObject } from "react";

interface Shortcuts {
    enabled: boolean;
    canvas: RefObject<HTMLElement | null>;
    onUndo: () => void;
    onRedo: () => void;
    onDelete: () => void;
}

function isTyping(target: EventTarget | null): boolean {
    return (
        target instanceof HTMLElement &&
        target.closest("input, textarea, select") !== null
    );
}

export function useEditorShortcuts({
    enabled,
    canvas,
    onUndo,
    onRedo,
    onDelete,
}: Shortcuts) {
    useEffect(() => {
        if (!enabled) return;

        const handler = (event: KeyboardEvent) => {
            // Fields keep the browser's own undo and delete.
            if (isTyping(event.target)) return;

            const key = event.key.toLowerCase();

            if (event.ctrlKey || event.metaKey) {
                if (key === "z") {
                    event.preventDefault();

                    if (event.shiftKey) onRedo();
                    else onUndo();
                } else if (key === "y" && event.ctrlKey) {
                    event.preventDefault();
                    onRedo();
                }

                return;
            }

            // Not while a toolbar or panel button has the focus.
            const onCanvas =
                event.target === document.body ||
                canvas.current?.contains(event.target as Node);

            if (onCanvas && (key === "delete" || key === "backspace")) {
                event.preventDefault();
                onDelete();
            }
        };

        window.addEventListener("keydown", handler);

        return () => window.removeEventListener("keydown", handler);
    }, [enabled, canvas, onUndo, onRedo, onDelete]);
}
