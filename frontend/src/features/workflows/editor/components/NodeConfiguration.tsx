import type {
    WorkflowNode,
} from "../../types/workflow";

import AiNodeSettings from "../../../ai/components/AiNodeSettings";

import AutomationNodeSettings from "./AutomationNodeSettings";
import FieldPathInput from "./FieldPathInput";
import ConnectorNodeSettings from '../../../integrations/components/ConnectorNodeSettings';

interface Props {
    organizationId: string;
    node: WorkflowNode | null;
    // Only matters on small screens. Large ones always show the panel.
    open: boolean;
    readOnly: boolean;

    onChange: (
        data: Record<string, unknown>,
        field: string
    ) => void;

    onDelete: () => void;
}

export default function NodeConfiguration({
                                              organizationId,
                                              node,
                                              open,
                                              readOnly,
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

    const update = (key: string, value: string) => {
        onChange(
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

                {input("label", "Node Label")}

                {node.type === "ai" && (
                    <AiNodeSettings
                        key={node.id}
                        organizationId={organizationId}
                        data={node.data}
                        readOnly={readOnly}
                        onChange={onChange}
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
