export interface TextPart {
    text: string;
    // Set for code, and empty when it doesn't say what language it is.
    language?: string;
}

/** Splits an answer into its text and its code, which is between ``` lines. */
export function splitCode(answer: string): TextPart[] {
    const parts: TextPart[] = [];
    let lines: string[] = [];
    let fence = "";
    let language: string | undefined;

    const finish = () => {
        const text = lines.join("\n");

        // Empty lines around the code are not worth showing.
        if (text.trim()) {
            parts.push(
                language === undefined
                    ? { text: text.replace(/^\s*\n|\s+$/g, "") }
                    : { text, language }
            );
        }

        lines = [];
    };

    for (const line of answer.split(/\r?\n/)) {
        const mark = /^ {0,3}(`{3,}|~{3,})\s*([^\s`]*)[^`]*$/.exec(line);

        if (mark && !fence) {
            finish();
            fence = mark[1];
            language = mark[2].toLowerCase();
        } else if (mark && mark[1].startsWith(fence) && !mark[2]) {
            finish();
            fence = "";
            language = undefined;
        } else {
            lines.push(line);
        }
    }

    // Code without an end was cut off, but is still code.
    finish();

    return parts;
}
