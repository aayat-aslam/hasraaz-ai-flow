import { useNavigate } from "react-router-dom";

import WorkflowForm from "../components/WorkflowForm";
import { useWorkflowStore } from "../store/workflowStore";

export default function WorkflowCreatePage() {
    const navigate = useNavigate();

    const createWorkflow =
        useWorkflowStore((state) => state.createWorkflow);

    async function handleSubmit(
        name: string,
        description: string
    ) {
        const workflow = await createWorkflow(
            name,
            description
        );

        navigate(`/workflows/${workflow.id}/edit`);
    }

    return (
        <main className="mx-auto max-w-3xl px-6 py-8">
            <h1 className="mb-2 text-2xl font-bold">
                Create Workflow
            </h1>

            <p className="mb-7 text-gray-600">
                Start by giving your workflow a name.
            </p>

            <WorkflowForm
                submitLabel="Create Workflow"
                onSubmit={handleSubmit}
            />
        </main>
    );
}
