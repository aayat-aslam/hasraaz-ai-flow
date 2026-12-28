import {
    Building2,
    Layers,
    ShieldCheck,
    UserRound,
    type LucideIcon,
} from "lucide-react";

import GlassCard from "../components/GlassCard";
import IconTile, { type Tone } from "../components/IconTile";
import { useAuthStore } from "../features/auth/authStore";

export default function DashboardPage() {
    const user = useAuthStore(
        (state) => state.user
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
        <main className="max-w-6xl mx-auto p-8">

            <h2 className="text-3xl font-bold">
                Welcome, {user?.name}
            </h2>

            <p className="text-gray-600 mt-2">
                Your AI automation workspace is ready.
            </p>

            <div className="grid sm:grid-cols-2 lg:grid-cols-4 gap-6 mt-8">
                {cards.map(({ icon, tone, label, value }) => (
                    <GlassCard
                        key={label}
                        colour={`var(--color-brand-${tone})`}
                        className="flex items-center gap-4 p-5"
                    >
                        <IconTile icon={icon} tone={tone} size="lg" />

                        <div className="min-w-0">
                            <h3 className="text-sm text-gray-700">
                                {label}
                            </h3>

                            <p className="font-semibold text-lg break-words">
                                {value}
                            </p>
                        </div>
                    </GlassCard>
                ))}
            </div>

        </main>
    );
}
