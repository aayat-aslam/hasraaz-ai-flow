import { useEffect, useRef, useState } from "react";

import { Check, Copy, FileCode } from "lucide-react";
import type { ThemedToken } from "shiki/core";

import type { EditorStatus } from "../utils/codeEditor";
import { codeLanguage, LINE_HEIGHT, PADDING, SCROLLBAR } from "../utils/codeLanguages";
import { copyText } from "../utils/network";

interface Props {
    code: string;
    // As written in the answer, such as "php". Empty when it isn't known.
    language: string;
}

const MAX_LINES = 15;

/**
 * Code in the editor of VS Code, light or dark like the rest of the app. The
 * editor is large and made for a mouse, so until it is loaded, and on small
 * screens, the code is shown without it.
 */
export default function CodeBlock({ code, language: written }: Props) {
    const { id, name, extension, colour } = codeLanguage(written);
    const label = `Code in ${name}`;
    const lines = code.split("\n");

    const place = useRef<HTMLDivElement>(null);
    const [tokens, setTokens] = useState<ThemedToken[][] | null>(null);
    const [status, setStatus] = useState<EditorStatus | null>(null);
    const [copied, setCopied] = useState(false);

    useEffect(() => {
        const controller = new AbortController();
        const { signal } = controller;

        // If either can't be loaded, the code has one colour or no editor.
        import("../utils/highlight")
            .then(({ highlight }) => highlight(code, id))
            .then((result) => {
                if (!signal.aborted) setTokens(result);
            })
            .catch(() => {});

        if (window.matchMedia?.("(min-width: 768px)").matches) {
            import("../utils/codeEditor")
                .then(({ openEditor }) => {
                    if (signal.aborted || !place.current) return;

                    return openEditor(
                        place.current,
                        code,
                        id,
                        label,
                        signal,
                        setStatus
                    );
                })
                .catch(() => {});
        }

        return () => {
            controller.abort();
            setStatus(null);
        };
    }, [code, id, label]);

    async function copy() {
        try {
            await copyText(code);
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        } catch {
            // Not allowed by the browser. It can still be selected.
        }
    }

    return (
        <div className="overflow-hidden rounded-lg border border-(--code-border) bg-(--code-page) text-(--code-text) shadow-md">
            <div className="flex items-stretch justify-between border-b border-(--code-border) bg-(--code-bar) text-[13px]">
                <span className="-mb-px flex items-center gap-2 border-t-2 border-r border-t-(--code-accent) border-r-(--code-border) bg-(--code-page) px-4 py-2">
                    <FileCode aria-hidden="true" size={15} color={colour} />
                    result.{extension}
                </span>

                <button
                    type="button"
                    onClick={copy}
                    className="m-1 flex items-center gap-1.5 rounded px-2 text-xs hover:bg-(--code-border)"
                >
                    {copied ? (
                        <Check aria-hidden="true" size={14} />
                    ) : (
                        <Copy aria-hidden="true" size={14} />
                    )}
                    {copied ? "Copied" : "Copy"}
                </button>
            </div>

            <div
                className="relative"
                style={{
                    height:
                        Math.min(lines.length, MAX_LINES) * LINE_HEIGHT +
                        // Room for a scrollbar under the last line.
                        2 * PADDING +
                        SCROLLBAR,
                }}
            >
                <div ref={place} className="absolute inset-0" />

                {!status && (
                    <pre
                        role="region"
                        aria-label={label}
                        tabIndex={0}
                        className={`absolute inset-0 overflow-auto bg-(--code-page) font-[Menlo,Monaco,Consolas,monospace] text-[13px] ${
                            // The mouse then scrolls the code, not the page.
                            lines.length > MAX_LINES
                                ? "pointer-fine:overscroll-y-contain"
                                : ""
                        }`}
                        style={{
                            lineHeight: `${LINE_HEIGHT}px`,
                            paddingBlock: PADDING,
                        }}
                    >
                        <code className="block w-max min-w-full pr-4 [font-family:inherit]">
                            {lines.map((line, index) => (
                                <span key={index} className="flex">
                                    {/* Not part of the text, so it isn't copied. */}
                                    <span
                                        aria-hidden="true"
                                        data-line={index + 1}
                                        className="sticky left-0 w-12 shrink-0 bg-(--code-page) pr-4 text-right text-(--code-number) select-none before:content-[attr(data-line)]"
                                    />
                                    <span className="whitespace-pre">
                                        {tokens?.[index]
                                            ? tokens[index].map(
                                                  (token, position) => (
                                                      <span
                                                          key={position}
                                                          className="code-token"
                                                          style={token.htmlStyle}
                                                      >
                                                          {token.content}
                                                      </span>
                                                  )
                                              )
                                            : line}
                                        {"\n"}
                                    </span>
                                </span>
                            ))}
                        </code>
                    </pre>
                )}
            </div>

            <div className="flex justify-end gap-5 border-t border-(--code-border) bg-(--code-bar) px-4 py-1 text-xs">
                {status && (
                    <>
                        <span>
                            Ln {status.line}, Col {status.column}
                        </span>
                        <span>{status.indent}</span>
                    </>
                )}
                <span>UTF-8</span>
                <span>LF</span>
                <span>{name}</span>
            </div>
        </div>
    );
}
