import { useRef, useState } from "react";

import {
    Activity,
    BookOpen,
    Bot,
    ChartColumn,
    CreditCard,
    LayoutDashboard,
    LayoutGrid,
    Menu,
    Plug,
    Sparkles,
    Tags,
    Workflow,
    X,
    type LucideIcon,
} from "lucide-react";
import { Link, NavLink, Outlet } from "react-router-dom";

import { useAuthStore } from "../features/auth/authStore";
import ThemeMenu from "../features/theme/ThemeMenu";
import { PLAIN_BUTTON, TILE_SHADOW } from "../utils/depth";
import { useDismiss } from "../utils/useDismiss";
import Logo from "./Logo";
import OrganizationMenu from "./OrganizationMenu";
import ProfileMenu from "./ProfileMenu";

// A link with a permission is only shown to roles that have it.
const links: {
    to: string;
    label: string;
    // The start of the label, for when there is little room.
    short?: string;
    icon: LucideIcon;
    permission?: string;
}[] = [
    { to: "/dashboard", label: "Dashboard", icon: LayoutDashboard },
    { to: "/workflows", label: "Workflows", icon: Workflow },
    {
        to: "/templates",
        label: "Templates",
        icon: LayoutGrid,
        permission: "workflows.view",
    },
    {
        to: "/assistant",
        label: "AI Assistant",
        icon: Sparkles,
        permission: "workflows.view",
    },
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
        short: "Billing",
        icon: CreditCard,
        permission: "billing.view",
    },
    {
        to: "/pricing",
        label: "Pricing Plans",
        short: "Pricing",
        icon: Tags,
        permission: "billing.view",
    },
    { to: "/docs", label: "Docs", icon: BookOpen },
];

export default function AppLayout() {
    const user = useAuthStore((state) => state.user);

    // Small screens show the links in a menu.
    const [open, setOpen] = useState(false);
    const header = useRef<HTMLElement>(null);
    const menuButton = useRef<HTMLButtonElement>(null);

    useDismiss(open, setOpen, header, menuButton);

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
                        } absolute inset-x-4 top-full mt-3 gap-1 rounded-xl border border-slate-200 bg-white p-2 shadow-xl sm:left-auto sm:w-72 xl:static xl:mt-0 xl:flex xl:w-auto xl:rounded-none xl:border-0 xl:bg-transparent xl:p-0 xl:gap-0 xl:shadow-none min-[123.75rem]:gap-1`}
                    >
                        {visibleLinks.map(({ to, label, short = label, icon: Icon }) => (
                            <NavLink
                                key={to}
                                to={to}
                                onClick={() => setOpen(false)}
                                className={({ isActive }) =>
                                    `group flex items-center gap-2 rounded-lg px-3.5 py-2.5 text-sm font-medium whitespace-nowrap transition-colors xl:gap-1.5 xl:px-2 xl:text-[13px] xl:max-[92.5rem]:gap-1 xl:max-[92.5rem]:px-1.5 xl:max-[84rem]:px-1 xl:max-[92.5rem]:text-xs min-[123.75rem]:gap-2 min-[123.75rem]:px-3.5 min-[123.75rem]:text-sm ${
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
                                    className="shrink-0 transition-transform xl:size-4 xl:max-[92.5rem]:size-3.5 min-[123.75rem]:size-[18px] motion-safe:group-hover:scale-110"
                                />
                                <span>
                                    {short}

                                    {short !== label && (
                                        <>
                                            {" "}
                                            <span className="xl:max-[101.25rem]:hidden">
                                                {label.slice(short.length + 1)}
                                            </span>
                                        </>
                                    )}
                                </span>
                            </NavLink>
                        ))}
                    </nav>

                    <div className="flex shrink-0 items-center gap-1.5 sm:gap-3">
                        <OrganizationMenu />

                        <ThemeMenu
                            className={`border-slate-300 bg-white p-2 sm:p-2.5 ${PLAIN_BUTTON}`}
                        />

                        <ProfileMenu />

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
