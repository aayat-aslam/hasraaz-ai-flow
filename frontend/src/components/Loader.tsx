interface Props {
    label?: string;
    className?: string;
}

/** The logo icon, with its four pieces moving out one after the other. */
export default function Loader({
    label = "Loading...",
    className = "py-12",
}: Props) {
    return (
        <div
            role="status"
            className={`loader flex flex-col items-center justify-center gap-5 text-gray-600 ${className}`}
        >
            <svg
                aria-hidden="true"
                viewBox="0 0 512 512"
                className="h-16 w-16 overflow-visible"
            >
                {["blue", "amber", "green", "red"].map((colour, index) => (
                    // One piece, turned into each corner of the logo. The
                    // negative delay starts them all part-way through.
                    <g key={colour} transform={`rotate(${index * 90} 256 256)`}>
                        <path
                            className="loader-piece"
                            d="M236 13A244 244 0 0 0 13 236H158L236 158Z"
                            fill={`var(--color-brand-${colour})`}
                            stroke={`var(--color-brand-${colour})`}
                            strokeWidth="24"
                            strokeLinejoin="round"
                            style={{ animationDelay: `${index * 0.3 - 1.2}s` }}
                        />
                    </g>
                ))}

                <path
                    d="M213 226V287M240 226V287M213 256H240M254 232H307M281 232V287"
                    fill="none"
                    stroke="var(--logo-text)"
                    strokeWidth="12"
                />
            </svg>

            <p>{label}</p>
        </div>
    );
}
