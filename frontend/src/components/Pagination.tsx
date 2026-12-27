import { PLAIN_BUTTON } from "../utils/depth";

interface Props {
    page: number;
    lastPage: number;
    onChange: (page: number) => void;
    raised?: boolean;
}

const flatClass =
    "rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100 disabled:opacity-50";

export default function Pagination({
    page,
    lastPage,
    onChange,
    raised = false,
}: Props) {
    const buttonClass = raised ? `${flatClass} ${PLAIN_BUTTON}` : flatClass;

    // A page past the end still needs a way back.
    if (lastPage <= 1 && page <= 1) {
        return null;
    }

    return (
        <nav
            aria-label="Pagination"
            className="mt-6 flex items-center justify-center gap-4"
        >
            <button
                disabled={page <= 1}
                onClick={() => onChange(Math.min(page - 1, lastPage))}
                className={buttonClass}
            >
                Previous
            </button>

            <span className="text-sm text-gray-500">
                Page {page} of {lastPage}
            </span>

            <button
                disabled={page >= lastPage}
                onClick={() => onChange(page + 1)}
                className={buttonClass}
            >
                Next
            </button>
        </nav>
    );
}
