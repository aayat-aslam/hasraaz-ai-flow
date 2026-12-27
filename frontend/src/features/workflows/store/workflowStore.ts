import { create } from "zustand";

import { workflowApi } from "../../../api/workflowApi";
import { errorMessage } from "../../../utils/errorMessage";

import type {
    Workflow,
    WorkflowDefinition,
} from "../types/workflow";

interface WorkflowState {
    workflows: Workflow[];
    lastPage: number;
    selectedWorkflow: Workflow | null;
    selectedError: string | null;
    loading: boolean;
    error: string | null;

    fetchWorkflows: (page?: number) => Promise<void>;

    fetchWorkflow: (id: string) => Promise<void>;

    createWorkflow: (
        name: string,
        description?: string
    ) => Promise<Workflow>;

    updateWorkflow: (
        id: string,
        payload: {
            name?: string;
            description?: string;
        }
    ) => Promise<void>;

    saveDraft: (
        id: string,
        definition: WorkflowDefinition
    ) => Promise<void>;

    publishWorkflow: (id: string) => Promise<void>;

    deleteWorkflow: (id: string) => Promise<void>;
}

// Only the newest request of each kind may update the store, so a slow
// response cannot replace the page the user has since moved to.
let listRequest = 0;
let detailRequest = 0;

function replaceWorkflow(
    state: WorkflowState,
    id: string,
    change: (workflow: Workflow) => Workflow
) {
    const selected = state.selectedWorkflow;

    return {
        selectedWorkflow:
            selected?.id === id ? change(selected) : selected,
        workflows: state.workflows.map((item) =>
            item.id === id ? change(item) : item
        ),
    };
}

export const useWorkflowStore = create<WorkflowState>(
    (set) => ({
        workflows: [],
        lastPage: 1,
        selectedWorkflow: null,
        selectedError: null,
        loading: false,
        error: null,

        fetchWorkflows: async (page = 1) => {
            const request = ++listRequest;

            set({ loading: true, error: null });

            try {
                const result = await workflowApi.list(page);

                if (request !== listRequest) return;

                set({
                    workflows: result.data,
                    lastPage: result.meta.last_page,
                    loading: false,
                });
            } catch (error) {
                if (request !== listRequest) return;

                set({
                    workflows: [],
                    lastPage: 1,
                    loading: false,
                    error: errorMessage(
                        error,
                        "Unable to load workflows."
                    ),
                });
            }
        },

        fetchWorkflow: async (id) => {
            const request = ++detailRequest;

            // Clear the previous workflow, so its details can never be
            // shown or saved under another workflow's URL.
            set({ selectedWorkflow: null, selectedError: null });

            try {
                const workflow = await workflowApi.get(id);

                if (request !== detailRequest) return;

                set({ selectedWorkflow: workflow });
            } catch (error) {
                if (request !== detailRequest) return;

                set({
                    selectedError: errorMessage(
                        error,
                        "Unable to load workflow."
                    ),
                });
            }
        },

        createWorkflow: async (name, description) => {
            const workflow = await workflowApi.create({
                name,
                description,
            });

            set((state) => ({
                workflows: [
                    workflow,
                    ...state.workflows,
                ],
            }));

            return workflow;
        },

        updateWorkflow: async (id, payload) => {
            const workflow = await workflowApi.update(
                id,
                payload
            );

            set((state) => replaceWorkflow(state, id, () => workflow));
        },

        saveDraft: async (id, definition) => {
            const workflow = await workflowApi.saveDraft(
                id,
                definition
            );

            set((state) => replaceWorkflow(state, id, () => workflow));
        },

        publishWorkflow: async (id) => {
            const version = await workflowApi.publish(id);

            set((state) =>
                replaceWorkflow(state, id, (workflow) => ({
                    ...workflow,
                    status: "published",
                    published_version_id: version.id,
                    published_version: version,
                }))
            );
        },

        deleteWorkflow: async (id) => {
            await workflowApi.delete(id);

            set((state) => ({
                workflows: state.workflows.filter(
                    (item) => item.id !== id
                ),
                selectedWorkflow:
                    state.selectedWorkflow?.id === id
                        ? null
                        : state.selectedWorkflow,
            }));
        },
    })
);
