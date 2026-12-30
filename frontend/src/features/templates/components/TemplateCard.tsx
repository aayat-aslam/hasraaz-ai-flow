import { LayoutGrid } from 'lucide-react';

import GlassCard from '../../../components/GlassCard';
import IconTile from '../../../components/IconTile';
import { PLAIN_BUTTON } from '../../../utils/depth';

import type { WorkflowTemplate } from '../types';

interface Props {
    template: WorkflowTemplate;
    onSelect: (template: WorkflowTemplate) => void;
}

export default function TemplateCard({ template, onSelect }: Props) {
    return (
        <GlassCard
            colour="var(--color-brand-blue)"
            className="flex h-full flex-col p-5"
        >
            <div className="flex items-start gap-3">
                <IconTile icon={LayoutGrid} tone="blue" size="lg" />

                <div className="min-w-0">
                    <h3 className="font-semibold break-words text-gray-900">
                        {template.name}
                    </h3>

                    <p className="mt-1 text-xs text-gray-700 capitalize">
                        {template.category} · v{template.version}
                    </p>
                </div>
            </div>

            <p className="mt-3 line-clamp-3 flex-1 text-sm break-words text-gray-700">
                {template.description || 'No description'}
            </p>

            <button
                type="button"
                aria-label={`View ${template.name}`}
                onClick={() => onSelect(template)}
                className={`mt-4 self-start rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-brand-blue hover:text-brand-blue-dark ${PLAIN_BUTTON}`}
            >
                View template
            </button>
        </GlassCard>
    );
}
