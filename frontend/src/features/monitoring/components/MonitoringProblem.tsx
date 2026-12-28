/** Shown above the last data, which stays while it is tried again. */
export default function MonitoringProblem({
    denied,
    subject,
}: {
    denied: boolean;
    subject: string;
}) {
    return (
        <p
            role="alert"
            className="rounded-lg bg-brand-red-light p-4 text-sm text-brand-red-dark"
        >
            {denied
                ? `This ${subject} doesn't exist, or you don't have access to it.`
                : `Unable to load the latest ${subject}. Trying again...`}
        </p>
    );
}
