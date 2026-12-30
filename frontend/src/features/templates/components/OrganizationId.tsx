import CopyButton from '../../automation/components/CopyButton';

interface Props {
    id: string;
    name: string;
}

/** What another organization needs to share a template with this one. */
export default function OrganizationId({ id, name }: Props) {
    return (
        <section
            aria-label="Your organization ID"
            className="space-y-3 rounded-xl border border-slate-200 bg-white p-5"
        >
            <div>
                <h2 className="font-semibold">Your organization ID</h2>

                <p className="mt-1 text-sm text-gray-500">
                    Send this ID to the person who wants to share a template
                    with {name}. The template then appears here.
                </p>
            </div>

            <div className="flex flex-wrap items-center gap-3">
                <code className="rounded-lg bg-slate-100 px-3 py-2 text-sm break-all select-all">
                    {id}
                </code>

                <CopyButton text={id} label="Copy ID" />
            </div>
        </section>
    );
}
