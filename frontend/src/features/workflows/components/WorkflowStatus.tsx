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
        published: "bg-green-100 text-green-700",
        archived: "bg-orange-100 text-orange-700",
    };

    return (
        <span
            className={`rounded-full px-3 py-1 text-xs font-medium ${styles[status]}`}
        >
      {status.toUpperCase()}
    </span>
    );
}
