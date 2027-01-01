import { askUser } from "../../../../utils/dialog";
import type { WorkflowSync } from "../hooks/useWorkflowAutosave";

interface Props {
    sync: WorkflowSync;
    onExport: () => void;
}

export default function EditorAlert({ sync, onExport }: Props) {
    if (!sync.conflict && !sync.saveError && !sync.publishError) {
        return null;
    }

    return (
        <div
            role="alert"
            className="flex flex-wrap items-center gap-3 bg-brand-red-light p-3 text-sm text-brand-red-dark"
        >
            {sync.conflict
                ? "This workflow was changed somewhere else, so your latest changes are not saved."
                : sync.saveError ?? sync.publishError}

            {sync.conflict ? (
                <>
                    <button
                        className="underline"
                        onClick={onExport}
                    >
                        Export local changes
                    </button>

                    <button
                        className="underline"
                        onClick={async () => {
                            if (
                                await askUser({
                                    title: "Discard your changes?",
                                    subject: sync.workflow.name,
                                    text: "The workflow is loaded again, and your unsaved changes are lost. To keep a copy, export them first.",
                                    action: "Discard and reload",
                                    tone: "danger",
                                })
                            ) {
                                window.location.reload();
                            }
                        }}
                    >
                        Reload workflow
                    </button>
                </>
            ) : sync.saveError ? (
                <button
                    className="underline"
                    disabled={sync.saving}
                    onClick={() => void sync.save()}
                >
                    Retry
                </button>
            ) : null}
        </div>
    );
}
