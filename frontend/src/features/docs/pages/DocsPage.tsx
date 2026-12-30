import { useEffect, useState } from "react";

import {
    ArrowLeft,
    ArrowRight,
    ChevronDown,
    Monitor,
    Smartphone,
    Tablet,
} from "lucide-react";
import { Link, useLocation, useParams } from "react-router-dom";

import DocsBlock from "../components/DocsBlock";
import { guides } from "../guides";
import { devices, type Device } from "../images";
import type { Guide } from "../types";

const anchor = (title: string) =>
    title
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, "-")
        .replace(/^-|-$/g, "");

const deviceLabels = {
    computer: { label: "Computer", icon: Monitor },
    tablet: { label: "Tablet", icon: Tablet },
    mobile: { label: "Mobile", icon: Smartphone },
};

/** The kind of screen the reader has. */
function currentDevice(): Device {
    if (window.innerWidth < 768) return "mobile";

    return window.innerWidth < 1024 ? "tablet" : "computer";
}

function DeviceSwitch({
    device,
    onChange,
}: {
    device: Device;
    onChange: (device: Device) => void;
}) {
    return (
        <div
            role="group"
            aria-labelledby="screenshots-for"
            className="mt-5 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm"
        >
            <span id="screenshots-for" className="font-medium">
                Screenshots for
            </span>

            <div className="flex gap-1 rounded-lg border border-slate-200 p-1">
                {devices.map((name) => {
                    const { label, icon: Icon } = deviceLabels[name];

                    return (
                        <button
                            key={name}
                            type="button"
                            aria-pressed={name === device}
                            onClick={() => onChange(name)}
                            className={`flex items-center gap-1.5 rounded-md px-2.5 py-1 transition-colors ${
                                name === device
                                    ? "bg-brand-blue text-[white]"
                                    : "text-slate-700 hover:bg-brand-blue/10 hover:text-brand-blue dark:hover:bg-brand-blue/40"
                            }`}
                        >
                            <Icon aria-hidden="true" size={16} />
                            {label}
                        </button>
                    );
                })}
            </div>
        </div>
    );
}

function GuideLink({ guide, current }: { guide: Guide; current?: string }) {
    const { slug, title, parent } = guide;

    return (
        <Link
            to={`/docs/${slug}`}
            aria-current={slug === current ? "page" : undefined}
            className={`block min-w-0 flex-1 rounded-lg px-3 text-sm transition-colors ${
                parent ? "py-1" : "py-2 font-medium"
            } ${
                slug === current
                    ? "bg-brand-blue text-[white]"
                    : "text-slate-700 hover:bg-brand-blue/10 hover:text-brand-blue dark:hover:bg-brand-blue/40"
            }`}
        >
            {title}
        </Link>
    );
}

/** A guide with others under it, which can be shown and hidden. */
function GuideGroup({
    guide,
    pages,
    current,
}: {
    guide: Guide;
    pages: Guide[];
    current?: string;
}) {
    const inside = [guide, ...pages].some(({ slug }) => slug === current);

    const [open, setOpen] = useState(inside);
    const [wasInside, setWasInside] = useState(inside);

    // Opens on arriving at one of its pages, and closes on leaving them.
    if (inside !== wasInside) {
        setWasInside(inside);
        setOpen(inside);
    }

    return (
        <li>
            <div className="flex items-center gap-1">
                <GuideLink guide={guide} current={current} />

                <button
                    type="button"
                    aria-expanded={open}
                    aria-label={`Pages of ${guide.title}`}
                    title={open ? "Close" : "Open"}
                    onClick={() => setOpen(!open)}
                    className="shrink-0 rounded-lg p-2 text-slate-700 hover:bg-brand-blue/10 hover:text-brand-blue dark:hover:bg-brand-blue/40"
                >
                    <ChevronDown
                        aria-hidden="true"
                        size={18}
                        className={`transition-transform ${open ? "rotate-180" : ""}`}
                    />
                </button>
            </div>

            {open && (
                <ul className="mt-1 ml-4 space-y-1 border-l border-slate-200 pl-1">
                    {pages.map((page) => (
                        <li key={page.slug} className="flex">
                            <GuideLink guide={page} current={current} />
                        </li>
                    ))}
                </ul>
            )}
        </li>
    );
}

function GuideLinks({ current }: { current?: string }) {
    return (
        <ul className="space-y-1">
            {guides
                .filter(({ parent }) => !parent)
                .map((guide) => {
                    const pages = guides.filter(
                        ({ parent }) => parent === guide.slug
                    );

                    return pages.length ? (
                        <GuideGroup
                            key={guide.slug}
                            guide={guide}
                            pages={pages}
                            current={current}
                        />
                    ) : (
                        <li key={guide.slug} className="flex">
                            <GuideLink guide={guide} current={current} />
                        </li>
                    );
                })}
        </ul>
    );
}

