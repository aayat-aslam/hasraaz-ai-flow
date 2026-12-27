import { useId } from "react";

import { isFieldPath } from "../utils/fieldPath";

interface Props {
    label: string;
    hint: string;
    value: string;
    readOnly: boolean;
    onChange: (value: string) => void;
}

export default function FieldPathInput({
    label,
    hint,
    value,
    readOnly,
    onChange,
}: Props) {
    const id = useId();

    // An empty box is not a mistake yet. The hint says whether it is needed.
    const invalid = value !== "" && !isFieldPath(value);

    return (
        <div className="space-y-2">
            <label className="block space-y-2">
                <span className="text-sm font-medium">{label}</span>

                <input
                    value={value}
                    disabled={readOnly}
                    placeholder="customer.name"
                    autoCapitalize="none"
                    autoComplete="off"
                    spellCheck={false}
                    aria-invalid={invalid}
                    aria-describedby={
                        invalid ? `${id}-error ${id}-hint` : `${id}-hint`
                    }
                    onChange={(event) => onChange(event.target.value)}
                    className={`w-full rounded-lg border p-3 text-sm ${
                        invalid ? "border-brand-red-dark" : "border-slate-200"
                    }`}
                />
            </label>

            {invalid && (
                <p
                    id={`${id}-error`}
                    role="alert"
                    className="text-sm text-brand-red-dark"
                >
                    Enter a field path such as customer.name, or $ for the
                    whole input. Spaces aren't allowed.
                </p>
            )}

            <p id={`${id}-hint`} className="text-xs text-gray-500">
                {hint}
            </p>
        </div>
    );
}
