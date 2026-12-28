export type TriggerKind =
    | 'webhook'
    | 'schedule';

export interface WorkflowTrigger {

    id: string;

    kind: TriggerKind;

    enabled: boolean;

    version_id: string;

    requires_reconfiguration: boolean;

    cron_expression: string | null;

    next_run_at: string | null;

    last_run_at: string | null;

    last_error: string | null;

    webhook_path: string | null;
}

export interface TriggerConfiguration {

    kind: TriggerKind;

    cron_expression?: string;
}

export interface ConfigureTriggerResponse {

    data: WorkflowTrigger;

    secret: string | null;
}