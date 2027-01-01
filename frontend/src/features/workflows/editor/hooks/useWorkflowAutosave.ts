import {
    useCallback,
    useEffect,
    useRef,
    useState,
} from "react";

import { isAxiosError } from "axios";

import { workflowApi } from "../../../../api/workflowApi";
import { tellUser } from "../../../../utils/dialog";
import { errorMessage } from "../../../../utils/errorMessage";
import { trackSave } from "../utils/pendingSaves";

import type {
    Workflow,
    WorkflowDefinition,
} from "../../types/workflow";

const AUTOSAVE_DELAY = 900;

// A failure belongs to the definition that caused it, so it stops applying
// as soon as the user changes something.
interface Failure {
    definition: string;
    message: string;
}

function isConflict(error: unknown): boolean {
    return isAxiosError(error) && error.response?.status === 409;
}

export function useWorkflowAutosave(
    initialWorkflow: Workflow,
    definition: WorkflowDefinition,
    paused = false
) {
    const currentDefinition = JSON.stringify(definition);

    const [workflow, setWorkflow] =
        useState(initialWorkflow);

    const [savedDefinition, setSavedDefinition] =
        useState(currentDefinition);

    const [saving, setSaving] = useState(false);
    const [publishing, setPublishing] = useState(false);
    const [conflict, setConflict] = useState(false);

    const [saveFailure, setSaveFailure] =
        useState<Failure | null>(null);

    const [publishFailure, setPublishFailure] =
        useState<Failure | null>(null);

    // Never rejects. Set while a save or publish is running.
    const inFlight = useRef<Promise<void> | null>(null);

    // What the server holds. Kept in a ref so that closing the editor during
    // a save still sees that save's result.
    const server = useRef({
        name: initialWorkflow.name,
        revision: initialWorkflow.revision,
        definition: currentDefinition,
        conflict: false,
    });

    const latestDefinition = useRef(currentDefinition);

    const dirty = currentDefinition !== savedDefinition;
    const canUpdate = workflow.can.update;

    const saveFailed =
        saveFailure?.definition === currentDefinition;

    const run = useCallback((task: () => Promise<void>) => {
        const running = task().finally(() => {
            inFlight.current = null;
        });

        inFlight.current = running;

        return running;
    }, []);

    const markConflict = useCallback(() => {
        server.current.conflict = true;
        setConflict(true);
    }, []);

    const { id, organization_id: organizationId } = initialWorkflow;

    const save = useCallback(async () => {
        if (
            inFlight.current ||
            conflict ||
            !canUpdate ||
            !dirty ||
            paused
        ) {
            return;
        }

        setSaving(true);

        await run(async () => {
            try {
                const result = await workflowApi.saveDraft(
                    id,
                    JSON.parse(currentDefinition),
                    server.current.revision,
                    organizationId
                );

                server.current.revision = result.revision;
                server.current.definition = currentDefinition;

                setWorkflow(result);
                setSaveFailure(null);

                // Mark the sent snapshot as saved, not any
                // newer changes made while the request was running.
                setSavedDefinition(currentDefinition);
            } catch (error) {
                if (isConflict(error)) {
                    markConflict();
                } else {
                    setSaveFailure({
                        definition: currentDefinition,
                        message: errorMessage(
                            error,
                            "Unable to save workflow."
                        ),
                    });
                }
            } finally {
                setSaving(false);
            }
        });
    }, [
        id,
        organizationId,
        currentDefinition,
        canUpdate,
        dirty,
        conflict,
        paused,
        run,
        markConflict,
    ]);

    useEffect(() => {
        if (
            !dirty ||
            saving ||
            publishing ||
            saveFailed ||
            conflict ||
            paused ||
            !canUpdate
        ) {
            return;
        }

        const timeout = window.setTimeout(
            () => void save(),
            AUTOSAVE_DELAY
        );

        return () => {
            window.clearTimeout(timeout);
        };
    }, [
        dirty,
        saving,
        publishing,
        saveFailed,
        conflict,
        paused,
        canUpdate,
        save,
    ]);

    async function publish() {
        if (
            dirty ||
            conflict ||
            inFlight.current ||
            paused ||
            !workflow.can.publish
        ) {
            return;
        }

        setPublishing(true);
        setPublishFailure(null);

        await run(async () => {
            try {
                const result = await workflowApi.publish(
                    id,
                    server.current.revision,
                    organizationId
                );

                server.current.revision = result.workflow.revision;

                setWorkflow(result.workflow);
            } catch (error) {
                if (isConflict(error)) {
                    markConflict();
                } else {
                    setPublishFailure({
                        definition: currentDefinition,
                        message: errorMessage(
                            error,
                            "Publishing failed."
                        ),
                    });
                }
            } finally {
                setPublishing(false);
            }
        });
    }

    useEffect(() => {
        latestDefinition.current = currentDefinition;
    }, [currentDefinition]);

    // Leaving through a link in the app closes the editor before the autosave
    // delay ends, so save whatever is left.
    useEffect(() => {
        const state = server.current;

        return () => {
            const last = latestDefinition.current;

            if (
                !canUpdate ||
                state.conflict ||
                (last === state.definition && !inFlight.current)
            ) {
                return;
            }

            const finish = async () => {
                await inFlight.current;

                if (state.conflict || last === state.definition) {
                    return;
                }

                try {
                    const result = await workflowApi.saveDraft(
                        id,
                        JSON.parse(last),
                        state.revision,
                        organizationId
                    );

                    state.revision = result.revision;
                    state.definition = last;
                } catch {
                    void tellUser({
                        title: "Changes not saved",
                        subject: state.name,
                        text: "Your last workflow changes could not be saved.",
                        tone: "danger",
                    });
                }
            };

            trackSave(id, finish());
        };
    }, [id, organizationId, canUpdate]);

    useEffect(() => {
        if (!dirty && !saving && !publishing) {
            return;
        }

        const handler = (event: BeforeUnloadEvent) => {
            event.preventDefault();
            event.returnValue = "";
        };

        window.addEventListener("beforeunload", handler);

        return () => {
            window.removeEventListener("beforeunload", handler);
        };
    }, [dirty, saving, publishing]);

    return {
        workflow,
        dirty,
        saving,
        publishing,
        conflict,
        saveError: saveFailure?.message ?? null,
        publishError:
            publishFailure?.definition === currentDefinition
                ? publishFailure.message
                : null,
        save,
        publish,
    };
}

export type WorkflowSync = ReturnType<typeof useWorkflowAutosave>;
