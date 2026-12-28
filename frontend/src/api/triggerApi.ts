import { api } from '../services/api';

import type {
    WorkflowTrigger,
    TriggerConfiguration,
    ConfigureTriggerResponse,
} from '../features/automation/types/trigger';

export const triggerApi = {

    async get(
        workflowId: string,
        organizationId: string
    ): Promise<WorkflowTrigger | null> {

        const response = await api.get(
            `/workflows/${workflowId}/trigger`,
            {
                headers: {
                    'X-Organization-Id': organizationId,
                },
            }
        );

        return response.data.data;
    },

    async configure(
        workflowId: string,
        organizationId: string,
        configuration: TriggerConfiguration
    ): Promise<ConfigureTriggerResponse> {

        const response = await api.put(
            `/workflows/${workflowId}/trigger`,
            configuration,
            {
                headers: {
                    'X-Organization-Id': organizationId,
                },
            }
        );

        return response.data;
    },

    async disable(
        workflowId: string,
        organizationId: string
    ): Promise<void> {

        await api.delete(
            `/workflows/${workflowId}/trigger`,
            {
                headers: {
                    'X-Organization-Id': organizationId,
                },
            }
        );
    },
};