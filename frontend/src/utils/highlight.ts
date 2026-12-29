import {
    createHighlighterCore,
    type LanguageInput,
    type ThemedToken,
} from "shiki/core";
import { createJavaScriptRegexEngine } from "shiki/engine/javascript";

// Each language is a file of its own, loaded when it is first needed.
const languages: Record<string, LanguageInput> = {
    bash: () => import("shiki/langs/bash.mjs"),
    c: () => import("shiki/langs/c.mjs"),
    cpp: () => import("shiki/langs/cpp.mjs"),
    csharp: () => import("shiki/langs/csharp.mjs"),
    css: () => import("shiki/langs/css.mjs"),
    dart: () => import("shiki/langs/dart.mjs"),
    docker: () => import("shiki/langs/docker.mjs"),
    go: () => import("shiki/langs/go.mjs"),
    html: () => import("shiki/langs/html.mjs"),
    java: () => import("shiki/langs/java.mjs"),
    javascript: () => import("shiki/langs/javascript.mjs"),
    json: () => import("shiki/langs/json.mjs"),
    jsx: () => import("shiki/langs/jsx.mjs"),
    kotlin: () => import("shiki/langs/kotlin.mjs"),
    markdown: () => import("shiki/langs/markdown.mjs"),
    php: () => import("shiki/langs/php.mjs"),
    python: () => import("shiki/langs/python.mjs"),
    ruby: () => import("shiki/langs/ruby.mjs"),
    rust: () => import("shiki/langs/rust.mjs"),
    sql: () => import("shiki/langs/sql.mjs"),
    swift: () => import("shiki/langs/swift.mjs"),
    tsx: () => import("shiki/langs/tsx.mjs"),
    typescript: () => import("shiki/langs/typescript.mjs"),
    xml: () => import("shiki/langs/xml.mjs"),
    yaml: () => import("shiki/langs/yaml.mjs"),
};

// The colours around the code, as in the newest themes of VS Code. The code
// itself has the same colours in both.
const lightColours = {
    "editor.background": "#ffffff",
    "editor.foreground": "#3b3b3b",
    "editorLineNumber.foreground": "#6e7681",
    "editorLineNumber.activeForeground": "#171184",
    "editor.lineHighlightBorder": "#eeeeee",
    "editorIndentGuide.background1": "#d3d3d3",
    "editorIndentGuide.activeBackground1": "#939393",
    "editorBracketHighlight.foreground1": "#0431fa",
    "editorBracketHighlight.foreground2": "#319331",
    "editorBracketHighlight.foreground3": "#7b3814",
};

const darkColours = {
    "editor.background": "#1f1f1f",
    "editor.foreground": "#cccccc",
    "editorLineNumber.foreground": "#6e7681",
    "editorLineNumber.activeForeground": "#cccccc",
    "editor.lineHighlightBorder": "#282828",
    "editorIndentGuide.background1": "#404040",
    "editorIndentGuide.activeBackground1": "#707070",
    "editorBracketHighlight.foreground1": "#ffd700",
    "editorBracketHighlight.foreground2": "#da70d6",
    "editorBracketHighlight.foreground3": "#179fff",
};

async function create() {
    const [light, dark] = await Promise.all([
        import("shiki/themes/light-plus.mjs"),
        import("shiki/themes/dark-plus.mjs"),
    ]);

    return createHighlighterCore({
        themes: [
            {
                ...light.default,
                name: "light-modern",
                colors: { ...light.default.colors, ...lightColours },
            },
            {
                ...dark.default,
                name: "dark-modern",
                colors: { ...dark.default.colors, ...darkColours },
            },
        ],
        langs: [],
        engine: createJavaScriptRegexEngine({ forgiving: true }),
    });
}

let highlighter: ReturnType<typeof create> | undefined;

/** Knows the language, by its id in codeLanguages.ts, unless it is plain text. */
export async function getHighlighter(language: string) {
    highlighter ??= create();

    const shiki = await highlighter;

    if (Object.hasOwn(languages, language)) {
        await shiki.loadLanguage(languages[language]);
    }

    return shiki;
}

/**
 * The words of every line with their colours in both themes, or null for
 * plain text.
 */
export async function highlight(
    code: string,
    language: string
): Promise<ThemedToken[][] | null> {
    if (!Object.hasOwn(languages, language)) return null;

    const shiki = await getHighlighter(language);

    return shiki.codeToTokens(code, {
        lang: language,
        themes: { light: "light-modern", dark: "dark-modern" },
        defaultColor: false,
        cssVariablePrefix: "--code-",
    }).tokens;
}
