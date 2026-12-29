import { Link } from "react-router-dom";

import { PLAIN_BUTTON } from "../../../utils/depth";

interface Props {
    title: string;
    text: string;
    to: string;
    link: string;
}

export default function BillingHeader({ title, text, to, link }: Props) {
    return (
        <header className="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 className="text-2xl font-bold">{title}</h1>

                <p className="mt-1 text-gray-600">{text}</p>
            </div>

            <Link
                to={to}
                className={`rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium ${PLAIN_BUTTON}`}
            >
                {link}
            </Link>
        </header>
    );
}
