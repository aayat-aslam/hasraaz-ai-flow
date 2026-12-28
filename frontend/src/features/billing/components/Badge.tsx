const tones = {
    green: "bg-brand-green-light text-brand-green-dark",
    amber: "bg-amber-100 text-amber-900",
    red: "bg-brand-red-light text-brand-red-dark",
    slate: "bg-slate-100 text-slate-700",
};

export type BadgeTone = keyof typeof tones;

export default function Badge({
    tone,
    label,
}: {
    tone: BadgeTone;
    label: string;
}) {
    return (
        <span
            className={`inline-block rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap ${tones[tone]}`}
        >
            {label}
        </span>
    );
}
