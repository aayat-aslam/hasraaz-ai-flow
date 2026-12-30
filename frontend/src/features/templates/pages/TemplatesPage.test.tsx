import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import { afterEach, expect, it, vi } from "vitest";

import { useAuthStore } from "../../auth/authStore";
import TemplatesPage from "./TemplatesPage";

vi.mock("../../../api/templateApi", () => ({
    getTemplates: vi.fn(async () => ({ data: [], last_page: 1 })),
}));

vi.mock("../../../api/workflowApi", () => ({
    workflowApi: {
        list: vi.fn(async () => ({
            data: [
                { id: "a", name: "Leads", description: "Finds leads" },
                { id: "b", name: "Tickets", description: null },
                { id: "c", name: "Orders", description: "Sorts orders" },
            ],
            meta: { last_page: 1 },
        })),
    },
}));

afterEach(cleanup);

const field = (label: string) =>
    screen.getByLabelText<HTMLInputElement>(new RegExp(`^${label}`));

const change = (label: string, value: string) =>
    fireEvent.change(field(label), { target: { value } });

it("fills in the text of the chosen workflow, but keeps the user's own", async () => {
    useAuthStore.setState({
        user: {
            current_organization_id: "org",
            organizations: [
                {
                    id: "org",
                    name: "Company",
                    permissions: [
                        "workflows.view",
                        "workflows.create",
                        "workflows.update",
                    ],
                },
            ],
        } as never,
    });
    render(<TemplatesPage />, { wrapper: MemoryRouter });

    fireEvent.click(screen.getByText("Create template"));
    await screen.findByText("Leads");

    const text = () => [field("Name").value, field("Description").value];

    change("Source workflow", "a");
    expect(text()).toEqual(["Leads", "Finds leads"]);

    change("Source workflow", "b");
    expect(text()).toEqual(["Tickets", ""]);

    change("Name", "My own name");
    change("Source workflow", "");
    change("Source workflow", "c");
    expect(text()).toEqual(["My own name", "Sorts orders"]);
});
