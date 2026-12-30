import type {
    ExecutionEvents,
    ExecutionList,
    ExecutionSnapshot,
    MonitoringDashboard,
    NodeData,
} from "../features/monitoring/types/monitoring";
import { api } from "../services/api";

const options = (organizationId: string, signal: AbortSignal) => ({
    headers: { "X-Organization-Id": organizationId },
    signal,
});

export const monitoringApi = {
    async dashboard(
        organizationId: string,
        days: number,
        signal: AbortSignal
    ): Promise<MonitoringDashboard> {
        const response = await api.get("/monitoring/dashboard", {
            ...options(organizationId, signal),
            params: { days },
        });

        return response.data.data;
    },

    async executions(
        organizationId: string,
        page: number,
        signal: AbortSignal
    ): Promise<ExecutionList> {
        const response = await api.get("/executions", {
            ...options(organizationId, signal),
            params: { page },
        });

        return response.data;
    },

    async snapshot(
        organizationId: string,
        executionId: string,
        signal: AbortSignal
    ): Promise<ExecutionSnapshot> {
        const response = await api.get(
            `/executions/${executionId}/monitor`,
            options(organizationId, signal)
        );

        return response.data.data;
    },

    async nodeData(
        organizationId: string,
        executionId: string,
        nodeId: string,
        signal: AbortSignal
    ): Promise<NodeData> {
        const response = await api.get(
            `/executions/${executionId}/nodes/${nodeId}`,
            options(organizationId, signal)
        );

        return response.data.data;
    },

    async audio(
        organizationId: string,
        executionId: string,
        file: string,
        signal: AbortSignal
    ): Promise<Blob> {
        const response = await api.get(
            `/executions/${executionId}/audio/${encodeURIComponent(file)}`,
            { ...options(organizationId, signal), responseType: "blob" }
        );

        return response.data;
    },

    /** What happened after the event `after`, the oldest first. */
    async events(
        organizationId: string,
        executionId: string,
        after: number,
        signal: AbortSignal
    ): Promise<ExecutionEvents> {
        const response = await api.get(`/executions/${executionId}/events`, {
            ...options(organizationId, signal),
            params: { after, limit: 200 },
        });

        return response.data;
    },
};
