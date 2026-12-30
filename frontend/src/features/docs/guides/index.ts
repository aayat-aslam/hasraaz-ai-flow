import type { Guide } from "../types";
import { aiProviders } from "./aiProviders";
import { assistant } from "./assistant";
import { dataMapping } from "./dataMapping";
import { firstWorkflow } from "./firstWorkflow";
import { gettingStarted } from "./gettingStarted";
import { integrations } from "./integrations";
import { monitoring } from "./monitoring";
import { nodeGuides } from "./nodeGuides";
import { nodes } from "./nodes";
import { roles } from "./roles";
import { templates } from "./templates";
import { triggers } from "./triggers";
import { workflows } from "./workflows";

/** In the order in which they are best read. */
export const guides: Guide[] = [
    gettingStarted,
    firstWorkflow,
    workflows,
    nodes,
    ...nodeGuides,
    dataMapping,
    triggers,
    aiProviders,
    integrations,
    templates,
    assistant,
    monitoring,
    roles,
];
