import { useEffect, type RefObject } from "react";

/** Closes an open menu on a click elsewhere or Escape, which goes back to its button. */
export function useDismiss(
    open: boolean,
    setOpen: (open: boolean) => void,
    menu: RefObject<HTMLElement | null>,
    button: RefObject<HTMLButtonElement | null>
) {
    useEffect(() => {
        if (!open) return;

        const onPointerDown = (event: PointerEvent) => {
            if (!menu.current?.contains(event.target as Node)) setOpen(false);
        };

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key !== "Escape") return;

            setOpen(false);
            button.current?.focus();
        };

        document.addEventListener("pointerdown", onPointerDown);
        document.addEventListener("keydown", onKeyDown);

        return () => {
            document.removeEventListener("pointerdown", onPointerDown);
            document.removeEventListener("keydown", onKeyDown);
        };
    }, [open, setOpen, menu, button]);
}
