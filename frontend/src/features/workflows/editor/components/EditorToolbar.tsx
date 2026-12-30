import { Link } from "react-router-dom";

import {
    ArrowLeft,
    Save,
    Undo2,
    Redo2,
    Download,
    Sparkles,
} from "lucide-react";

import ThemeMenu from "../../../theme/ThemeMenu";
import RunWorkflow from "../../components/RunWorkflow";
import type { WorkflowSync } from "../hooks/useWorkflowAutosave";

export type Panel = "library" | "settings";

interface Props {
    sync: WorkflowSync;
    readOnly: boolean;
    dragging: boolean;
    canUndo: boolean;
    canRedo: boolean;

    // The side panel that is open on small screens.
    panel: Panel | null;

    onTogglePanel: (panel: Panel) => void;
    onUndo: () => void;
    onRedo: () => void;
    onExport: () => void;
}

function saveStatus(sync: WorkflowSync): string {
    if (sync.conflict) return "Conflict";
    if (sync.saving) return "Saving...";
    if (sync.saveError) return "Not saved";
    if (sync.dirty) return "Unsaved";

    return "All changes saved";
}

export default function EditorToolbar({
    sync,
    readOnly,
    dragging,
    canUndo,
    canRedo,
    panel,
    onTogglePanel,
    onUndo,
    onRedo,
    onExport,
}: Props) {
    const viewOnly = !sync.workflow.can.update;
    const status = saveStatus(sync);

    return (
        <header className="relative z-30 flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-white p-4">

            <div className="flex items-center gap-4">
                <Link
                    to={`/workflows/${sync.workflow.id}/edit`}
                    title="Back to workflow"
                    aria-label="Back to workflow"
                    className="rounded-lg border border-slate-300 p-2 hover:bg-slate-100"
                >
                    <ArrowLeft size={18} />
                </Link>

                <div>
                    <h1 className="text-lg font-semibold">
                        {sync.workflow.name}
                    </h1>

                    <span className="text-xs text-gray-500">
                        Revision {sync.workflow.revision}
                    </span>
                </div>
            </div>

            <div className="flex flex-wrap items-center gap-3">

                {viewOnly ? (
                    <span
                        title="Your role can view this workflow but not change it."
                        className="rounded-full bg-slate-100 px-3 py-1 text-sm text-slate-700"
                    >
                        View only
                    </span>
                ) : (
                    <span className="text-sm text-gray-500">
                        {status}
                    </span>
                )}

                <button
                    aria-pressed={panel === "library"}
                    onClick={() => onTogglePanel("library")}
                    className="rounded-lg border border-slate-200 px-3 py-2 text-sm lg:hidden"
                >
                    Nodes
                </button>

                <button
                    aria-pressed={panel === "settings"}
                    onClick={() => onTogglePanel("settings")}
                    className="rounded-lg border border-slate-200 px-3 py-2 text-sm lg:hidden"
                >
                    Settings
                </button>

                <button
                    title="Undo (Ctrl/Cmd+Z)"
                    aria-label="Undo"
                    disabled={readOnly || !canUndo}
                    onClick={onUndo}
                    className="rounded-lg border border-slate-200 p-2 disabled:opacity-40"
                >
                    <Undo2 size={18} />
                </button>

                <button
                    title="Redo (Ctrl/Cmd+Shift+Z)"
                    aria-label="Redo"
                    disabled={readOnly || !canRedo}
                    onClick={onRedo}
                    className="rounded-lg border border-slate-200 p-2 disabled:opacity-40"
                >
                    <Redo2 size={18} />
                </button>

                <ThemeMenu className="border-slate-200 p-2" />

                <button
                    title="Export JSON"
                    aria-label="Export JSON"
                    onClick={onExport}
                    className="rounded-lg border border-slate-200 p-2"
                >
                    <Download size={18} />
                </button>

                <button
                    disabled={
                        readOnly ||
                        sync.saving ||
                        !sync.dirty ||
                        dragging
                    }
                    onClick={() => void sync.save()}
                    className="flex items-center gap-2 rounded-lg border border-slate-200 px-4 py-2 disabled:opacity-40"
                >
                    <Save size={16} />
                    Save
                </button>

                <Link
                    to="/assistant"
                    className="flex items-center gap-2 rounded-lg border border-slate-200 px-4 py-2"
                >
                    <Sparkles
                        aria-hidden="true"
                        size={16}
                        className="text-brand-blue"
                    />
                    AI Assistant
                </Link>

                <RunWorkflow
                    workflow={sync.workflow}
                    disabled={sync.publishing}
                    className="rounded-lg border border-slate-200 px-4 py-2"
                />

                <button
                    disabled={
                        !sync.workflow.can.publish ||
                        sync.dirty ||
                        sync.saving ||
                        sync.publishing ||
                        sync.conflict ||
                        dragging
                    }
                    onClick={() => {
                        if (
                            window.confirm(
                                "Publish this workflow version?"
                            )
                        ) {
                            void sync.publish();
                        }
                    }}
                    className="rounded-lg bg-brand-blue px-5 py-2 text-white disabled:opacity-40"
                >
                    {sync.publishing
                        ? "Publishing..."
                        : "Publish"}
                </button>

            </div>

        </header>
    );
}
