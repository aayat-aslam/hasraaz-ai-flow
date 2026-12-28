import { Link } from "react-router-dom";
import { Calendar, Workflow as WorkflowIcon, Zap } from "lucide-react";

import GlassCard from "../../../components/GlassCard";
import IconTile, { type Tone } from "../../../components/IconTile";
import { PLAIN_BUTTON } from "../../../utils/depth";
import type { Workflow, WorkflowStatus as Status } from "../types/workflow";

import WorkflowStatus from "./WorkflowStatus";

// The block's colour shows the status at a glance.
const looks: Record<Status, { tone: Tone; colour: string }> = {
    draft: { tone: "slate", colour: "var(--color-slate-500)" },
    published: { tone: "green", colour: "var(--color-brand-green)" },
    archived: { tone: "amber", colour: "var(--color-brand-amber)" },
};

interface Props {
    workflow: Workflow;
}

export default function WorkflowCard({
                                         workflow,
                                     }: Props) {
    const { tone, colour } = looks[workflow.status];

    return (
        <GlassCard colour={colour} className="p-5">
            <div className="flex items-start justify-between gap-3">
                <div className="flex items-center gap-3">
                    <IconTile icon={WorkflowIcon} tone={tone} size="lg" />

                    <div>
                        <h3 className="font-semibold text-gray-900">
                            {workflow.name}
                        </h3>

                        <p className="mt-1 text-sm text-gray-700">
                            {workflow.description || "No description"}
                        </p>
                    </div>
                </div>

                <WorkflowStatus status={workflow.status} />
            </div>

            <div className="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-slate-900/10 pt-4">
                <div className="flex items-center gap-2 text-xs text-gray-700">
                    <Calendar className="h-4 w-4" />

                    {new Date(
                        workflow.updated_at
                    ).toLocaleDateString()}
                </div>

                <div className="flex items-center gap-4 text-sm font-medium text-brand-blue">
                    <Link
                        to={`/workflows/${workflow.id}/triggers`}
                        className={`inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 hover:text-brand-blue-dark ${PLAIN_BUTTON}`}
                    >
                        <Zap aria-hidden="true" className="size-4" />
                        Triggers
                    </Link>

                    <Link
                        to={`/workflows/${workflow.id}/edit`}
                        className="hover:text-brand-blue-dark"
                    >
                        Open workflow →
                    </Link>
                </div>
            </div>
        </GlassCard>
    );
}
