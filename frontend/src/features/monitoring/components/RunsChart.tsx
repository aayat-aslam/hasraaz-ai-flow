import { useState } from "react";

import type { DailyRuns } from "../types/monitoring";

// From the bottom of a column to its top.
const series = [
    { key: "succeeded", label: "Succeeded", colour: "var(--chart-succeeded)" },
    { key: "failed", label: "Failed", colour: "var(--chart-failed)" },
    { key: "other", label: "Cancelled or active", colour: "var(--chart-other)" },
] as const;

const parts = ({ total, succeeded, failed }: DailyRuns) => ({
    succeeded,
    failed,
    other: total - succeeded - failed,
});

// Days are counted in UTC.
const day = (date: string) =>
    new Date(date).toLocaleDateString(undefined, {
        month: "short",
        day: "numeric",
        timeZone: "UTC",
    });

/** Up to four steps of 1, 2 or 5 times a power of ten. */
function scale(highest: number) {
    const size = 10 ** Math.floor(Math.log10(Math.max(highest, 1) / 4));
    const step = Math.max(
        1,
        [1, 2, 5, 10].map((n) => n * size).find((n) => n * 4 >= highest) ?? 1
    );
    const count = Math.max(1, Math.ceil(highest / step));

    return Array.from({ length: count + 1 }, (_, index) => index * step);
}

export default function RunsChart({ daily }: { daily: DailyRuns[] }) {
    const [pointed, setPointed] = useState<number | null>(null);

    const ticks = scale(Math.max(...daily.map(({ total }) => total)));
    const top = ticks[ticks.length - 1];
    const shown = pointed === null ? null : daily[pointed];

    const labels = [0, Math.floor((daily.length - 1) / 2), daily.length - 1];

    return (
        <figure>
            <figcaption className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-lg font-semibold">Runs per day</h2>

                <ul className="flex flex-wrap gap-4 text-sm text-gray-700">
                    {series.map(({ key, label, colour }) => (
                        <li key={key} className="flex items-center gap-2">
                            <span
                                aria-hidden="true"
                                className="size-3 rounded-sm"
                                style={{ background: colour }}
                            />
                            {label}
                        </li>
                    ))}
                </ul>
            </figcaption>

            {/* The table below has the same numbers for screen readers. */}
            <div aria-hidden="true" className="mt-8 flex gap-3 text-xs text-gray-700">
                <div className="relative h-44 w-8 shrink-0">
                    {ticks.map((tick) => (
                        <span
                            key={tick}
                            className="absolute right-0 translate-y-1/2 tabular-nums"
                            style={{ bottom: `${(tick / top) * 100}%` }}
                        >
                            {tick.toLocaleString()}
                        </span>
                    ))}
                </div>

                <div className="min-w-0 flex-1">
                    <div
                        className="relative h-44"
                        onPointerLeave={() => setPointed(null)}
                    >
                        {ticks.map((tick) => (
                            <span
                                key={tick}
                                className="absolute inset-x-0 border-t border-slate-900/10"
                                style={{ bottom: `${(tick / top) * 100}%` }}
                            />
                        ))}

                        <div className="absolute inset-0 flex">
                            {daily.map((item, index) => (
                                <div
                                    key={item.date}
                                    onPointerEnter={() => setPointed(index)}
                                    onPointerDown={() => setPointed(index)}
                                    className={`flex h-full min-w-0 flex-1 flex-col-reverse items-center gap-0.5 px-px ${
                                        pointed === index ? "bg-slate-900/5" : ""
                                    }`}
                                >
                                    {series
                                        .filter(({ key }) => parts(item)[key] > 0)
                                        .map(({ key, colour }) => (
                                            <span
                                                key={key}
                                                className="w-full max-w-6 min-h-px last:rounded-t"
                                                style={{
                                                    background: colour,
                                                    height: `${(parts(item)[key] / top) * 100}%`,
                                                }}
                                            />
                                        ))}
                                </div>
                            ))}
                        </div>

                        {shown && pointed !== null && (
                            <div
                                className="surface pointer-events-none absolute top-0 z-10 w-48 rounded-lg border border-slate-200 bg-white p-3 text-sm shadow-lg"
                                style={
                                    pointed < daily.length / 2
                                        ? { left: `calc(${((pointed + 1) / daily.length) * 100}% + 8px)` }
                                        : { right: `calc(${(1 - pointed / daily.length) * 100}% + 8px)` }
                                }
                            >
                                <p className="mb-1 text-gray-700">{day(shown.date)}</p>

                                {series.map(({ key, label, colour }) => (
                                    <p key={key} className="flex items-center gap-2">
                                        <span
                                            className="h-0.5 w-3"
                                            style={{ background: colour }}
                                        />
                                        <strong className="tabular-nums">
                                            {parts(shown)[key].toLocaleString()}
                                        </strong>
                                        <span className="text-xs text-gray-700">
                                            {label}
                                        </span>
                                    </p>
                                ))}
                            </div>
                        )}
                    </div>

                    <div className="mt-2 flex justify-between">
                        {[...new Set(labels)].map((index) => (
                            <span key={index}>{day(daily[index].date)}</span>
                        ))}
                    </div>
                </div>
            </div>

            <details className="mt-4 text-sm">
                <summary className="cursor-pointer font-medium text-gray-700">
                    Show as a table
                </summary>

                <div className="mt-3 max-h-72 overflow-auto">
                    <table className="w-full text-left tabular-nums">
                        <thead>
                            <tr>
                                <th className="p-2">Day (UTC)</th>
                                {series.map(({ key, label }) => (
                                    <th key={key} className="p-2 text-right">
                                        {label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {daily.toReversed().map((item) => (
                                <tr
                                    key={item.date}
                                    className="border-t border-slate-900/10"
                                >
                                    <td className="p-2">{day(item.date)}</td>
                                    {series.map(({ key }) => (
                                        <td key={key} className="p-2 text-right">
                                            {parts(item)[key].toLocaleString()}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </details>
        </figure>
    );
}
