import { Link } from "react-router-dom";
import { Calendar, Workflow as WorkflowIcon } from "lucide-react";

import BlockSide from "../../../components/BlockSide";
import IconTile, { type Tone } from "../../../components/IconTile";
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
        <div className="group relative rounded-xl border border-slate-200 bg-linear-to-b from-white to-slate-100 p-5">
            <BlockSide colour={colour} />

            <div className="flex items-start justify-between gap-3">
                <div className="flex items-center gap-3">
                    <IconTile icon={WorkflowIcon} tone={tone} size="lg" raised />

                    <div>
                        <h3 className="font-semibold text-gray-900">
                            {workflow.name}
                        </h3>

                        <p className="mt-1 text-sm text-gray-500">
                            {workflow.description || "No description"}
                        </p>
                    </div>
                </div>

                <WorkflowStatus status={workflow.status} />
            </div>

            <div className="mt-5 flex items-center justify-between border-t border-slate-200 pt-4">
                <div className="flex items-center gap-2 text-xs text-gray-500">
                    <Calendar className="h-4 w-4" />

                    {new Date(
                        workflow.updated_at
                    ).toLocaleDateString()}
                </div>

                <Link
                    to={`/workflows/${workflow.id}/edit`}
                    className="text-sm font-medium text-brand-blue hover:text-brand-blue-dark"
                >
                    Open workflow →
                </Link>
            </div>
        </div>
    );
}
