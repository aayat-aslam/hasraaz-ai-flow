import { Rocket } from "lucide-react";

import { askUser } from "../../../utils/dialog";
import type { Workflow } from "../types/workflow";

interface Props {
    workflow: Workflow;
    label?: string;
    publishing: boolean;
    disabled?: boolean;
    className: string;
    onPublish: () => void;
}

/** The publish button, which first explains what publishing changes. */
export default function PublishWorkflow({
    workflow,
    label = "Publish",
    publishing,
    disabled = false,
    className,
    onPublish,
}: Props) {
    async function ask() {
        const republish = workflow.published_version_id !== null;
        const version = workflow.published_version?.version;

        // Such a trigger stays on the old version until it is enabled again.
        const automatic = workflow.draft_definition.nodes.some(
            ({ type, data }) =>
                type === "trigger" &&
                ["webhook", "schedule"].includes(String(data.mode))
        );

        const accepted = await askUser({
            title: republish ? "Publish a new version?" : "Publish this workflow?",
            subject: workflow.name,
            text: republish
                ? `New runs will use your current draft instead of ${
                      version ? `version ${version}` : "the published version"
                  }. Earlier versions stay in the version history.`
                : "Your current draft becomes the first version, and the workflow can then run.",
            warning:
                republish && automatic
                    ? "If this workflow starts by itself, enable its trigger again on the Triggers page afterwards."
                    : undefined,
            action: republish ? "Publish new version" : "Publish now",
            tone: "publish",
            icon: Rocket,
        });

        if (accepted) onPublish();
    }

    return (
        <button
            type="button"
            disabled={disabled || publishing}
            onClick={() => void ask()}
            className={className}
        >
            {publishing ? "Publishing..." : label}
        </button>
    );
}
