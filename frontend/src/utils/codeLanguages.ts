// The size of the code, with and without the editor.
export const LINE_HEIGHT = 19;
export const PADDING = 8;
export const SCROLLBAR = 10;

interface CodeLanguage {
    id: string;
    name: string;
    extension: string;
    // The colour of its files in VS Code.
    colour: string;
}

const BLUE = "#519aba";
const YELLOW = "#b7a92a";
const ORANGE = "#e37933";
const PURPLE = "#a074c4";
const RED = "#cc3e44";
const GREY = "#7f8c98";

const languages: Record<string, [string, string, string]> = {
    bash: ["Shell Script", "sh", GREY],
    c: ["C", "c", BLUE],
    cpp: ["C++", "cpp", BLUE],
    csharp: ["C#", "cs", BLUE],
    css: ["CSS", "css", BLUE],
    dart: ["Dart", "dart", BLUE],
    docker: ["Dockerfile", "dockerfile", BLUE],
    go: ["Go", "go", BLUE],
    html: ["HTML", "html", ORANGE],
    java: ["Java", "java", RED],
    javascript: ["JavaScript", "js", YELLOW],
    json: ["JSON", "json", YELLOW],
    jsx: ["JavaScript JSX", "jsx", BLUE],
    kotlin: ["Kotlin", "kt", ORANGE],
    markdown: ["Markdown", "md", BLUE],
    php: ["PHP", "php", PURPLE],
    python: ["Python", "py", BLUE],
    ruby: ["Ruby", "rb", RED],
    rust: ["Rust", "rs", GREY],
    sql: ["SQL", "sql", RED],
    swift: ["Swift", "swift", ORANGE],
    tsx: ["TypeScript JSX", "tsx", BLUE],
    typescript: ["TypeScript", "ts", BLUE],
    xml: ["XML", "xml", ORANGE],
    yaml: ["YAML", "yaml", PURPLE],
};

const otherNames: Record<string, string> = {
    "c#": "csharp",
    "c++": "cpp",
    cs: "csharp",
    dockerfile: "docker",
    js: "javascript",
    kt: "kotlin",
    md: "markdown",
    py: "python",
    rb: "ruby",
    rs: "rust",
    sh: "bash",
    shell: "bash",
    ts: "typescript",
    yml: "yaml",
    zsh: "bash",
};

/** A language by what an answer calls it, such as "js". */
export function codeLanguage(written: string): CodeLanguage {
    const id = Object.hasOwn(otherNames, written) ? otherNames[written] : written;

    if (!Object.hasOwn(languages, id)) {
        return {
            id: "plaintext",
            name: written || "Plain Text",
            extension: "txt",
            colour: GREY,
        };
    }

    const [name, extension, colour] = languages[id];

    return { id, name, extension, colour };
}
