import {
    ArrowDownToLine,
    Braces,
    BrainCircuit,
    Clock,
    Funnel,
    GitBranch,
    Globe,
    Merge,
    Plug,
    Repeat,
    Split,
    Zap,
} from "lucide-react";

export const nodeIcons = {
    trigger: Zap,
    ai: BrainCircuit,
    condition: GitBranch,
    http: Globe,
    transform: Braces,
    output: ArrowDownToLine,
    switch: Split,
    loop: Repeat,
    merge: Merge,
    filter: Funnel,
    delay: Clock,
    connector: Plug,
};
