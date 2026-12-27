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
                        onClick={() => {
                            if (
                                window.confirm(
                                    "Discard your unsaved changes and reload?"
                                )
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
