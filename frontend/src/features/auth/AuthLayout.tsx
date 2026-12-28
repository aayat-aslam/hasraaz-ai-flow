import type { ReactNode } from "react";

import logo from "../../assets/hasraaz_logo.png";
import GlassCard from "../../components/GlassCard";
import AuthBanner from "./AuthBanner";

interface Props {
    title: string;
    subtitle: string;
    children: ReactNode;
}

export default function AuthLayout({ title, subtitle, children }: Props) {
    return (
        <div className="min-h-screen bg-slate-100 flex flex-col lg:grid lg:grid-cols-2">
            <AuthBanner />

            <main className="logo-tint flex-1 flex items-center justify-center p-6">
                <GlassCard
                    colour="var(--color-brand-blue)"
                    className="w-full max-w-md p-6 sm:p-8"
                >
                    <div className="text-center mb-8">
                        <img
                            src={logo}
                            alt="Hasraaz AI Flow"
                            className="h-20 w-auto mx-auto"
                        />

                        <h1 className="text-2xl font-bold mt-6">{title}</h1>

                        <p className="text-gray-700 mt-2">{subtitle}</p>
                    </div>

                    {children}
                </GlassCard>
            </main>
        </div>
    );
}
