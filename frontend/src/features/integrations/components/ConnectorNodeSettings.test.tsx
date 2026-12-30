import {
    cleanup,
    fireEvent,
    render,
    screen,
} from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

import { integrationApi } from "../../../api/integrationApi";
import type { IntegrationConnection } from "../types/integration";
import ConnectorNodeSettings from "./ConnectorNodeSettings";

vi.mock("../../../api/integrationApi", () => ({
    integrationApi: { catalog: vi.fn(), connections: vi.fn() },
}));

const connection = (
    id: string,
    changes: Partial<IntegrationConnection> = {}
): IntegrationConnection => ({
    id,
    provider: "slack",
    name: `Connection ${id}`,
    status: "active",
    scopes: [],
    expires_at: null,
    created_at: "",
    ...changes,
});

beforeEach(() => {
    vi.mocked(integrationApi.catalog).mockResolvedValue({
        providers: [
            { id: "slack", name: "Slack", auth: "oauth", available: true },
            { id: "discord", name: "Discord", auth: "webhook", available: true },
        ],
        actions: [
            { id: "slack.send_message", provider: "slack", label: "Send channel message", example: { channel_id: "C1" } },
            { id: "discord.send_message", provider: "discord", label: "Send Discord message", example: {} },
        ],
    });
    vi.mocked(integrationApi.connections).mockResolvedValue([
        connection("a"),
        connection("b", { status: "disconnected" }),
        connection("c", { provider: "discord" }),
    ]);
});

afterEach(() => {
    cleanup();
    vi.resetAllMocks();
});

const chosen = {
    connector_action: "slack.send_message",
    connection_id: "a",
    parameters_json: "{}",
};

const show = (data: Record<string, unknown>, readOnly = false) => {
    const update = vi.fn();

    render(
        <MemoryRouter>
            <ConnectorNodeSettings
                organizationId="workflow-org"
                readOnly={readOnly}
                data={data}
                update={update}
            />
        </MemoryRouter>
    );

    return update;
};

const options = (label: string) =>
    [...(screen.getByLabelText(label) as HTMLSelectElement).options].map(
        (option) => option.text
    );

const selected = (label: string) =>
    (screen.getByLabelText(label) as HTMLSelectElement).selectedOptions[0].text;

const loaded = () =>
    screen.findByRole("option", { name: "Send Discord message" });

it("offers working connections of the workflow's organization", async () => {
    const update = show(chosen);
    await loaded();

    expect(integrationApi.connections).toHaveBeenCalledWith("workflow-org");
    expect(options("Connection")).toEqual(["Select a connection", "Connection a"]);
    expect(screen.getByRole("group", { name: "Slack" })).toBeTruthy();

    fireEvent.change(screen.getByLabelText("Connector action"), {
        target: { value: "discord.send_message" },
    });
    expect(update).toHaveBeenCalledWith("connector_action", "discord.send_message");
});

it("does not warn about the connection before it is known", async () => {
    show(chosen);

    expect(selected("Connection")).toBe("Loading...");
    expect(screen.queryByText(/is unavailable/)).toBeNull();

    await loaded();
    expect(selected("Connection")).toBe("Connection a");
    expect(screen.queryByText(/is unavailable/)).toBeNull();
});

it("does not blame the connection when loading fails", async () => {
    vi.mocked(integrationApi.connections).mockRejectedValue(new Error());
    show(chosen);

    await screen.findByRole("alert");
    expect(selected("Connection")).toBe("Could not be loaded");
    expect(screen.queryByText(/is unavailable/)).toBeNull();
});

it.each(["b", "c", "gone"])(
    "warns about connection %s, which can't be used",
    async (id) => {
        show({ ...chosen, connection_id: id });
        await loaded();

        expect(screen.getByText(/is unavailable/)).toBeTruthy();
        expect(selected("Connection")).toContain("(unavailable)");
    }
);

it.each([
    ["slack.send_message", '"text"'],
    ["discord.send_message", '"text"'],
    ["teams.send_message", '"text"'],
    ["gmail.send_email", '"text"'],
    ["telegram.send_message", '"text"'],
    ["whatsapp.send_message", '"text"'],
    ["whatsapp.send_template", '"values"'],
    ["facebook.create_post", '"link"'],
    ["instagram.create_post", '"image_url"'],
    ["x.create_post", '"text"'],
    ["linkedin.create_post", '"text"'],
    ["twilio.send_sms", '"text"'],
    ["google_drive.create_file", '"title"'],
    ["google_calendar.create_event", '"start"'],
    ["notion.create_page", '"title"'],
    ["jira.create_issue", '"title"'],
    ["github.create_issue", '"title"'],
    ["trello.create_card", '"title"'],
    ["airtable.create_record", '"fields"'],
    ["hubspot.create_contact", '"email"'],
    ["figma.create_comment", '"text"'],
    ["canva.create_design", '"title"'],
    ["autocad.convert_to_pdf", '"result_url"'],
    ["autocad.get_conversion", '"id"'],
    ["salesforce.create_lead", '"lastname"'],
    ["zendesk.create_ticket", '"title"'],
    ["zoho_cliq.send_message", '"text"'],
    ["zoho_projects.create_task", '"title"'],
    ["powerbi.add_rows", '"rows"'],
    ["quickbooks.create_customer", '"name"'],
    ["quickbooks.create_invoice", '"customer_id"'],
    ["tally.create_ledger", '"name"'],
    ["tally.create_voucher", '"debit_ledger"'],
    ["google_sheets.append_rows", '"rows"'],
])("says that %s reads %s from its input", (action, field) => {
    show({ ...chosen, connector_action: action });

    const id = screen
        .getByLabelText("Connector action")
        .getAttribute("aria-describedby");

    expect(document.getElementById(id!)?.textContent).toContain(field);
});

it.each(["", "google_sheets.get_values", "sap.list_records", "powerbi.refresh_dataset", "http.request"])(
    "shows no input hint for action '%s'",
    (action) => {
        show({ ...chosen, connector_action: action });

        expect(screen.queryByText(/of its input/)).toBeNull();
    }
);

it("inserts example parameters", async () => {
    const update = show(chosen);
    await loaded();

    fireEvent.click(
        screen.getByRole("button", { name: "Insert example parameters" })
    );
    expect(update).toHaveBeenCalledWith(
        "parameters_json",
        '{\n  "channel_id": "C1"\n}'
    );
});

it("can't be edited by viewers", async () => {
    show(chosen, true);
    await loaded();

    for (const field of [
        ...screen.getAllByRole("combobox"),
        screen.getByRole("textbox"),
        screen.getByRole("button"),
    ]) {
        expect(field.matches(":disabled")).toBe(true);
    }
});
