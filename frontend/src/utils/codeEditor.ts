import { shikiToMonaco } from "@shikijs/monaco";
import * as monaco from "monaco-editor/editor/editor.api";
import EditorWorker from "monaco-editor/editor/editor.worker?worker";

// Only what helps to read code. The rest of VS Code's editor is not loaded.
import "monaco-editor/features/bracketMatching/register";
import "monaco-editor/features/clipboard/register";
import "monaco-editor/features/codicon/register";
import "monaco-editor/features/find/register";
import "monaco-editor/features/folding/register";
import "monaco-editor/features/stickyScroll/register";
import "monaco-editor/features/toggleTabFocusMode/register";
import "monaco-editor/features/wordHighlighter/register";

import { LINE_HEIGHT, PADDING, SCROLLBAR } from "./codeLanguages";
import { getHighlighter } from "./highlight";

self.MonacoEnvironment = { getWorker: () => new EditorWorker() };

export interface EditorStatus {
    line: number;
    column: number;
    indent: string;
}

const themeName = () =>
    document.documentElement.dataset.theme === "dark"
        ? "dark-modern"
        : "light-modern";

// Shiki replaces it with one that also knows the languages loaded so far.
const { setTheme } = monaco.editor;

const ready = new Set<string>();

// The theme is shared by all editors on the page.
new MutationObserver(() => {
    if (ready.size) monaco.editor.setTheme(themeName());
}).observe(document.documentElement, { attributeFilter: ["data-theme"] });

async function prepare(language: string) {
    const highlighter = await getHighlighter(language);

    if (ready.has(language)) return;

    if (language !== "plaintext") {
        monaco.languages.register({ id: language });
        monaco.languages.setLanguageConfiguration(language, {
            brackets: [
                ["{", "}"],
                ["[", "]"],
                ["(", ")"],
            ],
        });
    }

    monaco.editor.setTheme = setTheme;
    shikiToMonaco(highlighter, monaco);
    ready.add(language);
}

/** Shows code in the editor of VS Code, to read only. */
export async function openEditor(
    element: HTMLElement,
    code: string,
    language: string,
    label: string,
    signal: AbortSignal,
    onStatus: (status: EditorStatus) => void
): Promise<void> {
    await prepare(language);

    if (signal.aborted) return;

    const model = monaco.editor.createModel(code, language);
    const editor = monaco.editor.create(element, {
        model,
        theme: themeName(),
        ariaLabel: label,
        readOnly: true,
        domReadOnly: true,
        // The Tab key must be able to leave the editor.
        tabFocusMode: true,
        contextmenu: false,
        automaticLayout: true,
        fontFamily: "Menlo, Monaco, Consolas, 'Courier New', monospace",
        fontSize: 13,
        lineHeight: LINE_HEIGHT,
        padding: { top: PADDING, bottom: PADDING },
        minimap: { enabled: element.clientWidth >= 700 },
        bracketPairColorization: { enabled: true },
        guides: { indentation: true, bracketPairs: "active" },
        scrollBeyondLastLine: false,
        scrollbar: {
            // Decided below.
            alwaysConsumeMouseWheel: false,
            horizontalScrollbarSize: SCROLLBAR,
        },
        unicodeHighlight: { ambiguousCharacters: false },
    });

    const report = () => {
        const { insertSpaces, indentSize } = model.getOptions();
        const { lineNumber, column } = editor.getPosition() ?? {
            lineNumber: 1,
            column: 1,
        };

        onStatus({
            line: lineNumber,
            column,
            indent: `${insertSpaces ? "Spaces" : "Tab Size"}: ${indentSize}`,
        });
    };

    editor.onDidChangeCursorPosition(report);
    report();

    // The page stays where it is, also at the end of the code, unless all of
    // the code is visible: then there is nothing to scroll but the page.
    element.addEventListener(
        "wheel",
        (event) => {
            const { height } = editor.getLayoutInfo();

            if (!event.ctrlKey && editor.getContentHeight() > height) {
                event.preventDefault();
            }
        },
        { passive: false, signal }
    );

    signal.addEventListener("abort", () => {
        editor.dispose();
        model.dispose();
    });
}
