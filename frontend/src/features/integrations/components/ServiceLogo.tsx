import { Globe } from "lucide-react";

import airtable from "../../../assets/integrations/airtable.svg";
import autocad from "../../../assets/integrations/autocad.svg";
import canva from "../../../assets/integrations/canva.svg";
import discord from "../../../assets/integrations/discord.svg";
import facebook from "../../../assets/integrations/facebook.svg";
import figma from "../../../assets/integrations/figma.svg";
import github from "../../../assets/integrations/github.svg";
import gmail from "../../../assets/integrations/gmail.svg";
import googleCalendar from "../../../assets/integrations/google-calendar.svg";
import googleDrive from "../../../assets/integrations/google-drive.svg";
import googleSheets from "../../../assets/integrations/google-sheets.svg";
import hubspot from "../../../assets/integrations/hubspot.svg";
import instagram from "../../../assets/integrations/instagram.svg";
import jira from "../../../assets/integrations/jira.svg";
import linkedin from "../../../assets/integrations/linkedin.svg";
import notion from "../../../assets/integrations/notion.svg";
import powerBi from "../../../assets/integrations/power-bi.svg";
import quickbooks from "../../../assets/integrations/quickbooks.svg";
import salesforce from "../../../assets/integrations/salesforce.svg";
import sap from "../../../assets/integrations/sap.svg";
import slack from "../../../assets/integrations/slack.svg";
import tally from "../../../assets/integrations/tallyprime.svg";
import teams from "../../../assets/integrations/teams.svg";
import telegram from "../../../assets/integrations/telegram.svg";
import trello from "../../../assets/integrations/trello.svg";
import twilio from "../../../assets/integrations/twilio.svg";
import whatsapp from "../../../assets/integrations/whatsapp.svg";
import x from "../../../assets/integrations/x.svg";
import zendesk from "../../../assets/integrations/zendesk.svg";
import zohoCliq from "../../../assets/integrations/zoho-cliq.svg";
import zohoProjects from "../../../assets/integrations/zoho-projects.svg";
import { TILE_SHADOW } from "../../../utils/depth";
import type { IntegrationProvider } from "../types/integration";

// From gilbarbara/logos and Simple Icons (both CC0), except Zoho Cliq, Zoho
// Projects and TallyPrime, which are drawn for this app. The logos are the
// services' trademarks.
const logos: Partial<Record<IntegrationProvider, string>> = {
    google_sheets: googleSheets,
    gmail,
    google_drive: googleDrive,
    google_calendar: googleCalendar,
    slack,
    teams,
    discord,
    telegram,
    whatsapp,
    facebook,
    instagram,
    x,
    linkedin,
    twilio,
    notion,
    jira,
    github,
    airtable,
    hubspot,
    trello,
    figma,
    canva,
    autocad,
    salesforce,
    zendesk,
    zoho_cliq: zohoCliq,
    zoho_projects: zohoProjects,
    powerbi: powerBi,
    quickbooks,
    sap,
    tally,
};

// Dark themes would hide these. Black turns white, and so does dark green.
const darkLogos: Partial<Record<IntegrationProvider, string>> = {
    github: "dark:invert",
    x: "dark:invert",
    zendesk: "dark:brightness-0 dark:invert",
};

interface Props {
    provider: IntegrationProvider;
    // For a connection that no longer works.
    faded?: boolean;
    // Without the tile, for a list.
    small?: boolean;
}

/** Always shown beside the service's name, so it has no text of its own. */
export default function ServiceLogo({ provider, faded, small }: Props) {
    const look = `${small ? "size-5 shrink-0" : "size-6"} object-contain ${faded ? "opacity-50 grayscale" : ""}`;
    const logo = logos[provider];

    const picture = logo ? (
        <img
            src={logo}
            alt=""
            className={`${look} ${darkLogos[provider] ?? ""}`}
        />
    ) : (
        <Globe aria-hidden="true" className={`${look} text-brand-blue`} />
    );

    if (small) return picture;

    return (
        <span
            className="flex size-11 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white"
            style={{ boxShadow: TILE_SHADOW }}
        >
            {picture}
        </span>
    );
}
