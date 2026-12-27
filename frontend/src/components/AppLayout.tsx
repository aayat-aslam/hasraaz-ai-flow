import { Link, NavLink, Outlet } from "react-router-dom";

import { useAuthStore } from "../features/auth/authStore";
import logo from "../assets/hasraaz_logo.png";

const links = [
    { to: "/dashboard", label: "Dashboard" },
    { to: "/workflows", label: "Workflows" },
];

export default function AppLayout() {
    const logout = useAuthStore(
        (state) => state.logout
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
                    <nav className="flex gap-2">
                        {links.map(({ to, label }) => (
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
