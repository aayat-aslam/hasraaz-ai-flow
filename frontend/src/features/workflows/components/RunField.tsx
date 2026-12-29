import { useEffect, useRef } from "react";

import { choices, fieldLabel, type InputField } from "../utils/inputFields";

/** What an earlier run got from a file, to use again. */
export interface KeptFile {
    kept: unknown;
}

export type FieldValue = string | boolean | File | KeptFile;

export const isKept = (value: unknown): value is KeptFile =>
    typeof value === "object" && value !== null && "kept" in value;

interface Props {
    field: InputField;
    value: FieldValue | undefined;
    disabled: boolean;
    onChange: (value: FieldValue | undefined) => void;
}

const inputClass =
    "w-full rounded-lg border border-slate-300 bg-white p-3 text-sm";

const inputTypes: Partial<Record<InputField["type"], string>> = {
    text: "text",
    number: "number",
    date: "date",
    email: "email",
    link: "url",
};

function Preview({ file }: { file: File }) {
    const image = useRef<HTMLImageElement>(null);

    useEffect(() => {
        const address = URL.createObjectURL(file);

        if (image.current) image.current.src = address;

        return () => URL.revokeObjectURL(address);
    }, [file]);

    return (
        <img
            ref={image}
            alt={`Preview of ${file.name}`}
            className="mt-2 max-h-40 rounded-lg border border-slate-200"
        />
    );
}

/** One field of the form that starts a run. */
export default function RunField({ field, value, disabled, onChange }: Props) {
    const { name, type, required = false } = field;
    const label = fieldLabel(name);
    const text = typeof value === "string" ? value : "";

    if (type === "yes_no") {
        return (
            <label className="flex items-center gap-2 text-sm font-medium">
                <input
                    type="checkbox"
                    disabled={disabled}
                    checked={value === true}
                    onChange={(event) => onChange(event.target.checked)}
                    className="size-4"
                />
                {label}
            </label>
        );
    }

    const shared = { "aria-label": label, disabled, required };

    return (
        <div className="space-y-2">
            <span aria-hidden="true" className="block text-sm font-medium">
                {label}
                {!required && (
                    <span className="font-normal text-gray-600"> (optional)</span>
                )}
            </span>

            {type === "long_text" ? (
                <textarea
                    {...shared}
                    rows={4}
                    value={text}
                    onChange={(event) => onChange(event.target.value)}
                    className={inputClass}
                />
            ) : type === "choice" ? (
                <select
                    {...shared}
                    value={text}
                    onChange={(event) => onChange(event.target.value)}
                    className={inputClass}
                >
                    <option value="">Choose...</option>
                    {choices(field).map((option) => (
                        <option key={option}>{option}</option>
                    ))}
                </select>
            ) : type === "image" || type === "text_file" ? (
                <>
                    <input
                        {...shared}
                        type="file"
                        required={required && !isKept(value)}
                        accept={
                            type === "image"
                                ? "image/*"
                                : ".txt,.csv,.json,.md,.xml,.html,text/*"
                        }
                        onChange={(event) => onChange(event.target.files?.[0])}
                        className={`${inputClass} file:mr-3 file:rounded-md file:border-0 file:bg-brand-blue file:px-3 file:py-1 file:text-sm file:font-medium file:text-white`}
                    />
                    {isKept(value) && (
                        <p className="text-xs text-gray-600">
                            The file of the last run is used, unless you choose
                            another one.
                        </p>
                    )}
                    {type === "image" && value instanceof File && (
                        <Preview file={value} />
                    )}
                </>
            ) : (
                <input
                    {...shared}
                    type={inputTypes[type]}
                    step={type === "number" ? "any" : undefined}
                    placeholder={type === "link" ? "https://" : undefined}
                    value={text}
                    onChange={(event) => onChange(event.target.value)}
                    className={inputClass}
                />
            )}
        </div>
    );
}
