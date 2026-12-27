import { create } from "zustand";

import { workflowApi } from "../../../api/workflowApi";

import type {
    Workflow,
    WorkflowDefinition,
} from "../types/workflow";

interface WorkflowState {
    workflows: Workflow[];
    selectedWorkflow: Workflow | null;
    loading: boolean;
    error: string | null;

    fetchWorkflows: () => Promise<void>;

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

export const useWorkflowStore = create<WorkflowState>(
    (set) => ({
        workflows: [],
        selectedWorkflow: null,
        loading: false,
        error: null,

        fetchWorkflows: async () => {
            set({ loading: true, error: null });

            try {
                const result = await workflowApi.list();

                set({
                    workflows: result.data,
                    loading: false,
                });
            } catch (error) {
                set({
                    loading: false,
                    error: "Unable to load workflows.",
                });

                throw error;
            }
        },

        fetchWorkflow: async (id) => {
            set({ loading: true, error: null });

            try {
                const workflow = await workflowApi.get(id);

                set({
                    selectedWorkflow: workflow,
                    loading: false,
                });
            } catch (error) {
                set({
                    loading: false,
                    error: "Unable to load workflow.",
                });

                throw error;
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

            set((state) => ({
                selectedWorkflow: workflow,
                workflows: state.workflows.map((item) =>
                    item.id === id ? workflow : item
                ),
            }));
        },

        saveDraft: async (id, definition) => {
            const workflow = await workflowApi.saveDraft(
                id,
                definition
            );

            set((state) => ({
                selectedWorkflow: workflow,
                workflows: state.workflows.map((item) =>
                    item.id === id ? workflow : item
                ),
            }));
        },

        publishWorkflow: async (id) => {
            await workflowApi.publish(id);

            const workflow = await workflowApi.get(id);

            set((state) => ({
                selectedWorkflow: workflow,
                workflows: state.workflows.map((item) =>
                    item.id === id ? workflow : item
                ),
            }));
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
