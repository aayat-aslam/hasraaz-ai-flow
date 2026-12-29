import type { ReactNode } from "react";

const looks = {
    success: "bg-brand-green-light text-brand-green-dark",
    waiting: "bg-amber-100 text-amber-900",
    error: "bg-brand-red-light text-brand-red-dark",
};

interface Props {
    tone: keyof typeof looks;
    children: ReactNode;
}

export default function BillingMessage({ tone, children }: Props) {
    return (
        <p
            role={tone === "error" ? "alert" : "status"}
            className={`flex items-center gap-3 rounded-lg p-4 text-sm ${looks[tone]}`}
        >
            {children}
        </p>
    );
}
