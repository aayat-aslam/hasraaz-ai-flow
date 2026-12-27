import type {
    WorkflowNode,
} from "../../types/workflow";

import AiNodeFields from "./AiNodeFields";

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
    } w-72 shrink-0 overflow-y-auto border-l border-slate-200 bg-white p-5 lg:static lg:block lg:shadow-none`;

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
        label: string,
        multiline = false
    ) => (
        <label className="block space-y-2">

      <span className="text-sm font-medium">
        {label}
      </span>

            {multiline ? (
                <textarea
                    rows={5}
                    value={String(data[key] ?? "")}
                    disabled={readOnly}
                    onChange={(event) =>
                        update(key, event.target.value)
                    }
                    className="w-full rounded-lg border border-slate-200 p-3 text-sm"
                />
            ) : (
                <input
                    value={String(data[key] ?? "")}
                    disabled={readOnly}
                    onChange={(event) =>
                        update(key, event.target.value)
                    }
                    className="w-full rounded-lg border border-slate-200 p-3 text-sm"
                />
            )}

        </label>
    );

    const select = (
        key: string,
        label: string,
        options: string[]
    ) => (
        <label className="block space-y-2">

      <span className="text-sm font-medium">
        {label}
      </span>

            <select
                value={String(data[key] ?? "")}
                disabled={readOnly}
                onChange={(event) =>
                    update(key, event.target.value)
                }
                className="w-full rounded-lg border border-slate-200 p-3 text-sm"
            >
                {options.map((option) => (
                    <option
                        key={option}
                        value={option}
                    >
                        {option}
                    </option>
                ))}
            </select>

        </label>
    );

    return (
        <aside className={panelClass}>

            <h2 className="mb-6 text-lg font-semibold">
                Node Configuration
            </h2>

            <div className="space-y-5">

                {input("label", "Node Label")}

                {node.type === "trigger" && (
                    <>
                        {select(
                            "mode",
                            "Trigger Mode",
                            ["manual", "webhook", "schedule"]
                        )}

                        {data.mode === "schedule" &&
                            input("cron", "Cron Expression")}
                    </>
                )}

                {node.type === "ai" && (
                    <AiNodeFields
                        organizationId={organizationId}
                        data={data}
                        readOnly={readOnly}
                        onChange={(changes, field) =>
                            onChange({ ...data, ...changes }, field)
                        }
                    />
                )}

                {node.type === "condition" && (
                    <>
                        {input("field", "Input Field")}

                        {select(
                            "operator",
                            "Operator",
                            [
                                "equals",
                                "not_equals",
                                "contains",
                                "exists",
                            ]
                        )}

                        {data.operator !== "exists" &&
                            input("value", "Compare Value")}
                    </>
                )}

                {node.type === "http" && (
                    <>
                        {select(
                            "method",
                            "HTTP Method",
                            [
                                "GET",
                                "POST",
                                "PUT",
                                "PATCH",
                                "DELETE",
                            ]
                        )}

                        {input("url", "Request URL")}
                    </>
                )}

                {node.type === "transform" && (
                    <>
                        {input(
                            "expression",
                            "Transformation Expression",
                            true
                        )}
                    </>
                )}

                {node.type === "output" && (
                    <>
                        {input("field", "Output Field")}
                    </>
                )}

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
