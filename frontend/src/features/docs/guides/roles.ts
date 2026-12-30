import type { Guide } from "../types";

export const roles: Guide = {
    slug: "roles",
    title: "Roles and permissions",
    summary: "Who may do what in an organization.",
    sections: [
        {
            title: "What each role may do",
            blocks: [
                {
                    type: "table",
                    head: ["Action", "Owner", "Admin", "Member", "Viewer"],
                    rows: [
                        ["See workflows, templates and runs", "Yes", "Yes", "Yes", "Yes"],
                        ["Create, edit and run workflows", "Yes", "Yes", "Yes", "No"],
                        ["Publish workflows", "Yes", "Yes", "No", "No"],
                        ["Install and create templates", "Yes", "Yes", "Yes", "No"],
                        ["Share or archive templates", "Yes", "Yes", "No", "No"],
                        ["Add AI keys and connections", "Yes", "Yes", "No", "No"],
                        ["See usage and billing", "Yes", "Yes", "No", "Yes"],
                        ["Change the plan", "Yes", "No", "No", "No"],
                    ],
                },
                {
                    type: "text",
                    text: "Your role is shown on the [Dashboard](/dashboard). You can have another role in every organization.",
                },
                {
                    type: "note",
                    text: "Is a button missing or disabled? Your role probably doesn't allow it. Ask an owner or admin of your organization.",
                },
            ],
        },
    ],
};
