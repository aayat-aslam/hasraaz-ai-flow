import { useMemo } from 'react';

import {
    Background,
    Controls,
    ReactFlow,
    ReactFlowProvider,
    type Edge,
} from '@xyflow/react';

import '@xyflow/react/dist/style.css';

import WorkflowNodeCard, {
    type CanvasNode,
} from '../../workflows/editor/components/WorkflowNodeCard';
import {
    edgeLook,
    resetNodeStyle,
} from '../../workflows/editor/utils/canvasLook';
import { NODE_REGISTRY } from '../../workflows/editor/utils/graph';

import type { PortableGraph } from '../../templates/types';

const nodeTypes = Object.fromEntries(
    Object.keys(NODE_REGISTRY).map((type) => [type, WorkflowNodeCard]),
);

interface Props {
    graph: PortableGraph;
}

/** Shows a proposed workflow as the editor would, but it can't be changed. */
export default function AssistantGraphPreview({ graph }: Props) {
    const nodes = useMemo(
        () =>
            graph.nodes.map((node) => ({
                ...node,
                style: resetNodeStyle,
            })) as CanvasNode[],
        [graph.nodes],
    );

    const edges = useMemo(
        () => graph.edges.map((edge) => edgeLook(edge)),
        [graph.edges],
    );

    return (
        <div
            role="region"
            aria-label="Workflow preview"
            className="h-96 overflow-hidden rounded-xl border border-slate-200"
        >
            <ReactFlowProvider>
                <ReactFlow<CanvasNode, Edge>
                    className="logo-tint workflow-canvas"
                    nodes={nodes}
                    edges={edges}
                    nodeTypes={nodeTypes}
                    nodesDraggable={false}
                    nodesConnectable={false}
                    elementsSelectable={false}
                    // The page scrolls, not the preview.
                    zoomOnScroll={false}
                    preventScrolling={false}
                    fitView
                    fitViewOptions={{ maxZoom: 1 }}
                    minZoom={0.1}
                >
                    <Background />
                    <Controls showInteractive={false} />
                </ReactFlow>
            </ReactFlowProvider>
        </div>
    );
}
