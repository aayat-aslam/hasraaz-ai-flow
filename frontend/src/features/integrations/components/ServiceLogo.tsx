import { Globe } from "lucide-react";

import discord from "../../../assets/integrations/discord.svg";
import gmail from "../../../assets/integrations/gmail.svg";
import googleSheets from "../../../assets/integrations/google-sheets.svg";
import slack from "../../../assets/integrations/slack.svg";
import teams from "../../../assets/integrations/teams.svg";
import { TILE_SHADOW } from "../../../utils/depth";
import type { IntegrationProvider } from "../types/integration";

// From gilbarbara/logos and Simple Icons (both CC0). The logos are the
// services' trademarks.
const logos: Partial<Record<IntegrationProvider, string>> = {
    google_sheets: googleSheets,
    gmail,
    slack,
    teams,
    discord,
};

interface Props {
    provider: IntegrationProvider;
    // For a connection that no longer works.
    faded?: boolean;
}

/** Always shown beside the service's name, so it has no text of its own. */
export default function ServiceLogo({ provider, faded }: Props) {
    const look = `size-6 object-contain ${faded ? "opacity-50 grayscale" : ""}`;
    const logo = logos[provider];

    return (
        <span
            className="flex size-11 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white"
            style={{ boxShadow: TILE_SHADOW }}
        >
            {logo ? (
                <img src={logo} alt="" className={look} />
            ) : (
                <Globe
                    aria-hidden="true"
                    className={`${look} text-brand-blue`}
                />
            )}
        </span>
    );
}
