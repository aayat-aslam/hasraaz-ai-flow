import { Fragment, type ReactNode } from "react";

import { lexer, type Token, type Tokens } from "marked";

import CodeBlock from "./CodeBlock";

const BOX =
    "space-y-3 rounded-lg border border-slate-200 bg-white p-3 text-sm [overflow-wrap:anywhere]";

const CHARACTERS: Record<string, string> = {
    "&amp;": "&",
    "&lt;": "<",
    "&gt;": ">",
    "&quot;": '"',
    "&#39;": "'",
};

/** Marked prepares its texts for HTML, but React does that itself. */
const plain = (text: string) =>
    text.replace(/&(?:amp|lt|gt|quot|#39);/g, (match) => CHARACTERS[match]);

const isCode = (token: Token): token is Tokens.Code =>
    token.type === "code" && token.codeBlockStyle !== "indented";

const show = (tokens: Token[] = []): ReactNode =>
    tokens.map((token, index) => (
        <Fragment key={index}>{element(token)}</Fragment>
    ));

function link(href: string, children: ReactNode) {
    // The text can come from anywhere, so no "javascript:" and the like.
    return /^(https?:|mailto:)/i.test(href) ? (
        <a
            href={plain(href)}
            target="_blank"
            rel="noopener noreferrer"
            className="text-brand-blue underline hover:text-brand-blue-dark"
        >
            {children}
        </a>
    ) : (
        children
    );
}

function element(token: Token): ReactNode {
    switch (token.type) {
        case "space":
            return null;

        case "paragraph":
            return <p className="whitespace-pre-wrap">{show(token.tokens)}</p>;

        case "heading":
            return (
                <h5
                    className={`font-semibold ${
                        token.depth === 1
                            ? "text-lg"
                            : token.depth === 2
                              ? "text-base"
                              : ""
                    }`}
                >
                    {show(token.tokens)}
                </h5>
            );

        case "list": {
            const { ordered, start, items } = token as Tokens.List;
            const List = ordered ? "ol" : "ul";

            return (
                <List
                    start={ordered && start !== "" ? start : undefined}
                    className={`space-y-1 pl-6 ${
                        ordered ? "list-decimal" : "list-disc"
                    }`}
                >
                    {items.map((item, index) => (
                        <li key={index} className="space-y-1 whitespace-pre-wrap">
                            {item.task && (item.checked ? "☑ " : "☐ ")}
                            {show(item.tokens)}
                        </li>
                    ))}
                </List>
            );
        }

        case "blockquote":
            return (
                <blockquote className="space-y-3 border-l-4 border-slate-300 pl-3">
                    {show(token.tokens)}
                </blockquote>
            );

        case "table": {
            const { header, rows } = token as Tokens.Table;
            const cell = "border border-slate-200 px-3 py-1.5 text-left";

            return (
                <div className="overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                {header.map(({ tokens }, index) => (
                                    <th key={index} className={cell}>
                                        {show(tokens)}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row, index) => (
                                <tr key={index}>
                                    {row.map(({ tokens }, column) => (
                                        <td key={column} className={cell}>
                                            {show(tokens)}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            );
        }

        case "hr":
            return <hr className="border-slate-300" />;

        case "code":
            return isCode(token) ? (
                <CodeBlock
                    code={token.text}
                    language={(token.lang ?? "").split(/\s/)[0].toLowerCase()}
                />
            ) : (
                // Only indented, which is not always meant as code.
                <p className="whitespace-pre-wrap">{token.raw.trimEnd()}</p>
            );

        case "strong":
            return <strong className="font-semibold">{show(token.tokens)}</strong>;

        case "em":
            return <em>{show(token.tokens)}</em>;

        case "del":
            return <del>{show(token.tokens)}</del>;

        case "codespan":
            return (
                <code className="rounded bg-slate-100 px-1 py-0.5 font-mono text-[0.9em]">
                    {plain(token.text)}
                </code>
            );

        case "link":
            return link(token.href, show(token.tokens));

        case "image":
            // Not loaded: that would tell its server who reads this.
            return link(token.href, plain(token.text) || token.href);

        case "br":
            return "\n";

        case "escape":
            return plain(token.text);

        case "text":
            return "tokens" in token && token.tokens
                ? show(token.tokens)
                : plain(token.text);

        default:
            // HTML and the like is shown as it was written.
            return token.raw;
    }
}

interface Props {
    text: string;
    label: string;
}

/** A text with its Markdown formatting, such as lists, bold and code. */
export default function FormattedText({ text, label }: Props) {
    const tokens = lexer(text);

    if (!tokens.some(isCode)) {
        return (
            <div
                role="region"
                aria-label={label}
                tabIndex={0}
                className={`max-h-80 overflow-auto ${BOX}`}
            >
                {show(tokens)}
            </div>
        );
    }

    // Code has a box of its own, between those with the text around it.
    const groups: Token[][] = [];

    for (const token of tokens) {
        const last = groups.at(-1);

        if (token.type === "space") continue;

        if (!last || isCode(token) || isCode(last[0])) {
            groups.push([token]);
        } else {
            last.push(token);
        }
    }

    return (
        <div role="region" aria-label={label} className="space-y-3">
            {groups.map((group, index) =>
                isCode(group[0]) ? (
                    <Fragment key={index}>{show(group)}</Fragment>
                ) : (
                    <div key={index} className={BOX}>
                        {show(group)}
                    </div>
                )
            )}
        </div>
    );
}
