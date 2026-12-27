import type {
    WorkflowDefinition,
} from "../types/workflow";

export const createEmptyWorkflow =
    (): WorkflowDefinition => ({
        nodes: [],
        edges: [],
        settings: {
            timezone: "Asia/Kolkata",
        },
    });
