import { useState } from 'react';

interface Props {
    // The user's own organizations, without the one that shares.
    organizations: { id: string; name: string }[];
    value: string;
    onChange: (organizationId: string) => void;
}

const ANOTHER = 'another';

const field =
    'mt-1 w-full rounded-lg border border-slate-300 bg-white p-2';

/** Chooses who gets a template. Other companies are not listed to anyone. */
export default function RecipientPicker({
    organizations,
    value,
    onChange,
}: Props) {
    const [another, setAnother] = useState(
        value !== '' && !organizations.some(({ id }) => id === value),
    );

    const typing = another || !organizations.length;

    return (
        <div className="space-y-3">
            {organizations.length > 0 && (
                <label className="block text-sm">
                    Share with

                    <select
                        value={another ? ANOTHER : value}
                        onChange={(event) => {
                            const chosen = event.target.value;

                            setAnother(chosen === ANOTHER);
                            onChange(chosen === ANOTHER ? '' : chosen);
                        }}
                        className={field}
                    >
                        <option value="">Select an organization</option>

                        {organizations.map(({ id, name }) => (
                            <option key={id} value={id}>
                                {name}
                            </option>
                        ))}

                        <option value={ANOTHER}>
                            Another organization...
                        </option>
                    </select>
                </label>
            )}

            {typing && (
                <label className="block text-sm">
                    Organization ID

                    <input
                        value={value}
                        onChange={(event) =>
                            onChange(event.target.value.trim())
                        }
                        className={field}
                    />

                    <span className="mt-1 block text-xs text-gray-600">
                        Ask the organization for it. They can copy it from
                        Templates, under Shared with me.
                    </span>
                </label>
            )}
        </div>
    );
}