export default function DocsPage() {
    // Without a name it is the first guide.
    const { slug = guides[0].slug } = useParams();
    const { hash } = useLocation();
    const [device, setDevice] = useState(currentDevice);

    const index = guides.findIndex((item) => item.slug === slug);
    const guide = guides[index];

    // The page is loaded later than its address, so the browser can't do this.
    useEffect(() => {
        const target = hash && document.getElementById(hash.slice(1));

        if (target) target.scrollIntoView();
        else window.scrollTo(0, 0);
    }, [slug, hash]);

    if (!guide) {
        return (
            <main className="mx-auto max-w-3xl px-4 py-8 sm:px-6">
                <h1 className="mb-2 text-2xl font-bold">Guide not found</h1>
                <p className="mb-6 text-gray-600">
                    There is no guide at this address. Choose one of these:
                </p>
                <nav
                    aria-label="Guides"
                    className="surface rounded-xl border border-slate-200 bg-white p-3"
                >
                    <GuideLinks />
                </nav>
            </main>
        );
    }

    const previous = guides[index - 1];
    const next = guides[index + 1];
    const hasPictures = guide.sections.some(({ blocks }) =>
        blocks.some(({ type }) => type === "image" || type === "settings")
    );

    return (
        <main className="mx-auto grid max-w-7xl gap-6 px-4 py-8 sm:px-6 lg:grid-cols-[15rem_minmax(0,1fr)] lg:items-start">
            <nav
                aria-label="Guides"
                className="surface hidden rounded-xl border border-slate-200 bg-white p-3 lg:sticky lg:top-24 lg:block lg:max-h-[calc(100vh-7rem)] lg:overflow-y-auto"
            >
                <h2 className="px-3 pt-1 pb-2 font-semibold">Guides</h2>
                <GuideLinks current={slug} />
            </nav>

            {/* Closed again when another guide opens. */}
            <details
                key={slug}
                className="surface rounded-xl border border-slate-200 bg-white p-3 lg:hidden"
            >
                <summary className="cursor-pointer px-3 py-1 font-semibold">
                    All guides
                </summary>
                <nav aria-label="All guides" className="mt-2">
                    <GuideLinks current={slug} />
                </nav>
            </details>

            <article className="surface min-w-0 rounded-xl border border-slate-200 bg-white p-5 leading-7 sm:p-8">
                <h1 className="text-2xl font-bold sm:text-3xl">{guide.title}</h1>
                <p className="mt-2 text-lg text-slate-500">{guide.summary}</p>

                {hasPictures && (
                    <DeviceSwitch device={device} onChange={setDevice} />
                )}

                {guide.sections.length > 1 && (
                    <nav
                        aria-label="On this page"
                        className="mt-6 rounded-lg border border-slate-200 p-4 text-sm"
                    >
                        <h2 className="mb-2 font-semibold">On this page</h2>
                        <ul className="grid gap-x-6 gap-y-1 sm:grid-cols-2">
                            {guide.sections.map(({ title }) => (
                                <li key={title}>
                                    <Link
                                        to={`#${anchor(title)}`}
                                        className="text-brand-blue hover:underline"
                                    >
                                        {title}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </nav>
                )}

                {guide.sections.map(({ title, blocks }) => (
                    <section
                        key={title}
                        id={anchor(title)}
                        aria-labelledby={`${anchor(title)}-title`}
                        className="mt-10 space-y-5"
                    >
                        <h2
                            id={`${anchor(title)}-title`}
                            className="text-xl font-semibold"
                        >
                            {title}
                        </h2>

                        {blocks.map((block, position) => (
                            <DocsBlock key={position} block={block} device={device} />
                        ))}
                    </section>
                ))}

                <nav
                    aria-label="Previous and next guide"
                    className="mt-12 flex flex-wrap justify-between gap-4 border-t border-slate-200 pt-6 font-medium text-brand-blue"
                >
                    {previous && (
                        <Link
                            to={`/docs/${previous.slug}`}
                            className="flex items-center gap-2 hover:underline"
                        >
                            <ArrowLeft aria-hidden="true" size={18} />
                            {previous.title}
                        </Link>
                    )}

                    {next && (
                        <Link
                            to={`/docs/${next.slug}`}
                            className="ml-auto flex items-center gap-2 hover:underline"
                        >
                            {next.title}
                            <ArrowRight aria-hidden="true" size={18} />
                        </Link>
                    )}
                </nav>
            </article>
        </main>
    );
}
