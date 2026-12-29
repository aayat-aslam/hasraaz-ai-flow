import { useState } from "react";
import { Check, Copy } from "lucide-react";

import { PLAIN_BUTTON } from "../../../utils/depth";
import { copyText } from "../../../utils/network";

interface Props {
    text: string;
    label: string;
}

export default function CopyButton({ text, label }: Props) {
    const [result, setResult] = useState<"copied" | "failed" | null>(null);

    async function copy() {
        try {
            await copyText(text);
            setResult("copied");
        } catch {
            setResult("failed");
        }

        window.setTimeout(() => setResult(null), 3000);
    }

    const Icon = result === "copied" ? Check : Copy;

    return (
        <button
            type="button"
            onClick={copy}
            className={`inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium ${PLAIN_BUTTON}`}
        >
            <Icon aria-hidden="true" className="size-4" />

            <span role="status">
                {result === "copied"
                    ? "Copied"
                    : result === "failed"
                        ? "Copy failed. Select the text instead."
                        : label}
            </span>
        </button>
    );
}
