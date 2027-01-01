import type {
    WorkflowNode,
} from "../../types/workflow";

import { TriangleAlert } from "lucide-react";

import AiNodeSettings from "../../../ai/components/AiNodeSettings";

import AutomationNodeSettings from "./AutomationNodeSettings";
import FieldPathInput from "./FieldPathInput";
import ConnectorNodeSettings from '../../../integrations/components/ConnectorNodeSettings';
import SubworkflowConfiguration from "./SubworkflowConfiguration";
import { PLAIN_BUTTON } from "../../../../utils/depth";
import { NODE_REGISTRY } from "../utils/graph";
import type { InputAdvice } from "../utils/inputAdvice";
import { describeNode } from "../utils/nodeLogic";

interface Props {
    organizationId: string;
    workflowId: string;
    node: WorkflowNode | null;
    // Only matters on small screens. Large ones always show the panel.
    open: boolean;
    readOnly: boolean;
    advice?: InputAdvice | null;

    onChange: (
        data: Record<string, unknown>,
        field: string
    ) => void;

    onDelete: () => void;
}

export default function NodeConfiguration({
                                              organizationId,
                                              workflowId,
                                              node,
                                              open,
                                              readOnly,
                                              advice,
                                              onChange,
                                              onDelete,
                                          }: Props) {
    const panelClass = `${
        open ? "absolute inset-y-0 right-0 z-20 shadow-lg" : "hidden"
    } surface w-72 shrink-0 overflow-y-auto border-l border-slate-200 bg-white p-5 lg:static lg:block lg:shadow-none`;

    if (!node) {
        return (
            <aside className={panelClass}>
                <h2 className="font-semibold">
                    Node Configuration
                </h2>

                <p className="mt-4 text-sm text-gray-500">
                    Select a node to configure it.
                </p>
            </aside>
        );
    }

    const data = node.data;

    // Set on nodes from the AI assistant and from an imported file.
    const unconfigured = data.needs_configuration === true;

    // Such a node has none of its settings, not even those that the form
    // shows as already chosen, such as the AI provider.
    const complete = (next: Record<string, unknown>) =>
        unconfigured ? { ...NODE_REGISTRY[node.type].defaults, ...next } : next;

    const change = (next: Record<string, unknown>, field: string) =>
        onChange(complete(next), field);

    const { configuration_hint: hint, ...settings } = data;

    const configured = complete({ ...settings, needs_configuration: false });

    const update = (key: string, value: string) => {
        change(
            {
                ...data,
                [key]: value,
            },
            key
        );
    };

    const input = (
        key: string,
        label: string
    ) => (
        <label className="block space-y-2">

      <span className="text-sm font-medium">
        {label}
      </span>

            <input
                value={String(data[key] ?? "")}
                disabled={readOnly}
                onChange={(event) =>
                    update(key, event.target.value)
                }
                className="w-full rounded-lg border border-slate-200 p-3 text-sm"
            />

        </label>
    );

    const pathInput = (
        key: string,
        label: string,
        hint: string
    ) => (
        <FieldPathInput
            key={`${node.id}-${key}`}
            label={label}
            hint={hint}
            value={String(data[key] ?? "")}
            readOnly={readOnly}
            onChange={(value) => update(key, value)}
        />
    );

    return (
        <aside className={panelClass}>

            <h2 className="mb-6 text-lg font-semibold">
                Node Configuration
            </h2>

            <div className="space-y-5">

                {unconfigured && (
                    <div className="space-y-3 rounded-lg bg-brand-amber/20 p-3 text-sm text-slate-900">
                        <p>
                            This AI-generated or imported node must be
                            configured before the workflow can be published.
                        </p>

                        {hint && (
                            <p className="break-words whitespace-pre-line">
                                <strong>Tip: </strong>
                                {hint}
                            </p>
                        )}

                        {!readOnly && (
                            <button
                                type="button"
                                disabled={
                                    describeNode(node.type, configured)
                                        .incomplete
                                }
                                onClick={() =>
                                    onChange(configured, "needs_configuration")
                                }
                                className={`rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium disabled:opacity-50 ${PLAIN_BUTTON}`}
                            >
                                Mark as configured
                            </button>
                        )}
                    </div>
                )}

                {advice && (
                    <section
                        aria-label="Warning"
                        className="space-y-2 rounded-lg border border-brand-red-dark bg-brand-red-light p-3 text-sm text-slate-900"
                    >
                        <h3 className="flex items-start gap-2 font-semibold text-brand-red-dark">
                            <TriangleAlert
                                aria-hidden="true"
                                size={18}
                                className="mt-px shrink-0"
                            />
                            {advice.title ?? "This node will fail when it runs"}
                        </h3>

                        <p className="break-words">{advice.problem}</p>

                        <p className="break-words">
                            <strong>To fix it: </strong>
                            {advice.fix}
                        </p>

                        {advice.mapping && !readOnly && (
                            <button
                                type="button"
                                onClick={() =>
                                    update("input_mapping", advice.mapping!)
                                }
                                className="mt-1 w-full rounded-lg bg-brand-red-dark px-3 py-2 text-sm font-medium text-white transition hover:brightness-110"
                            >
                                Fill in the input mapping
                            </button>
                        )}
                    </section>
                )}

                {input("label", "Node Label")}

                {node.type === "ai" && (
                    <AiNodeSettings
                        key={node.id}
                        organizationId={organizationId}
                        data={node.data}
                        readOnly={readOnly}
                        onChange={change}
                    />
                )}

                {node.type === "transform" && (
                    <>
                        {pathInput(
                            "expression",
                            "Transformation Expression",
                            "Required. The field to pass to the next node. Use a dot for a field inside another, or $ for the whole input."
                        )}
                    </>
                )}

                {node.type === "output" && (
                    <>
                        {pathInput(
                            "field",
                            "Output Field",
                            "Optional. The field to return. Leave empty to return the whole input."
                        )}
                    </>
                )}

                {node.type === 'connector' && (
                    <ConnectorNodeSettings
                        key={node.id}
                        organizationId={organizationId}
                        readOnly={readOnly}
                        data={node.data}
                        update={update}
                    />
                )}

                {node.type === "subworkflow" && (
                    <SubworkflowConfiguration
                        key={node.id}
                        organizationId={organizationId}
                        currentWorkflowId={workflowId}
                        readOnly={readOnly}
                        value={data.workflow_version_id}
                        onChange={(versionId) =>
                            update("workflow_version_id", versionId)
                        }
                    />
                )}

                <fieldset disabled={readOnly}>
                    <AutomationNodeSettings
                        type={node.type}
                        data={node.data}
                        update={update}
                    />
                </fieldset>

                {!readOnly && (
                    <button
                        onClick={onDelete}
                        className="w-full rounded-lg bg-brand-red-light px-4 py-2 text-sm font-medium text-brand-red-dark"
                    >
                        Delete Node
                    </button>
                )}

            </div>

        </aside>
    );
}
