import type { FormField } from "../../workflows/utils/inputFields";

type Field = Omit<FormField, "required" | "hint">;

const TEXT: Field = { name: "text", type: "long_text" };
const TITLE: Field = { name: "title", type: "text" };
const EMAIL: Field = { name: "email", type: "email" };

const field = (name: string, type: FormField["type"] = "text"): Field => ({
    name,
    type,
});

const fields = (required: Field[], optional: Field[] = []): FormField[] => [
    ...required.map((item) => ({ ...item, required: true })),
    ...optional.map((item) => ({ ...item, required: false })),
];

/**
 * What each connector action reads from its input, as in the rules of the
 * backend's actions. An action that isn't here can read anything.
 */
export const actionInputs: Record<string, FormField[]> = {
    "google_sheets.get_values": [],
    "google_sheets.append_rows": fields([
        { ...field("rows", "list"), example: '[["Ann", 5], ["Ben", 7]]' },
    ]),
    "gmail.send_email": fields([TEXT]),
    "slack.send_message": fields([TEXT]),
    "teams.send_message": fields([TEXT]),
    "discord.send_message": fields([TEXT]),
    "telegram.send_message": fields([TEXT]),
    "whatsapp.send_message": fields([TEXT]),
    "whatsapp.send_template": fields(
        [],
        [{ ...field("values", "list"), example: '["Ann", 1042]' }]
    ),
    "facebook.create_post": fields([TEXT], [field("link", "link")]),
    "instagram.create_post": fields([field("image_url", "link")], [TEXT]),
    "x.create_post": fields([TEXT]),
    "linkedin.create_post": fields([TEXT]),
    "twilio.send_sms": fields([TEXT]),
    "google_drive.create_file": fields([TITLE, TEXT]),
    "google_calendar.create_event": fields(
        [TITLE, field("start", "datetime"), field("end", "datetime")],
        [TEXT]
    ),
    "notion.create_page": fields([TITLE], [TEXT]),
    "jira.create_issue": fields([TITLE], [TEXT]),
    "github.create_issue": fields([TITLE], [TEXT]),
    "github.get_latest_commit": [],
    "trello.create_card": fields([TITLE], [TEXT]),
    "airtable.list_records": [],
    "airtable.create_record": fields([
        { ...field("fields", "object"), example: '{"Name": "Ann", "Amount": 5}' },
    ]),
    "hubspot.create_contact": fields(
        [EMAIL],
        ["firstname", "lastname", "phone", "company"].map((name) => field(name))
    ),
    "figma.create_comment": fields([TEXT]),
    "canva.create_design": fields([TITLE]),
    "autocad.convert_to_pdf": fields([
        field("drawing_url", "link"),
        field("result_url", "link"),
    ]),
    "autocad.get_conversion": fields([field("id")]),
    "salesforce.create_lead": fields(
        [field("lastname"), field("company")],
        [field("firstname"), EMAIL, field("phone"), TEXT]
    ),
    "zendesk.create_ticket": fields([TITLE, TEXT], [EMAIL, field("name")]),
    "zoho_cliq.send_message": fields([TEXT]),
    "zoho_projects.create_task": fields([TITLE], [TEXT]),
    "powerbi.add_rows": fields([
        { ...field("rows", "list"), example: '[{"Name": "Ann", "Amount": 5}]' },
    ]),
    "powerbi.refresh_dataset": [],
    "quickbooks.create_customer": fields(
        [field("name")],
        [EMAIL, field("phone")]
    ),
    "quickbooks.create_invoice": fields(
        [field("customer_id"), field("amount", "number")],
        [TEXT]
    ),
    "sap.list_records": [],
    "tally.create_ledger": fields([field("name")], [EMAIL]),
    "tally.create_voucher": fields(
        [
            field("date", "date"),
            field("debit_ledger"),
            field("credit_ledger"),
            field("amount", "number"),
        ],
        [TEXT]
    ),
};
