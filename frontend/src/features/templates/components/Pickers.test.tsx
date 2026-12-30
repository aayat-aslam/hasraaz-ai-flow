import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { useState } from "react";
import { afterEach, expect, it, vi } from "vitest";

import { workflowApi } from "../../../api/workflowApi";
import RecipientPicker from "./RecipientPicker";
import WorkflowPicker from "./WorkflowPicker";

vi.mock("../../../api/workflowApi", () => ({
    workflowApi: {
        list: vi.fn(async (page: number) => ({
            data: [{ id: `w${page}`, name: `Flow ${page}` }],
            meta: { last_page: 2 },
        })),
    },
}));

afterEach(cleanup);

const change = (label: string, value: string) =>
    fireEvent.change(screen.getByLabelText(label, { exact: false }), {
        target: { value },
    });

it("chooses a workflow by name, on any page", async () => {
    const onChange = vi.fn();
    render(<WorkflowPicker organizationId="org" value="" onChange={onChange} />);

    await screen.findByText("Flow 1");
    change("Source workflow", "w1");
    expect(onChange.mock.lastCall![0].name).toBe("Flow 1");

    fireEvent.click(screen.getByText("Next"));
    expect(onChange).toHaveBeenLastCalledWith(null);
    await screen.findByText("Flow 2");
    expect(workflowApi.list).toHaveBeenLastCalledWith(2, "org");
});

function Recipient({ own }: { own: { id: string; name: string }[] }) {
    const [value, setValue] = useState("");

    return (
        <>
            <RecipientPicker organizations={own} value={value} onChange={setValue} />
            <output>{value}</output>
        </>
    );
}

it("offers the user's organizations, or takes the ID of another", () => {
    render(<Recipient own={[{ id: "o2", name: "Agency" }]} />);
    const chosen = () => screen.getByRole("status").textContent;

    expect(screen.queryByLabelText("Organization ID", { exact: false })).toBeNull();
    change("Share with", "o2");
    expect(chosen()).toBe("o2");

    change("Share with", "another");
    expect(chosen()).toBe("");
    change("Organization ID", " o9 ");
    expect(chosen()).toBe("o9");
    cleanup();

    render(<Recipient own={[]} />);
    expect(screen.queryByLabelText("Share with")).toBeNull();
    change("Organization ID", "o9");
    expect(chosen()).toBe("o9");
});

it("keeps showing an ID that was typed before", () => {
    render(
        <RecipientPicker
            organizations={[{ id: "o2", name: "Agency" }]}
            value="o9"
            onChange={vi.fn()}
        />,
    );

    expect(screen.getByDisplayValue("o9")).toBeTruthy();
});
