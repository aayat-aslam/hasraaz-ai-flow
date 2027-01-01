import { useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";
import { Clock, Hand, Webhook, Zap } from "lucide-react";

import { triggerApi } from "../../../api/triggerApi";
import { workflowApi } from "../../../api/workflowApi";
import GlassCard from "../../../components/GlassCard";
import IconTile from "../../../components/IconTile";
import Loader from "../../../components/Loader";
import { PLAIN_BUTTON, PRIMARY_BUTTON } from "../../../utils/depth";
import { askUser } from "../../../utils/dialog";
import { errorMessage } from "../../../utils/errorMessage";
import { useAuthStore } from "../../auth/authStore";
import type { Workflow } from "../../workflows/types/workflow";
import WebhookDetails from "../components/WebhookDetails";
import type { TriggerKind, WorkflowTrigger } from "../types/trigger";
import { sameSettings, triggerSettings } from "../utils/trigger";

const kindNames: Record<string, string> = {
    manual: "Manual",
    webhook: "Webhook",
    schedule: "Schedule",
};

const kindIcons = { webhook: Webhook, schedule: Clock };

// Why the server switched a trigger off.
const stopReasons: Record<string, string> = {
    trigger_requires_reconfiguration:
        "The workflow was published again, or the person who enabled the trigger can no longer run it.",
    invalid_workflow_configuration:
        "The published workflow has a setting that is not valid.",
    workflow_not_executable: "The workflow could not be run.",
};

// Why a run on the schedule was left out. The trigger itself goes on.
const skipReasons: Record<string, string> = {
    subscription_required: "Your organization has no active plan.",
    execution_limit_reached:
        "Your organization has used all runs of this month.",
};

const dateTime = (value: string | null, fallback: string) =>
    value ? new Date(value).toLocaleString() : fallback;

interface FormProps {
    workflowId: string;
    organizationId: string;
    canConfigure: boolean;
    canDisable: boolean;
}

function TriggerForm({
    workflowId,
    organizationId,
    canConfigure,
    canDisable,
}: FormProps) {
    const [workflow, setWorkflow] = useState<Workflow | null>(null);
    const [trigger, setTrigger] = useState<WorkflowTrigger | null>(null);
    const [secret, setSecret] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState("");

    useEffect(() => {
        let active = true;

        Promise.all([
            workflowApi.get(workflowId, organizationId),
            triggerApi.get(workflowId, organizationId),
        ])
            .then(([loadedWorkflow, loadedTrigger]) => {
                if (!active) return;

                setWorkflow(loadedWorkflow);
                setTrigger(loadedTrigger);
            })
            .catch((error) => {
                if (!active) return;

                setError(
                    errorMessage(error, "Unable to load the trigger.")
                );
            });

        return () => {
            active = false;
        };
    }, [workflowId, organizationId]);

    const alert = error && (
        <div
            role="alert"
            className="rounded-lg bg-brand-red-light p-4 text-brand-red-dark"
        >
            {error}
        </div>
    );

    if (!workflow) {
        return alert || <Loader label="Loading trigger..." />;
    }

    const published = workflow.published_version
        ? triggerSettings(workflow.published_version.definition)
        : null;

    const kind: TriggerKind | null =
        workflow.status !== "archived" &&
        (published?.mode === "webhook" || published?.mode === "schedule")
            ? published.mode
            : null;

    const enabled = trigger?.enabled ?? false;

    // It still follows an older version, or another schedule.
    const outdated =
        enabled &&
        (trigger!.requires_reconfiguration ||
            trigger!.kind !== kind ||
            (kind === "schedule" &&
                trigger!.cron_expression !== published!.cron));

    const unpublishedChange =
        published !== null &&
        !sameSettings(published, triggerSettings(workflow.draft_definition));

    async function configure() {
        if (saving || !canConfigure || !kind || !published) return;

        if (
            enabled &&
            trigger?.kind === "webhook" &&
            !(await askUser(
                kind === "webhook"
                    ? {
                          title: "Create a new secret?",
                          subject: workflow!.name,
                          text: "The current secret stops working at once. Systems that call this webhook need the new one.",
                          action: "Create new secret",
                          tone: "danger",
                      }
                    : {
                          title: "Switch to a schedule?",
                          subject: workflow!.name,
                          text: "The workflow will run on a schedule, and its webhook stops working.",
                          action: "Switch to schedule",
                          tone: "danger",
                      }
            ))
        ) {
            return;
        }

        setSaving(true);
        setError("");
        setSecret(null);

        try {
            // It may have been published again since this page was opened.
            const latest = await workflowApi.get(workflowId, organizationId);

            setWorkflow(latest);

            if (
                !latest.published_version ||
                !sameSettings(
                    published,
                    triggerSettings(latest.published_version.definition)
                )
            ) {
                setError(
                    "The published trigger has changed. Check the new settings below, then try again."
                );
                return;
            }

            const result = await triggerApi.configure(
                workflowId,
                organizationId,
                kind === "schedule"
                    ? { kind, cron_expression: published.cron }
                    : { kind }
            );

            setTrigger(result.data);
            setSecret(result.secret);
        } catch (error) {
            setError(errorMessage(error, "Unable to enable the trigger."));
        } finally {
            setSaving(false);
        }
    }

    async function disable() {
        if (saving || !canDisable) return;

        if (
            trigger?.kind === "webhook" &&
            !(await askUser({
                title: "Disable this webhook?",
                subject: workflow!.name,
                text: "Requests to the webhook will be refused, and enabling it again creates a new secret.",
                action: "Disable",
                tone: "danger",
            }))
        ) {
            return;
        }

        setSaving(true);
        setError("");

        try {
            await triggerApi.disable(workflowId, organizationId);

            setSecret(null);
            setTrigger(
                (current) =>
                    current && {
                        ...current,
                        enabled: false,
                        next_run_at: null,
                    }
            );
        } catch (error) {
            setError(errorMessage(error, "Unable to disable the trigger."));
        } finally {
            setSaving(false);
        }
    }

    const status = outdated
        ? {
              text: "Needs update",
              badge: "bg-brand-amber/20 text-amber-900",
              colour: "var(--color-brand-amber)",
              tone: "amber" as const,
          }
        : enabled
            ? {
                  text: "Enabled",
                  badge: "bg-brand-green-light text-brand-green-dark",
                  colour: "var(--color-brand-green)",
                  tone: "green" as const,
              }
            : {
                  text: "Disabled",
                  badge: "bg-slate-100 text-slate-700",
                  colour: "#94a3b8",
                  tone: "slate" as const,
              };

    const action = !enabled
        ? `Enable ${kind}`
        : outdated
            ? "Update trigger"
            : kind === "webhook"
                ? "Create new secret"
                : null;

    return (
        <div className="space-y-6">
            {alert}

            <GlassCard colour={status.colour} className="p-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <IconTile
                            icon={
                                kind
                                    ? kindIcons[kind]
                                    : published?.mode === "manual"
                                        ? Hand
                                        : Zap
                            }
                            tone={status.tone}
                            size="lg"
                        />

                        <div>
                            <h2 className="font-semibold break-words">
                                {workflow.name}
                            </h2>

                            <p className="text-sm text-gray-700">
                                {published
                                    ? `${kindNames[published.mode] ?? published.mode} trigger, version ${workflow.published_version!.version}`
                                    : "Not published"}
                            </p>
                        </div>
                    </div>

                    <span
                        className={`rounded-full px-3 py-1 text-xs font-medium ${status.badge}`}
                    >
                        {status.text}
                    </span>
                </div>

                {kind === "schedule" && (
                    <dl className="mt-5 grid gap-4 border-t border-slate-900/10 pt-4 text-sm sm:grid-cols-3">
                        <div>
                            <dt className="text-gray-700">
                                Cron expression (UTC)
                            </dt>
                            <dd className="mt-1 font-mono font-medium">
                                {published!.cron || "Not set"}
                            </dd>
                        </div>

                        <div>
                            <dt className="text-gray-700">
                                Next run (your time)
                            </dt>
                            <dd className="mt-1 font-medium">
                                {dateTime(
                                    trigger?.next_run_at ?? null,
                                    "Not scheduled"
                                )}
                            </dd>
                        </div>

                        <div>
                            <dt className="text-gray-700">
                                Last run (your time)
                            </dt>
                            <dd className="mt-1 font-medium">
                                {dateTime(
                                    trigger?.last_run_at ?? null,
                                    "Never"
                                )}
                            </dd>
                        </div>
                    </dl>
                )}

                <div className="mt-5 space-y-2 border-t border-slate-900/10 pt-4 text-sm text-gray-700">
                    {outdated && (
                        <p className="font-medium text-gray-900">
                            {trigger!.requires_reconfiguration
                                ? "The workflow was published again, so this trigger no longer starts it."
                                : "This trigger differs from the published workflow."}
                            {kind && " Update it to use the current version."}
                        </p>
                    )}

                    {!enabled && trigger?.last_error && (
                        <p className="font-medium text-gray-900">
                            The trigger was switched off.{" "}
                            {stopReasons[trigger.last_error] ??
                                trigger.last_error}
                        </p>
                    )}

                    {enabled && trigger?.last_error && (
                        <p className="font-medium text-gray-900">
                            The last run was skipped.{" "}
                            {skipReasons[trigger.last_error] ??
                                trigger.last_error}
                        </p>
                    )}

                    {workflow.status === "archived" ? (
                        <p>
                            This workflow is archived, so it can't start
                            automatically.
                        </p>
                    ) : !published ? (
                        <p>
                            Choose Webhook or Schedule in the trigger node,
                            then publish the workflow.
                        </p>
                    ) : !kind ? (
                        <p>
                            The published version is started by hand. To start
                            it automatically, choose Webhook or Schedule in
                            the trigger node and publish again.
                        </p>
                    ) : (
                        <p>
                            {kind === "schedule"
                                ? "The schedule comes"
                                : "The trigger type comes"}{" "}
                            from the trigger node of the published version.
                        </p>
                    )}

                    {unpublishedChange && (
                        <p className="font-medium text-gray-900">
                            The trigger node in your draft is different.
                            Publish the workflow to use it here.
                        </p>
                    )}

                    {kind && !canConfigure && (
                        <p>
                            You need permission to edit and run workflows to
                            change this trigger.
                        </p>
                    )}
                </div>

                <div className="mt-5 flex flex-wrap items-center gap-4">
                    {kind && action && canConfigure && (
                        <button
                            type="button"
                            className={`rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-medium text-white hover:bg-brand-blue-dark disabled:opacity-50 ${PRIMARY_BUTTON}`}
                            onClick={configure}
                            disabled={saving}
                        >
                            {saving ? "Saving..." : action}
                        </button>
                    )}

                    {enabled && canDisable && (
                        <button
                            type="button"
                            className={`rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium disabled:opacity-50 ${PLAIN_BUTTON}`}
                            onClick={disable}
                            disabled={saving}
                        >
                            Disable
                        </button>
                    )}

                    <Link
                        to={`/workflows/${workflowId}/builder`}
                        className="text-sm font-medium text-brand-blue hover:text-brand-blue-dark"
                    >
                        Open workflow builder
                    </Link>
                </div>
            </GlassCard>

            {enabled && trigger?.kind === "webhook" && trigger.webhook_path && (
                <WebhookDetails
                    path={trigger.webhook_path}
                    secret={secret}
                    onHideSecret={() => setSecret(null)}
                />
            )}
        </div>
    );
}

export default function WorkflowTriggerPage() {
    const { id } = useParams<{ id: string }>();

    const user = useAuthStore((state) => state.user);

    const organizationId =
        user?.current_organization_id ?? user?.organizations[0]?.id;

    const permissions =
        user?.organizations.find((item) => item.id === organizationId)
            ?.permissions ?? [];

    const canUpdate = permissions.includes("workflows.update");

    return (
        <main className="mx-auto max-w-4xl px-6 py-8">
            <div className="mb-6">
                <Link
                    to={`/workflows/${id}/edit`}
                    className="text-sm text-brand-blue"
                >
                    ← Back to workflow
                </Link>

                <h1 className="mt-3 text-2xl font-bold">Workflow trigger</h1>

                <p className="mt-1 text-gray-600">
                    Start the published workflow automatically.
                </p>
            </div>

            {!id || !organizationId ? (
                <p>Select an organization and workflow.</p>
            ) : !permissions.includes("workflows.view") ? (
                <p>You cannot view this workflow.</p>
            ) : (
                <TriggerForm
                    key={`${organizationId}:${id}`}
                    workflowId={id}
                    organizationId={organizationId}
                    canConfigure={
                        canUpdate && permissions.includes("workflows.execute")
                    }
                    canDisable={canUpdate}
                />
            )}
        </main>
    );
}
