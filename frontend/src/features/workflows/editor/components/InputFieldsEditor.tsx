import { Plus, Trash2 } from "lucide-react";

import {
    fieldTypes,
    parseFields,
    type FieldType,
    type InputField,
} from "../../utils/inputFields";

interface Props {
    value: unknown;
    onChange: (value: string) => void;
}

const inputClass =
    "w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm";

/** The fields of the form that is shown to run the workflow by hand. */
export default function InputFieldsEditor({ value, onChange }: Props) {
    const fields = parseFields(value);

    const save = (next: InputField[]) =>
        onChange(next.length ? JSON.stringify(next) : "");

    const change = (index: number, changes: Partial<InputField>) =>
        save(
            fields.map((field, position) =>
                position === index ? { ...field, ...changes } : field
            )
        );

    return (
        <section aria-label="Input fields" className="space-y-3">
            <h3 className="text-sm font-medium">Input fields</h3>

            <p className="text-xs text-slate-500">
                The form shown when someone clicks Run. Other nodes use the
                field name, for example in a condition.
            </p>

            {fields.map((field, index) => (
                <div
                    key={index}
                    className="space-y-2 rounded-lg border border-slate-200 p-3"
                >
                    <div className="flex gap-2">
                        <input
                            aria-label={`Name of field ${index + 1}`}
                            placeholder="Name, such as text"
                            maxLength={64}
                            value={field.name}
                            onChange={(event) =>
                                change(index, {
                                    name: event.target.value
                                        .replace(/\s+/g, "_")
                                        .replace(/[^A-Za-z0-9_-]/g, ""),
                                })
                            }
                            className={inputClass}
                        />

                        <button
                            type="button"
                            aria-label={`Remove field ${index + 1}`}
                            title="Remove field"
                            onClick={() =>
                                save(fields.filter((_, position) => position !== index))
                            }
                            className="shrink-0 rounded-lg p-2 text-brand-red-dark hover:bg-brand-red-light"
                        >
                            <Trash2 aria-hidden="true" size={16} />
                        </button>
                    </div>

                    <select
                        aria-label={`Type of field ${index + 1}`}
                        value={field.type}
                        onChange={(event) =>
                            change(index, { type: event.target.value as FieldType })
                        }
                        className={inputClass}
                    >
                        {Object.entries(fieldTypes).map(([type, label]) => (
                            <option key={type} value={type}>
                                {label}
                            </option>
                        ))}
                    </select>

                    {field.type === "choice" && (
                        <input
                            aria-label={`Choices of field ${index + 1}`}
                            placeholder="Choices, such as sales, support"
                            value={field.options ?? ""}
                            onChange={(event) =>
                                change(index, { options: event.target.value })
                            }
                            className={inputClass}
                        />
                    )}

                    {/* A box that isn't ticked already means no. */}
                    {field.type !== "yes_no" && (
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={field.required ?? false}
                                onChange={(event) =>
                                    change(index, { required: event.target.checked })
                                }
                            />
                            Required
                        </label>
                    )}
                </div>
            ))}

            {fields.length < 20 && (
                <button
                    type="button"
                    onClick={() =>
                        save([...fields, { name: "", type: "text", required: true }])
                    }
                    className="flex items-center gap-1 text-sm font-medium text-brand-blue hover:text-brand-blue-dark"
                >
                    <Plus aria-hidden="true" size={16} />
                    Add field
                </button>
            )}
        </section>
    );
}
