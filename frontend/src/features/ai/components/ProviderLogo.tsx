import claude from "../../../assets/providers/claude.svg";
import gemini from "../../../assets/providers/gemini.svg";
import openai from "../../../assets/providers/openai.svg";
import type { AiProvider } from "../types/ai";

// From @lobehub/icons-static-svg (MIT). The logos are the providers' trademarks.
const logos: Record<AiProvider, string> = {
    openai,
    anthropic: claude,
    gemini,
};

interface Props {
    provider: AiProvider;
    className?: string;
}

/** Always shown beside the provider's name, so it has no text of its own. */
export default function ProviderLogo({ provider, className = "size-5" }: Props) {
    return (
        <img
            src={logos[provider]}
            alt=""
            className={`shrink-0 ${
                // This one is black.
                provider === "openai" ? "dark:invert" : ""
            } ${className}`}
        />
    );
}
