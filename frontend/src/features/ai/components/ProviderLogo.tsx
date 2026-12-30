import awsDark from "../../../assets/providers/aws-dark.svg";
import aws from "../../../assets/providers/aws.svg";
import claude from "../../../assets/providers/claude.svg";
import deepseek from "../../../assets/providers/deepseek.svg";
import elevenlabs from "../../../assets/providers/elevenlabs.svg";
import gemini from "../../../assets/providers/gemini.svg";
import meta from "../../../assets/providers/meta.svg";
import microsoft from "../../../assets/providers/microsoft.svg";
import mistral from "../../../assets/providers/mistral.svg";
import nvidia from "../../../assets/providers/nvidia.svg";
import openai from "../../../assets/providers/openai.svg";
import perplexity from "../../../assets/providers/perplexity.svg";
import together from "../../../assets/providers/together.svg";
import type { AiProvider } from "../types/ai";

// From @lobehub/icons-static-svg (MIT). The logos are the providers' trademarks.
const logos: Record<AiProvider, string> = {
    openai,
    anthropic: claude,
    gemini,
    deepseek,
    perplexity,
    elevenlabs,
    mistral,
    nvidia,
    meta,
    microsoft,
    aws,
    together,
};

interface Props {
    provider: AiProvider;
    className?: string;
}

/** Always shown beside the provider's name, so it has no text of its own. */
export default function ProviderLogo({ provider, className = "size-5" }: Props) {
    const image = (src: string, theme: string) => (
        <img
            src={src}
            alt=""
            className={`shrink-0 ${theme} ${className}`}
        />
    );

    // Its dark letters need to be light, but its arrow stays orange.
    if (provider === "aws") {
        return (
            <>
                {image(aws, "dark:hidden")}
                {image(awsDark, "hidden dark:block")}
            </>
        );
    }

    const black = provider === "openai" || provider === "elevenlabs";

    return image(logos[provider], black ? "dark:invert" : "");
}
