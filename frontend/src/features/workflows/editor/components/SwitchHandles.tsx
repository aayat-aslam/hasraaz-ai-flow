import {
    Handle,
    Position,
    useUpdateNodeInternals,
} from '@xyflow/react';

import { useEffect } from 'react';

import {
    parseSwitchCases,
} from '../utils/nodeHandles';

interface Props {
    id: string;
    casesJson: unknown;
    handleClass?: string;
}

export default function SwitchHandles({
                                          id,
                                          casesJson,
                                          handleClass,
                                      }: Props) {

    const updateNodeInternals =
        useUpdateNodeInternals();

    useEffect(() => {

        updateNodeInternals(id);

    }, [
        id,
        casesJson,
        updateNodeInternals,
    ]);

    const cases = parseSwitchCases(casesJson);

    const handles = [
        ...cases.map(item => ({
            id: `case-${item.id}`,
            label: String(item.value),
        })),
        {
            id: 'default',
            label: 'Default',
        },
    ];

    return (
        <div className="space-y-2 pt-2">
            {handles.map(handle => (

                <div
                    key={handle.id}
                    className="relative min-h-6 pr-4 text-right text-xs"
                >
                    {handle.label}

                    <Handle
                        className={handleClass}
                        id={handle.id}
                        type="source"
                        position={Position.Right}
                        style={{
                            top: '50%',
                            // The card's padding, so it sits on the edge.
                            right: -17,
                        }}
                    />
                </div>

            ))}
        </div>
    );
}