export type ExecutionStatus =
    | "queued"
    | "running"
    | "succeeded"
    | "failed"
    | "cancelled";

export type NodeStatus =
    | "pending"
    | "ready"
    | "running"
    | "retry_wait"
    | "succeeded"
    | "failed"
    | "skipped"
    | "cancelled";

export type TriggerType = "manual" | "schedule" | "webhook";

export interface MonitoredNode {
    id: string;
    name: string;
    node_key: string;
    node_type: string;
    status: NodeStatus;
    attempts: number;
    max_attempts: number;
    error_message: string | null;
    // When a delay ends or a failed node is tried again.
    available_at: string | null;
    started_at: string | null;
    finished_at: string | null;
}

export interface ConditionRule {
    field: string;
    operator: string;
    value: string | number | boolean | null;
    // False when the input has no such field.
    found: boolean;
    met: boolean;
}

export interface ConditionOutcome {
    met: boolean;
    mode: "all" | "any";
    rules: ConditionRule[];
    // The names of the nodes right after it that run, and that don't.
    next: string[];
    skipped: string[];
}

/** What a node got, and what it returned. Null while there is nothing. */
export interface NodeData {
    input: unknown;
    output: unknown;
    // Only for a condition that has finished.
    condition?: ConditionOutcome | null;
}

export interface ExecutionSnapshot {
    id: string;
    workflow_id: string;
    workflow_name: string;
    version_number: number;
    trigger_type: TriggerType;
    status: ExecutionStatus;
    error_message: string | null;
    created_at: string;
    started_at: string | null;
    finished_at: string | null;
    progress: { total: number; finished: number };
    nodes: MonitoredNode[];
    last_event_id: number;
}

export interface ExecutionEvent {
    id: number;
    type: string;
    // Null when the run itself changed.
    node_execution_id: string | null;
    node_key: string | null;
    from_status: string | null;
    to_status: ExecutionStatus | NodeStatus;
    attempt: number | null;
    error_message: string | null;
    occurred_at: string;
}

export interface ExecutionEvents {
    data: ExecutionEvent[];
    last_event_id: number;
    has_more: boolean;
}

export interface ExecutionListItem {
    id: string;
    workflow_name: string;
    trigger_type: TriggerType;
    status: ExecutionStatus;
    started_at: string | null;
    finished_at: string | null;
    created_at: string;
}

export interface ExecutionList {
    data: ExecutionListItem[];
    meta: { last_page: number; total: number };
}

export interface DailyRuns {
    date: string;
    total: number;
    succeeded: number;
    failed: number;
    cancelled: number;
}

export interface Incident {
    id: string;
    type: string;
    severity: "warning" | "error" | "critical";
    message: string;
    workflow_id: string | null;
    workflow_name: string | null;
    last_execution_id: string | null;
    occurrences: number;
    first_seen_at: string;
    last_seen_at: string;
}

export interface MonitoringDashboard {
    period: { days: number; from: string; to: string };
    summary: {
        total: number;
        succeeded: number;
        failed: number;
        cancelled: number;
        success_rate: number | null;
        average_seconds: number | null;
    };
    active: { queued: number; running: number };
    daily: DailyRuns[];
    failing_workflows: {
        workflow_id: string;
        workflow_name: string;
        failed: number;
    }[];
    incidents: { open: number; latest: Incident[] };
}

/** What a speech model returns: a reference to its MP3 file. */
export interface AudioFile {
    file: string;
    name: string;
    type: "audio/mpeg";
}
