import {
    Bot,
    CreditCard,
    GitBranch,
    History,
    Mail,
    Plug,
    Server,
    Users,
    Webhook,
    type LucideIcon,
} from "lucide-react";

import BlockSide from "../../components/BlockSide";
import IconTile, { type Tone } from "../../components/IconTile";

const features: Array<{ icon: LucideIcon; label: string; tone: Tone }> = [
    { icon: Bot, label: "Multiple AI providers", tone: "amber" },
    { icon: Plug, label: "Integrations and custom APIs", tone: "green" },
    { icon: GitBranch, label: "Conditional logic", tone: "red" },
    { icon: Server, label: "Background execution", tone: "white" },
    { icon: History, label: "Workflow versioning", tone: "green" },
    { icon: CreditCard, label: "Subscription billing", tone: "amber" },
];

function WorkflowNode({
    icon,
    label,
    tone,
}: {
    icon: LucideIcon;
    label: string;
    tone: Exclude<Tone, "white" | "slate">;
}) {
    return (
        <div className="relative flex items-center gap-2 border border-slate-200 bg-linear-to-b from-white to-slate-100 text-slate-800 rounded-xl p-2 pr-3 text-sm font-medium whitespace-nowrap">
            <BlockSide colour={`var(--color-brand-${tone})`} />
            <IconTile icon={icon} tone={tone} />
            {label}
        </div>
    );
}

function WorkflowIllustration() {
    return (
        <div
            aria-hidden="true"
            className="isolate hidden lg:flex flex-col items-center bg-[white]/10 bg-[radial-gradient(rgb(255_255_255/0.22)_1px,transparent_1px)] bg-size-[18px_18px] border border-white/20 rounded-2xl p-6 shadow-[inset_0_2px_8px_rgb(0_0_0/0.25)]"
        >
            <WorkflowNode icon={Webhook} label="New enquiry" tone="green" />
            <div className="w-px h-5 bg-[white]/60" />
            <WorkflowNode icon={Bot} label="AI reads the message" tone="amber" />
            <div className="w-px h-5 bg-[white]/60" />
            <WorkflowNode icon={GitBranch} label="Is it a sales lead?" tone="red" />
            <div className="w-px h-4 bg-[white]/60" />

            <div className="grid grid-cols-2 w-full max-w-sm">
                <div className="flex flex-col items-center">
                    <div className="self-end w-1/2 h-4 border-t border-l border-white/60 rounded-tl-lg" />
                    <span className="text-xs text-white/80 pb-1">Yes</span>
                    <WorkflowNode icon={Users} label="Add to CRM" tone="green" />
                </div>

                <div className="flex flex-col items-center">
                    <div className="self-start w-1/2 h-4 border-t border-r border-white/60 rounded-tr-lg" />
                    <span className="text-xs text-white/80 pb-1">No</span>
                    <WorkflowNode icon={Mail} label="Send reply" tone="amber" />
                </div>
            </div>
        </div>
    );
}

export default function AuthBanner() {
    return (
        <aside className="bg-linear-to-br from-(--color-brand-blue) to-(--color-brand-blue-dark) text-white flex flex-col justify-center px-6 py-8 lg:px-12">
            <div className="@container w-full max-w-2xl mx-auto">

                {/* Scales with the banner width so it stays on one line. */}
                <h2 className="text-[6.2cqw] whitespace-nowrap font-extrabold tracking-tight leading-tight">
                    Hasraaz AI Flow —{" "}
                    <span className="text-brand-amber">
                        Complete SaaS
                    </span>
                </h2>

                <p className="text-base lg:text-lg xl:text-2xl font-semibold mt-2 lg:mt-3">
                    Build AI-powered workflows without writing code
                </p>

                <p className="text-white/80 mt-2 xl:text-lg">
                    Build, execute, monitor and manage your business
                    workflows in a visual drag-and-drop interface.
                </p>

                <div className="lg:mt-6">
                    <WorkflowIllustration />
                </div>

                <ul className="hidden lg:grid grid-cols-2 gap-x-6 gap-y-3 mt-6 text-sm">
                    {features.map(({ icon, label, tone }) => (
                        <li key={label} className="flex items-center gap-2">
                            <IconTile icon={icon} tone={tone} />
                            {label}
                        </li>
                    ))}
                </ul>

            </div>
        </aside>
    );
}
