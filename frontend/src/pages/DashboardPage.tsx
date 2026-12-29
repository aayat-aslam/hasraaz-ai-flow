import type { ReactNode } from "react";

import {
    Building2,
    Layers,
    Plus,
    ShieldCheck,
    UserRound,
    type LucideIcon,
} from "lucide-react";
import { Link } from "react-router-dom";

import { monitoringApi } from "../api/monitoringApi";
import GlassCard from "../components/GlassCard";
import IconTile, { type Tone } from "../components/IconTile";
import Loader from "../components/Loader";
import { useAuthStore } from "../features/auth/authStore";
import BillingMessage from "../features/billing/components/BillingMessage";
import CurrentPlan from "../features/billing/components/CurrentPlan";
import UsageMeters from "../features/billing/components/UsageMeters";
import { useBilling } from "../features/billing/hooks/useBilling";
import IncidentList from "../features/monitoring/components/IncidentList";
import MonitoringProblem from "../features/monitoring/components/MonitoringProblem";
import RecentRuns from "../features/monitoring/components/RecentRuns";
import RunsChart from "../features/monitoring/components/RunsChart";
import RunSummary from "../features/monitoring/components/RunSummary";
import { useLiveMonitoring } from "../features/monitoring/hooks/useLiveMonitoring";
import { PRIMARY_BUTTON } from "../utils/depth";

const DAYS = 7;
const PROBLEMS = 2;
const RUNS = 5;

// Slower than the billing page, where a payment may be on its way.
const BILLING_MS = 30_000;

function Section({
    title,
    to,
    link,
    children,
}: {
    title: string;
    to: string;
    link: string;
    children: ReactNode;
}) {
    return (
        <section className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-lg font-semibold">{title}</h2>

                <Link
                    to={to}
                    className="text-sm font-medium text-brand-blue hover:text-brand-blue-dark"
                >
                    {link}
                </Link>
            </div>

            {children}
        </section>
    );
}

function Activity({
    organizationId,
    canCreate,
}: {
    organizationId: string;
    canCreate: boolean;
}) {
    const { data, problem } = useLiveMonitoring({
        organizationId,
        channel: `organizations.${organizationId}.monitoring`,
        load: async (signal) => {
            const [dashboard, runs] = await Promise.all([
                monitoringApi.dashboard(organizationId, DAYS, signal),
                monitoringApi.executions(organizationId, 1, signal),
            ]);

            return { dashboard, runs: runs.data.slice(0, RUNS) };
        },
    });

    return (
        <>
            <Section
                title="Workflow activity"
                to="/monitoring"
                link="Open monitoring"
            >
                {problem && (
                    <MonitoringProblem
                        denied={problem === "denied"}
                        subject="workflow activity"
                    />
                )}

                {!data && !problem && (
                    <Loader label="Loading workflow activity..." />
                )}

                {data && <RunSummary {...data.dashboard} />}

                {data && data.dashboard.summary.total > 0 && (
                    <GlassCard colour="#94a3b8" reacts={false} className="mt-6 p-6">
                        <RunsChart daily={data.dashboard.daily} />
                    </GlassCard>
                )}
            </Section>

            {data && data.dashboard.incidents.open > 0 && (
                <Section
                    title="Open problems"
                    to="/monitoring"
                    link="Show all problems"
                >
                    <IncidentList
                        incidents={{
                            open: data.dashboard.incidents.open,
                            latest: data.dashboard.incidents.latest.slice(
                                0,
                                PROBLEMS
                            ),
                        }}
                    />
                </Section>
            )}

            {data && (
                <Section title="Recent runs" to="/monitoring" link="Show all runs">
                    {data.runs.length > 0 ? (
                        <RecentRuns runs={data.runs} />
                    ) : (
                        <div className="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center">
                            <p className="font-semibold">No runs yet</p>

                            <p className="mt-1 text-sm text-gray-500">
                                {canCreate
                                    ? "Create a workflow, publish it and run it. Its runs appear here."
                                    : "Runs appear here as soon as a workflow starts."}
                            </p>
                        </div>
                    )}
                </Section>
            )}
        </>
    );
}

function PlanUsage({ organizationId }: { organizationId: string }) {
    const { billing, loading, error } = useBilling(organizationId, BILLING_MS);

    return (
        <Section title="Plan and monthly usage" to="/billing" link="Open billing">
            {error && <BillingMessage tone="error">{error}</BillingMessage>}

            {loading && <Loader label="Loading your plan..." />}

            {billing && (
                <div className="space-y-6">
                    {/* Paying and cancelling stay on the billing page. */}
                    <CurrentPlan billing={billing} canManage={false} />

                    {billing.plan && (
                        <UsageMeters plan={billing.plan} usage={billing.usage} />
                    )}
                </div>
            )}
        </Section>
    );
}

export default function DashboardPage() {
    const user = useAuthStore(
        (state) => state.user
    );

    const organizationId =
        user?.current_organization_id ?? user?.organizations[0]?.id;

    const organization = user?.organizations.find(
        (item) => item.id === organizationId
    );

    const can = (permission: string) =>
        organization?.permissions.includes(permission) ?? false;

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
        <main className="mx-auto max-w-7xl space-y-8 px-6 py-8">
            <header className="flex flex-wrap items-center justify-between gap-4">
                <div className="min-w-0">
                    <h1 className="text-3xl font-bold break-words">
                        Welcome, {user?.name}
                    </h1>

                    <p className="mt-2 text-gray-600">
                        Here is what is happening in your workspace.
                    </p>
                </div>

                {can("workflows.create") && (
                    <Link
                        to="/workflows/create"
                        className={`flex items-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 font-medium text-white hover:bg-brand-blue-dark ${PRIMARY_BUTTON}`}
                    >
                        <Plus aria-hidden="true" size={18} />
                        New workflow
                    </Link>
                )}
            </header>

            <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                {cards.map(({ icon, tone, label, value }) => (
                    <GlassCard
                        key={label}
                        colour={`var(--color-brand-${tone})`}
                        className="flex items-center gap-4 p-5"
                    >
                        <IconTile icon={icon} tone={tone} size="lg" />

                        <div className="min-w-0">
                            <p className="text-sm text-gray-700">{label}</p>

                            <p className="font-semibold text-lg break-words">
                                {value}
                            </p>
                        </div>
                    </GlassCard>
                ))}
            </div>

            {/* The keys start both over when the organization changes. */}
            {organizationId && can("workflows.view") && (
                <Activity
                    key={`activity-${organizationId}`}
                    organizationId={organizationId}
                    canCreate={can("workflows.create")}
                />
            )}

            {organizationId && can("billing.view") && (
                <PlanUsage
                    key={`plan-${organizationId}`}
                    organizationId={organizationId}
                />
            )}
        </main>
    );
}
