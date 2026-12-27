import { Link, NavLink, Outlet } from "react-router-dom";

import { useAuthStore } from "../features/auth/authStore";
import logo from "../assets/hasraaz_logo.png";

// A link with a permission is only shown to roles that have it.
const links: { to: string; label: string; permission?: string }[] = [
    { to: "/dashboard", label: "Dashboard" },
    { to: "/workflows", label: "Workflows" },
    {
        to: "/ai/providers",
        label: "AI Providers",
        permission: "integrations.view",
    },
    {
        to: "/ai/usage",
        label: "AI Usage",
        permission: "billing.view",
    },
];

export default function AppLayout() {
    const logout = useAuthStore(
        (state) => state.logout
    );
    const user = useAuthStore((state) => state.user);

    const organizationId =
        user?.current_organization_id ?? user?.organizations[0]?.id;
    const permissions =
        user?.organizations.find((item) => item.id === organizationId)
            ?.permissions ?? [];

    const visibleLinks = links.filter(
        ({ permission }) => !permission || permissions.includes(permission)
    );

    return (
        <div className="min-h-screen bg-slate-100">

            <header className="bg-white border-b border-slate-200 p-5 flex flex-wrap items-center justify-between gap-4">

                <Link to="/dashboard">
                    <img
                        src={logo}
                        alt="Hasraaz AI Flow"
                        className="h-12 w-auto"
                    />
                </Link>

                <div className="flex flex-wrap items-center gap-2">
                    <nav className="flex flex-wrap gap-2">
                        {visibleLinks.map(({ to, label }) => (
                            <NavLink
                                key={to}
                                to={to}
                                className={({ isActive }) =>
                                    `px-4 py-2 rounded-lg hover:bg-slate-100 ${
                                        isActive
                                            ? "font-semibold text-brand-blue"
                                            : "text-slate-700"
                                    }`
                                }
                            >
                                {label}
                            </NavLink>
                        ))}
                    </nav>

                    <button
                        onClick={logout}
                        className="border border-slate-300 text-slate-700 px-4 py-2 rounded-lg hover:bg-slate-100"
                    >
                        Logout
                    </button>
                </div>

            </header>

            <Outlet />
        </div>
    );
}
