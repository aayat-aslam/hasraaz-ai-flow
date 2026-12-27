import {
    Building2,
    Layers,
    ShieldCheck,
    UserRound,
    type LucideIcon,
} from "lucide-react";

import IconTile, { type Tone } from "../components/IconTile";
import { useAuthStore } from "../features/auth/authStore";
import logo from "../assets/hasraaz_logo.png";

export default function DashboardPage() {
    const user = useAuthStore(
        (state) => state.user
    );

    const logout = useAuthStore(
        (state) => state.logout
    );

    const organization = user?.organizations.find(
        (item) =>
            item.id === user.current_organization_id
    );

    const role = organization?.role ?? "";

    const cards: Array<{
        icon: LucideIcon;
        tone: Tone;
        label: string;
        value: string | number;
    }> = [
        {
            icon: Building2,
            tone: "blue",
            label: "Organization",
            value: organization?.name ?? "None selected",
        },
        {
            icon: UserRound,
            tone: "amber",
            label: "Your role",
            value: role ? role[0].toUpperCase() + role.slice(1) : "None",
        },
        {
            icon: ShieldCheck,
            tone: "green",
            label: "Permissions",
            value: organization?.permissions.length ?? 0,
        },
        {
            icon: Layers,
            tone: "red",
            label: "Your organizations",
            value: user?.organizations.length ?? 0,
        },
    ];

    return (
        <div className="min-h-screen bg-slate-100">

            <header className="bg-white border-b border-slate-200 p-5 flex items-center justify-between">

                <h1>
                    <img
                        src={logo}
                        alt="Hasraaz AI Flow"
                        className="h-12 w-auto"
                    />
                </h1>

                <button
                    onClick={logout}
                    className="border border-slate-300 text-slate-700 px-4 py-2 rounded-lg hover:bg-slate-100"
                >
                    Logout
                </button>

            </header>

            <main className="max-w-6xl mx-auto p-8">

                <h2 className="text-3xl font-bold">
                    Welcome, {user?.name}
                </h2>

                <p className="text-gray-500 mt-2">
                    Your AI automation workspace is ready.
                </p>

                <div className="grid sm:grid-cols-2 lg:grid-cols-4 gap-5 mt-8">
                    {cards.map(({ icon, tone, label, value }) => (
                        <div
                            key={label}
                            className="flex items-center gap-4 bg-white rounded-xl shadow-sm p-5"
                        >
                            <IconTile icon={icon} tone={tone} size="lg" />

                            <div className="min-w-0">
                                <h3 className="text-sm text-gray-500">
                                    {label}
                                </h3>

                                <p className="font-semibold text-lg break-words">
                                    {value}
                                </p>
                            </div>
                        </div>
                    ))}
                </div>

            </main>
        </div>
    );
}