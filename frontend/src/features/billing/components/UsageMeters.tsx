import { Bot, CircleDollarSign, Workflow } from "lucide-react";

import type { BillingPlan, BillingUsage } from "../types";
import { formatMicros } from "../utils/billingFormat";
import UsageMeter from "./UsageMeter";

interface Props {
    plan: BillingPlan;
    usage: BillingUsage;
}

/** What was used this month, next to what the plan allows. */
export default function UsageMeters({ plan, usage }: Props) {
    return (
        <div className="grid gap-6 lg:grid-cols-3">
            <UsageMeter
                icon={Workflow}
                tone="blue"
                title="Workflow runs"
                used={usage.execution_count}
                limit={plan.execution_limit}
            />

            <UsageMeter
                icon={Bot}
                tone="amber"
                title="AI tokens"
                used={usage.ai_tokens_used}
                reserved={usage.ai_tokens_reserved}
                limit={plan.ai_token_limit}
            />

            <UsageMeter
                icon={CircleDollarSign}
                tone="green"
                title="Estimated AI cost"
                used={usage.ai_cost_used_micros}
                reserved={usage.ai_cost_reserved_micros}
                limit={plan.ai_cost_limit_micros}
                format={formatMicros}
            />
        </div>
    );
}
