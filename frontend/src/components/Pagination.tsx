import { PLAIN_BUTTON } from "../utils/depth";

interface Props {
    page: number;
    lastPage: number;
    onChange: (page: number) => void;
}

const buttonClass = `rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100 disabled:opacity-50 ${PLAIN_BUTTON}`;

export default function Pagination({ page, lastPage, onChange }: Props) {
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

            <span className="text-sm text-gray-600">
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
