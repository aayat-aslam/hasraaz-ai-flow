import { Link } from "react-router-dom";
import { Calendar, Workflow as WorkflowIcon } from "lucide-react";

import type { Workflow } from "../types/workflow";

import WorkflowStatus from "./WorkflowStatus";

interface Props {
    workflow: Workflow;
}

export default function WorkflowCard({
                                         workflow,
                                     }: Props) {
    return (
        <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition hover:shadow-md">
            <div className="flex items-start justify-between gap-3">
                <div className="flex items-center gap-3">
                    <div className="rounded-lg bg-brand-blue/10 p-3">
                        <WorkflowIcon className="h-5 w-5 text-brand-blue" />
                    </div>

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
