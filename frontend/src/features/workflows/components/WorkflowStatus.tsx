import type {
    WorkflowStatus as Status,
} from "../types/workflow";

interface Props {
    status: Status;
}

export default function WorkflowStatus({
                                           status,
                                       }: Props) {
    const styles: Record<Status, string> = {
        draft: "bg-gray-100 text-gray-700",
        published: "bg-brand-green-light text-brand-green-dark",
        archived: "bg-brand-amber/20 text-amber-900",
    };

    return (
        <span
            className={`rounded-full px-3 py-1 text-xs font-medium ${styles[status]}`}
        >
      {status.toUpperCase()}
    </span>
    );
}
