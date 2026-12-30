import { Info, TriangleAlert } from "lucide-react";

import CopyButton from "../../automation/components/CopyButton";
import { docsImage, type Device, type ImageName } from "../images";
import type { Block } from "../types";
import RichText from "./RichText";

function Picture({
    name,
    alt,
    device,
}: {
    name: ImageName;
    alt: string;
    device: Device;
}) {
    const { src, width, height } = docsImage(name, device);

    return (
        <a
            href={src}
            target="_blank"
            rel="noreferrer"
            title="Open the full picture"
            className="mx-auto block w-fit max-w-full overflow-hidden rounded-lg border border-slate-300 shadow-md"
        >
            <img
                src={src}
                width={width}
                height={height}
                alt={alt}
                loading="lazy"
                className="h-auto max-w-full"
            />
        </a>
    );
}

/** One part of a guide. */
export default function DocsBlock({
    block,
    device,
}: {
    block: Block;
    device: Device;
}) {
    switch (block.type) {
        case "text":
            return (
                <p>
                    <RichText text={block.text} />
                </p>
            );

        case "steps":
            return (
                <ol className="space-y-3">
                    {block.items.map((item, index) => (
                        <li key={index} className="flex gap-3">
                            <span
                                aria-hidden="true"
                                className="flex size-7 shrink-0 items-center justify-center rounded-full bg-brand-blue text-sm font-semibold text-[white]"
                            >
                                {index + 1}
                            </span>

                            <span className="min-w-0 pt-0.5">
                                <RichText text={item} />
                            </span>
                        </li>
                    ))}
                </ol>
            );

        case "list":
            return (
                <ul className="list-disc space-y-2 pl-5">
                    {block.items.map((item, index) => (
                        <li key={index}>
                            <RichText text={item} />
                        </li>
                    ))}
                </ul>
            );

        case "note":
        case "warning": {
            const warning = block.type === "warning";
            const Icon = warning ? TriangleAlert : Info;

            return (
                <div
                    role="note"
                    className={`flex gap-3 rounded-lg border p-4 ${
                        warning
                            ? "border-brand-amber/60 bg-brand-amber/15"
                            : "border-brand-blue/25 bg-brand-blue/5 dark:bg-brand-blue/20"
                    }`}
                >
                    <Icon
                        aria-label={warning ? "Important" : "Note"}
                        size={20}
                        className="mt-0.5 shrink-0"
                    />

                    <p className="min-w-0">
                        <RichText text={block.text} />
                    </p>
                </div>
            );
        }

        case "code":
            return (
                <figure className="overflow-hidden rounded-lg border border-slate-200">
                    <figcaption className="flex items-center justify-between gap-3 border-b border-slate-200 bg-slate-50 px-4 py-2 text-sm font-medium">
                        {block.label}
                        <CopyButton text={block.code} label="Copy" />
                    </figcaption>

                    <pre
                        tabIndex={0}
                        aria-label={block.label}
                        className="overflow-x-auto p-4 font-mono text-sm leading-6"
                    >
                        <code>{block.code}</code>
                    </pre>
                </figure>
            );

        case "table":
            return (
                <div
                    role="region"
                    aria-label={block.head.join(", ")}
                    tabIndex={0}
                    className="overflow-x-auto rounded-lg border border-slate-200"
                >
                    <table className="w-full text-left text-sm">
                        <thead className="bg-slate-50">
                            <tr>
                                {block.head.map((title) => (
                                    <th
                                        key={title}
                                        scope="col"
                                        className="px-4 py-2.5 font-semibold"
                                    >
                                        {title}
                                    </th>
                                ))}
                            </tr>
                        </thead>

                        <tbody>
                            {block.rows.map((row, index) => (
                                <tr key={index} className="border-t border-slate-200 align-top">
                                    {row.map((cell, column) => (
                                        <td key={column} className="px-4 py-2.5">
                                            <RichText text={cell} />
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            );

        case "image":
            return <Picture name={block.name} alt={block.alt} device={device} />;

        case "settings":
            return (
                <div className="grid gap-5 md:grid-cols-[minmax(0,18rem)_minmax(0,1fr)] md:items-start">
                    <Picture name={block.name} alt={block.alt} device={device} />

                    <dl className="divide-y divide-slate-200 rounded-lg border border-slate-200">
                        {block.rows.map(([name, meaning]) => (
                            <div key={name} className="px-4 py-3">
                                <dt>
                                    <RichText text={name} />
                                </dt>
                                <dd className="text-sm leading-6">
                                    <RichText text={meaning} />
                                </dd>
                            </div>
                        ))}
                    </dl>
                </div>
            );
    }
}
