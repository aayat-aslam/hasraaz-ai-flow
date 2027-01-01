import { useEffect, useId, useRef } from "react";
import { CircleHelp, TriangleAlert } from "lucide-react";
import { useLocation } from "react-router-dom";

import {
    DANGER_BUTTON,
    PLAIN_BUTTON,
    PRIMARY_BUTTON,
    PUBLISH_BUTTON,
} from "../utils/depth";
import { cancelQuestions, useDialogs, type DialogRequest } from "../utils/dialog";

const tones = {
    normal: {
        colour: "bg-brand-blue",
        button: `hover:bg-brand-blue-dark ${PRIMARY_BUTTON}`,
        icon: CircleHelp,
    },
    publish: {
        colour: "bg-brand-green-dark",
        button: `hover:brightness-90 ${PUBLISH_BUTTON}`,
        icon: CircleHelp,
    },
    danger: {
        colour: "bg-brand-red-dark",
        button: `hover:brightness-110 ${DANGER_BUTTON}`,
        icon: TriangleAlert,
    },
};

function Dialog({ dialog }: { dialog: DialogRequest }) {
    const element = useRef<HTMLDialogElement>(null);
    const id = useId();
    const tone = tones[dialog.tone ?? "normal"];
    const Icon = dialog.icon ?? tone.icon;

    useEffect(() => {
        if (!element.current?.open) element.current?.showModal();
    }, []);

    function answer(accepted: boolean) {
        // Closing it first gives the focus back to the button that opened it.
        element.current?.close();
        dialog.answer(accepted);
    }

    return (
        <dialog
            ref={element}
            aria-labelledby={`${id}-title`}
            aria-describedby={`${id}-text`}
            // The Escape key.
            onClose={() => dialog.answer(false)}
            // Only a click on the dark area hits the dialog itself.
            onClick={(event) =>
                event.target === event.currentTarget && answer(false)
            }
            className="surface m-auto w-[min(28rem,calc(100vw-2rem))] rounded-xl border border-slate-200 bg-white p-0 text-slate-900 shadow-xl backdrop:bg-black/50"
        >
            <div className="space-y-5 p-6">
                <div className="flex items-center gap-4">
                    <span
                        className={`flex size-11 shrink-0 items-center justify-center rounded-full text-white ${tone.colour}`}
                    >
                        <Icon aria-hidden="true" size={20} />
                    </span>

                    <div className="min-w-0 space-y-1">
                        <h2 id={`${id}-title`} className="text-lg font-semibold">
                            {dialog.title}
                        </h2>

                        {dialog.subject && (
                            <p className="text-sm font-medium break-words text-gray-600">
                                {dialog.subject}
                            </p>
                        )}
                    </div>
                </div>

                <div id={`${id}-text`} className="space-y-5 text-sm">
                    <p className="text-gray-600">{dialog.text}</p>

                    {dialog.warning && (
                        <p className="flex items-start gap-2 rounded-lg bg-brand-amber/20 p-3 text-slate-900">
                            <TriangleAlert
                                aria-hidden="true"
                                size={16}
                                className="mt-0.5 shrink-0"
                            />
                            {dialog.warning}
                        </p>
                    )}
                </div>

                <div className="flex flex-wrap justify-end gap-3">
                    {!dialog.notice && (
                        <button
                            type="button"
                            onClick={() => answer(false)}
                            className={`rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium ${PLAIN_BUTTON}`}
                        >
                            Cancel
                        </button>
                    )}

                    <button
                        type="button"
                        onClick={() => answer(true)}
                        className={`rounded-lg px-4 py-2 text-sm font-medium text-white ${tone.colour} ${tone.button}`}
                    >
                        {dialog.action}
                    </button>
                </div>
            </div>
        </dialog>
    );
}

/** Shows what askUser and tellUser open, instead of the browser's own alerts. */
export default function AppDialog() {
    const dialog = useDialogs(({ dialogs }) => dialogs[0]);
    const { pathname } = useLocation();

    // The Back button also works while a dialog is open.
    useEffect(() => cancelQuestions, [pathname]);

    return dialog ? <Dialog key={dialog.id} dialog={dialog} /> : null;
}
