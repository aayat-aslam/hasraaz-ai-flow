import { useEffect, useRef, useState } from "react";

import {
    Activity,
    Bot,
    ChartColumn,
    CreditCard,
    LayoutDashboard,
    LogOut,
    Menu,
    Plug,
    Tags,
    Workflow,
    X,
    type LucideIcon,
} from "lucide-react";
import { Link, NavLink, Outlet } from "react-router-dom";

import { useAuthStore } from "../features/auth/authStore";
import ThemeToggle from "../features/theme/ThemeToggle";
import { PLAIN_BUTTON, TILE_SHADOW } from "../utils/depth";
import Logo from "./Logo";
import OrganizationMenu from "./OrganizationMenu";

// A link with a permission is only shown to roles that have it.
const links: {
    to: string;
    label: string;
    icon: LucideIcon;
    permission?: string;
}[] = [
    { to: "/dashboard", label: "Dashboard", icon: LayoutDashboard },
    { to: "/workflows", label: "Workflows", icon: Workflow },
    {
        to: "/monitoring",
        label: "Monitoring",
        icon: Activity,
        permission: "workflows.view",
    },
    {
        to: "/integrations",
        label: "Integrations",
        icon: Plug,
        permission: "integrations.view",
    },
    {
        to: "/ai/providers",
        label: "AI Providers",
        icon: Bot,
        permission: "integrations.view",
    },
    {
        to: "/ai/usage",
        label: "AI Usage",
        icon: ChartColumn,
        permission: "billing.view",
    },
    {
        to: "/billing",
        label: "Billing & Subscription",
        icon: CreditCard,
        permission: "billing.view",
    },
    {
        to: "/pricing",
        label: "Pricing Plans",
        icon: Tags,
        permission: "billing.view",
    },
];

export default function AppLayout() {
    const logout = useAuthStore(
        (state) => state.logout
    );
    const user = useAuthStore((state) => state.user);

    // Small screens show the links in a menu.
    const [open, setOpen] = useState(false);
    const header = useRef<HTMLElement>(null);
    const menuButton = useRef<HTMLButtonElement>(null);

    useEffect(() => {
        if (!open) return;

        const onPointerDown = (event: PointerEvent) => {
            if (!header.current?.contains(event.target as Node)) setOpen(false);
        };

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key !== "Escape") return;

            setOpen(false);
            menuButton.current?.focus();
        };

        document.addEventListener("pointerdown", onPointerDown);
        document.addEventListener("keydown", onKeyDown);

        return () => {
            document.removeEventListener("pointerdown", onPointerDown);
            document.removeEventListener("keydown", onKeyDown);
        };
    }, [open]);

    const organizationId =
        user?.current_organization_id ?? user?.organizations[0]?.id;
    const permissions =
        user?.organizations.find((item) => item.id === organizationId)
            ?.permissions ?? [];

    const visibleLinks = links.filter(
        ({ permission }) => !permission || permissions.includes(permission)
    );

    return (
        <div className="min-h-screen">

            <header ref={header} className="nav-bar sticky top-0 z-30 print:hidden">
                <div className="flex items-center justify-between gap-2 px-4 py-3 sm:gap-4 sm:px-6">
                    <Link
                        to="/dashboard"
                        onClick={() => setOpen(false)}
                        className="shrink-0 rounded-lg"
                    >
                        <Logo className="h-9 w-auto max-[359px]:h-8 sm:h-11" />
                    </Link>

                    <nav
                        id="main-menu"
                        aria-label="Main"
                        className={`${
                            open ? "grid" : "hidden"
                        } absolute inset-x-4 top-full mt-3 gap-1 rounded-xl border border-slate-200 bg-white p-2 shadow-xl sm:left-auto sm:w-72 xl:static xl:mt-0 xl:flex xl:w-auto xl:rounded-none xl:border-0 xl:bg-transparent xl:p-0 xl:gap-0 xl:shadow-none 2xl:gap-1`}
                    >
                        {visibleLinks.map(({ to, label, icon: Icon }) => (
                            <NavLink
                                key={to}
                                to={to}
                                onClick={() => setOpen(false)}
                                className={({ isActive }) =>
                                    `group flex items-center gap-2 rounded-lg px-3.5 py-2.5 text-sm font-medium whitespace-nowrap transition-colors xl:gap-1.5 xl:px-2 xl:text-[13px] 2xl:gap-2 2xl:px-3.5 2xl:text-sm ${
                                        isActive
                                            ? "bg-brand-blue text-[white]"
                                            : "text-slate-700 hover:bg-brand-blue/10 hover:text-brand-blue dark:hover:bg-brand-blue/40"
                                    }`
                                }
                                style={({ isActive }) =>
                                    isActive ? { boxShadow: TILE_SHADOW } : {}
                                }
                            >
                                <Icon
                                    aria-hidden="true"
                                    size={18}
                                    className="shrink-0 transition-transform xl:size-4 2xl:size-[18px] motion-safe:group-hover:scale-110"
                                />
                                {label}
                            </NavLink>
                        ))}
                    </nav>

                    <div className="flex shrink-0 items-center gap-1.5 sm:gap-3">
                        <OrganizationMenu />

                        <ThemeToggle
                            className={`border-slate-300 bg-white p-2 sm:p-2.5 ${PLAIN_BUTTON}`}
                        />

                        <button
                            type="button"
                            title="Logout"
                            onClick={logout}
                            className={`flex items-center gap-2 rounded-lg border border-slate-300 bg-white p-2 text-sm font-medium text-slate-700 hover:bg-slate-100 sm:p-2.5 sm:px-3.5 xl:max-2xl:px-2.5 ${PLAIN_BUTTON}`}
                        >
                            <LogOut aria-hidden="true" size={18} />
                            {/* Between these sizes the links need the room. */}
                            <span className="max-sm:sr-only xl:max-2xl:sr-only">
                                Logout
                            </span>
                        </button>

                        <button
                            ref={menuButton}
                            type="button"
                            aria-label="Menu"
                            aria-expanded={open}
                            aria-controls="main-menu"
                            onClick={() => setOpen(!open)}
                            className={`flex rounded-lg border border-slate-300 bg-white p-2 text-slate-700 hover:bg-slate-100 sm:p-2.5 xl:hidden ${PLAIN_BUTTON}`}
                        >
                            {open ? (
                                <X aria-hidden="true" size={18} />
                            ) : (
                                <Menu aria-hidden="true" size={18} />
                            )}
                        </button>
                    </div>
                </div>
            </header>

            <Outlet />
        </div>
    );
}
