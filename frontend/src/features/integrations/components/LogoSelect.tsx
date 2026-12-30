import {
    useEffect,
    useId,
    useRef,
    useState,
    type KeyboardEvent,
} from "react";

import { Check, ChevronDown } from "lucide-react";

import type { IntegrationProvider } from "../types/integration";
import ServiceLogo from "./ServiceLogo";

interface Item {
    id: string;
    label: string;
    provider: IntegrationProvider;
}

interface Props {
    label: string;
    // The name is shown above the items, and the category above the name.
    groups: { id: string; name?: string; category?: string; items: Item[] }[];
    value: string;
    // Shown for a value that is not in the list, with the logo if it is known.
    placeholder: string;
    placeholderLogo?: IntegrationProvider;
    // Shown in a list without items.
    empty: string;
    disabled: boolean;
    describedBy?: string;
    onChange: (id: string) => void;
}

// How long typed letters belong to the same word.
const TYPING_PAUSE = 700;

/**
 * A dropdown with the logo of a service beside each item, which a select
 * element can't show. It takes the same keys as one, and the focus stays on
 * the button.
 */
export default function LogoSelect({
    label,
    groups,
    value,
    placeholder,
    placeholderLogo,
    empty,
    disabled,
    describedBy,
    onChange,
}: Props) {
    const id = useId();
    const list = useRef<HTMLDivElement>(null);
    const typed = useRef({ text: "", at: 0 });
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(0);

    const items = groups.flatMap((group) =>
        group.items.map((item) => ({ ...item, group: group.name }))
    );

    const selected = items.find((item) => item.id === value);
    const logo = selected?.provider ?? placeholderLogo;

    // The list can close by itself when viewing starts.
    const shown = open && !disabled;

    useEffect(() => {
        if (!shown) return;

        list.current
            ?.querySelector(`[data-index="${active}"]`)
            ?.scrollIntoView?.({ block: "nearest" });
    }, [shown, active]);

    function show() {
        setActive(Math.max(0, items.findIndex((item) => item.id === value)));
        setOpen(true);
    }

    function choose(index: number) {
        setOpen(false);

        const item = items[index];

        if (item && item.id !== value) onChange(item.id);
    }

    /** Goes to the next group or item that starts with the typed text. */
    function find(letter: string) {
        const now = Date.now();
        const continues = now - typed.current.at < TYPING_PAUSE;
        const text = (continues ? typed.current.text : "") + letter.toLowerCase();
        typed.current = { text, at: now };

        const start = shown ? active + (text.length === 1 ? 1 : 0) : 0;

        for (let step = 0; step < items.length; step++) {
            const index = (start + step) % items.length;
            const { group, label } = items[index];

            if (
                group?.toLowerCase().startsWith(text) ||
                label.toLowerCase().startsWith(text)
            ) {
                setActive(index);
                break;
            }
        }
    }

    function onKeyDown(event: KeyboardEvent) {
        const { key } = event;

        if (event.ctrlKey || event.metaKey || key === "Tab") return;

        const last = items.length - 1;
        const typing = typed.current.text !== "" &&
            Date.now() - typed.current.at < TYPING_PAUSE;

        if (key.length === 1 && (key !== " " || (shown && typing))) {
            if (!shown) show();
            find(key);
        } else if (!shown) {
            if (!["ArrowDown", "ArrowUp", "Enter", " "].includes(key)) return;
            show();
        } else if (key === "ArrowDown") setActive(Math.min(last, active + 1));
        else if (key === "ArrowUp") setActive(Math.max(0, active - 1));
        else if (key === "Home") setActive(0);
        else if (key === "End") setActive(last);
        else if (key === "Enter" || key === " ") choose(active);
        else if (key === "Escape") setOpen(false);
        else return;

        event.preventDefault();
    }

    return (
        <div className="space-y-2">
            <span id={`${id}-label`} className="block text-sm font-medium">
                {label}
            </span>

            <div className="relative">
                <button
                    type="button"
                    role="combobox"
                    disabled={disabled}
                    aria-labelledby={`${id}-label`}
                    aria-describedby={describedBy}
                    aria-haspopup="listbox"
                    aria-expanded={shown}
                    aria-controls={shown ? `${id}-list` : undefined}
                    aria-activedescendant={
                        shown && items[active] ? `${id}-${active}` : undefined
                    }
                    onClick={() => (shown ? setOpen(false) : show())}
                    onKeyDown={onKeyDown}
                    onBlur={() => setOpen(false)}
                    className="flex w-full items-center gap-2 rounded-lg border border-slate-200 bg-white p-3 text-left text-sm disabled:opacity-60"
                >
                    {logo && (
                        <ServiceLogo provider={logo} faded={!selected} small />
                    )}

                    <span className="min-w-0 flex-1 truncate">
                        {selected?.group && (
                            <span className="sr-only">
                                {selected.group}:{" "}
                            </span>
                        )}

                        {selected?.label ?? placeholder}
                    </span>

                    <ChevronDown
                        aria-hidden="true"
                        size={16}
                        className="shrink-0"
                    />
                </button>

                {shown && (
                    <div
                        ref={list}
                        id={`${id}-list`}
                        role="listbox"
                        aria-labelledby={`${id}-label`}
                        // White is see-through in the macOS themes, but their fill is not.
                        // Keeps the focus on the button, also while scrolling.
                        onMouseDown={(event) => event.preventDefault()}
                        className="absolute inset-x-0 top-full z-30 mt-1 max-h-80 overflow-y-auto overscroll-contain rounded-lg border border-slate-200 bg-[var(--fill,var(--background-color-white))] p-1 shadow-lg"
                    >
                        {items.length === 0 && (
                            <p className="p-2 text-sm text-gray-600">
                                {empty}
                            </p>
                        )}

                        {groups.map((group) => (
                            <div
                                key={group.id}
                                role={group.name ? "group" : undefined}
                                aria-labelledby={
                                    group.name ? `${id}-${group.id}` : undefined
                                }
                            >
                                {group.category && (
                                    <p className="mt-2 border-b border-slate-200 px-2 pb-1 text-sm font-semibold">
                                        {group.category}
                                    </p>
                                )}

                                {group.name && (
                                    <p
                                        id={`${id}-${group.id}`}
                                        className="px-2 pt-2 pb-1 text-xs font-medium text-gray-600"
                                    >
                                        {group.name}
                                    </p>
                                )}

                                {group.items.map((item) => {
                                    const index = items.findIndex(
                                        ({ id }) => id === item.id
                                    );

                                    return (
                                        <div
                                            key={item.id}
                                            id={`${id}-${index}`}
                                            data-index={index}
                                            role="option"
                                            aria-selected={item.id === value}
                                            onMouseMove={() => setActive(index)}
                                            onClick={() => choose(index)}
                                            className={`flex scroll-mt-8 cursor-pointer items-center gap-2 rounded-md px-2 py-2 text-sm ${
                                                index === active
                                                    ? "bg-slate-100"
                                                    : ""
                                            }`}
                                        >
                                            <ServiceLogo
                                                provider={item.provider}
                                                small
                                            />

                                            <span className="min-w-0 flex-1 break-words">
                                                {item.label}
                                            </span>

                                            {item.id === value && (
                                                <Check
                                                    aria-hidden="true"
                                                    size={16}
                                                    className="shrink-0 text-brand-blue"
                                                />
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
}
