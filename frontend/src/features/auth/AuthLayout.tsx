import type { ReactNode } from "react";

import AuthBanner from "./AuthBanner";

export default function AuthLayout({ children }: { children: ReactNode }) {
    return (
        <div className="min-h-screen bg-slate-100 flex flex-col lg:grid lg:grid-cols-2">
            <AuthBanner />

            <main className="flex-1 flex items-center justify-center p-6">
                {children}
            </main>
        </div>
    );
}
