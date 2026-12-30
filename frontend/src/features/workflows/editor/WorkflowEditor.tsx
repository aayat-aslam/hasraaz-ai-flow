import {
    useMemo,
    useRef,
    useState,
    type DragEvent,
} from "react";

import {
    ReactFlow,
    ReactFlowProvider,
    Background,
    Controls,
    MiniMap,
    NodeToolbar,
    useReactFlow,
    type Connection,
    type EdgeChangeset,
    type NodeChangeset,
    type Edge,
} from "@xyflow/react";

import "@xyflow/react/dist/style.css";

import WorkflowNodeCard, {
    type CanvasNode,
} from "./components/WorkflowNodeCard";

import EditorToolbar, {
    type Panel,
} from "./components/EditorToolbar";

import EditorAlert from "./components/EditorAlert";

import NodeActions from "./components/NodeActions";

import NodeLibrary from "./components/NodeLibrary";

import NodeConfiguration from "./components/NodeConfiguration";

// @ts-ignore
import {
    createNextNode,
    createNode,
    canConnect,
    duplicateNode,
    freePosition,
    removeNode,
    MAX_EDGES,
    MAX_NODES,
    NODE_REGISTRY,
    nodeSize,
    switchCaseIds,
    updateNodeData,
} from "./utils/graph";

import { useEditorShortcuts } from "./hooks/useEditorShortcuts";
import { useGraphHistory } from "./hooks/useGraphHistory";
import { useWorkflowAutosave } from "./hooks/useWorkflowAutosave";

import type {
    Workflow,
    WorkflowEdge,
    WorkflowNode,
    WorkflowNodeType,
} from "../types/workflow";
import { uuid } from "../../../utils/network";

const nodeTypes = {
    trigger: WorkflowNodeCard,
    ai: WorkflowNodeCard,
    condition: WorkflowNodeCard,
    http: WorkflowNodeCard,
    transform: WorkflowNodeCard,
    output: WorkflowNodeCard,
    switch: WorkflowNodeCard,
    loop: WorkflowNodeCard,
    merge: WorkflowNodeCard,
    filter: WorkflowNodeCard,
    delay: WorkflowNodeCard,
    connector: WorkflowNodeCard,
    subworkflow: WorkflowNodeCard,
};

// React Flow styles its built-in "output" type, which would draw a second box
// around our card.
const resetNodeStyle = {
    width: "auto",
    padding: 0,
    border: "none",
    background: "transparent",
    boxShadow: "none",
    textAlign: "left",
} as const;

interface Props {
    workflow: Workflow;
}

function Editor({ workflow }: Props) {
    const { flowToScreenPosition, getZoom, screenToFlowPosition, setCenter } =
        useReactFlow<CanvasNode, Edge>();

    const {
        graph,
        dragging,
        canUndo,
        canRedo,
        commit,
        startDrag,
        move,
        endDrag,
        undo,
        redo,
    } = useGraphHistory(workflow.draft_definition);

    const canvas = useRef<HTMLDivElement>(null);

    const [selectedId, setSelectedId] =
        useState<string | null>(null);

    const [selectedEdge, setSelectedEdge] =
        useState<string | null>(null);

    const [sizes, setSizes] = useState<
        Record<string, { width: number; height: number }>
    >({});

    // The side panel that is open on small screens.
    const [panel, setPanel] = useState<Panel | null>(null);

    const [notice, setNotice] = useState("");

    // The last valid case IDs of each switch, for while its cases are being
    // typed.
    const caseIds = useRef(new Map<string, string[]>());

    const sync = useWorkflowAutosave(
        workflow,
        graph,
        dragging
    );

    const readOnly =
        !sync.workflow.can.update ||
        sync.conflict ||
        sync.publishing;

    const selectedNode = graph.nodes.find(
        (node) => node.id === selectedId
    ) ?? null;

    const nodes = useMemo<CanvasNode[]>(
        () =>
            graph.nodes.map((node) => ({
                ...node,
                style: resetNodeStyle,
                measured: sizes[node.id],
                selected: node.id === selectedId,
            })),
        [graph.nodes, selectedId, sizes]
    );

    const edges = useMemo<Edge[]>(
        () =>
            graph.edges.map((edge) => {
                // Shows where the selected node gets and sends its data.
                const active =
                    selectedId !== null &&
                    [edge.source, edge.target].includes(selectedId);

                return {
                    ...edge,
                    selected: edge.id === selectedEdge,
                    animated: active,
                    type: "smoothstep",

                    label:
                        edge.sourceHandle === "true"
                            ? "True"
                            : edge.sourceHandle === "false"
                                ? "False"
                                : undefined,

                    style: {
                        stroke:
                            edge.sourceHandle === "true"
                                ? "var(--edge-true)"
                                : edge.sourceHandle === "false"
                                    ? "var(--edge-false)"
                                    : "var(--edge)",

                        strokeWidth: active ? 3 : 2,
                    },
                };
            }),
        [graph.edges, selectedEdge, selectedId]
    );

    function viewCenter() {
        const area = canvas.current!.getBoundingClientRect();

        return screenToFlowPosition({
            x: area.left + area.width / 2,
            y: area.top + area.height / 2,
        });
    }

    /** Move the canvas if a new node would be outside it. */
    function showNode({ position, type }: WorkflowNode) {
        const { width, height } = nodeSize(type);
        const area = canvas.current!.getBoundingClientRect();
        const start = flowToScreenPosition(position);
        const end = flowToScreenPosition({
            x: position.x + width,
            y: position.y + height,
        });

        if (
            start.x < area.left ||
            start.y < area.top ||
            end.x > area.right ||
            end.y > area.bottom
        ) {
            void setCenter(
                position.x + width / 2,
                position.y + height / 2,
                { zoom: getZoom(), duration: 300 }
            );
        }
    }

    function addNode(
        type: WorkflowNodeType,
        position?: { x: number; y: number }
    ) {
        insertNode(
            createNode(
                type,
                position ?? freePosition(graph, viewCenter())
            )
        );
    }

    function addNextNode(type: WorkflowNodeType) {
        if (!selectedNode) return;

        const { node, edge } = createNextNode(graph, selectedNode, type);

        insertNode(node, edge);
    }

    function insertNode(node: WorkflowNode, edge?: WorkflowEdge) {
        if (readOnly) return;

        if (graph.nodes.length >= MAX_NODES) {
            setNotice(`A workflow can have up to ${MAX_NODES} nodes.`);
            return;
        }

        if (edge && graph.edges.length >= MAX_EDGES) {
            setNotice(
                `A workflow can have up to ${MAX_EDGES} connections.`
            );
            return;
        }

        commit((current) => ({
            ...current,
            nodes: [...current.nodes, node],
            edges: edge ? [...current.edges, edge] : current.edges,
        }));

        showNode(node);

        setSelectedId(node.id);
        setSelectedEdge(null);
        setPanel(null);
    }

    function onDrop(event: DragEvent) {
        event.preventDefault();

        const type = event.dataTransfer.getData(
            "application/hasraaz-node"
        ) as WorkflowNodeType;

        if (!(type in NODE_REGISTRY)) {
            return;
        }

        const position = screenToFlowPosition({
            x: event.clientX,
            y: event.clientY,
        });

        addNode(type, position);
    }

    function onConnect(connection: Connection) {
        if (readOnly || !canConnect(graph, connection)) {
            return;
        }

        if (graph.edges.length >= MAX_EDGES) {
            setNotice(
                `A workflow can have up to ${MAX_EDGES} connections.`
            );
            return;
        }

        commit((current) => ({
            ...current,

            edges: [
                ...current.edges,
                {
                    ...connection,
                    id: uuid(),
                },
            ],
        }));
    }

    function onNodesChange(
        changes: NodeChangeset<CanvasNode>
    ) {
        // React Flow hides a node until its measured size is passed back.
        const measured = changes
            .getByType("dimensions")
            .flatMap(({ id, dimensions }) =>
                dimensions ? [[id, dimensions] as const] : []
            );

        if (measured.length) {
            setSizes((current) => ({
                ...current,
                ...Object.fromEntries(measured),
            }));
        }

        // Covers both mouse and keyboard selection.
        const selected = changes.getByType("select");
        const added = selected.find((change) => change.selected);

        if (added) {
            setSelectedId(added.id);
        } else if (selected.some(({ id }) => id === selectedId)) {
            setSelectedId(null);
        }

        if (readOnly) return;

        const positions = new Map(
            changes
                .getByType("position")
                .flatMap(({ id, position }) =>
                    position ? [[id, position] as const] : []
                )
        );

        if (positions.size) {
            move(positions);
        }
    }

    function onEdgesChange(changes: EdgeChangeset<Edge>) {
        const selected = changes.getByType("select");
        const added = selected.find((change) => change.selected);

        if (added) {
            setSelectedEdge(added.id);
        } else if (selected.some(({ id }) => id === selectedEdge)) {
            setSelectedEdge(null);
        }
    }

    function updateNode(
        data: Record<string, unknown>,
        field: string
    ) {
        if (readOnly || !selectedId || !selectedNode) return;

        const valid = switchCaseIds(selectedNode.data);

        if (valid.length) caseIds.current.set(selectedId, valid);

        const previousIds = caseIds.current.get(selectedId);

        const removed =
            graph.edges.length -
            updateNodeData(graph, selectedId, data, previousIds).edges.length;

        commit(
            (current) =>
                updateNodeData(current, selectedId, data, previousIds),
            `${selectedId}:${field}`
        );

        if (removed) {
            setNotice(
                removed === 1
                    ? "A connection was removed because its switch case no longer exists. Undo brings it back."
                    : `${removed} connections were removed because their switch cases no longer exist. Undo brings them back.`
            );
        }
    }

    function deleteSelectedNode() {
        if (readOnly || !selectedId) return;

        commit((current) =>
            removeNode(current, selectedId)
        );

        setSelectedId(null);
    }

    function deleteSelectedEdge() {
        if (readOnly || !selectedEdge) return;

        commit((current) => ({
            ...current,

            edges: current.edges.filter(
                (edge) => edge.id !== selectedEdge
            ),
        }));

        setSelectedEdge(null);
    }

    useEditorShortcuts({
        enabled: !readOnly && !dragging,
        canvas,
        onUndo: undo,
        onRedo: redo,
        onDelete: () => {
            deleteSelectedNode();
            deleteSelectedEdge();
        },
    });

    function exportWorkflow() {
        const blob = new Blob(
            [JSON.stringify(graph, null, 2)],
            { type: "application/json" }
        );

        const url = URL.createObjectURL(blob);

        const link = document.createElement("a");

        link.href = url;
        link.download = `workflow-${workflow.id}.json`;

        link.click();

        window.setTimeout(
            () => URL.revokeObjectURL(url),
            1000
        );
    }

    return (
        <div className="flex h-screen flex-col bg-(--canvas)">

            <EditorToolbar
                sync={sync}
                readOnly={readOnly}
                dragging={dragging}
                canUndo={canUndo}
                canRedo={canRedo}
                panel={panel}
                onTogglePanel={(next) =>
                    setPanel(panel === next ? null : next)
                }
                onUndo={undo}
                onRedo={redo}
                onExport={exportWorkflow}
            />

            <EditorAlert sync={sync} onExport={exportWorkflow} />

            {notice && (
                <div
                    role="status"
                    className="flex flex-wrap items-center gap-3 bg-brand-amber/20 p-3 text-sm text-slate-900"
                >
                    {notice}

                    <button
                        className="underline"
                        onClick={() => setNotice("")}
                    >
                        Dismiss
                    </button>
                </div>
            )}

            <div className="relative flex min-h-0 flex-1">

                {/* Left sidebar */}

                <NodeLibrary
                    open={panel === "library"}
                    readOnly={readOnly}
                    onAdd={addNode}
                />

                {/* Canvas */}

                <div
                    ref={canvas}
                    className="relative min-w-0 flex-1"
                    onDragOver={(event) => {
                        event.preventDefault();

                        event.dataTransfer.dropEffect = "copy";
                    }}
                    onDrop={onDrop}
                >

                    <ReactFlow<CanvasNode, Edge>
                        className="logo-tint workflow-canvas"
                        nodes={nodes}
                        edges={edges}
                        nodeTypes={nodeTypes}
                        onNodesChange={onNodesChange}
                        onEdgesChange={onEdgesChange}
                        onConnect={onConnect}

                        isValidConnection={(connection) =>
                            !readOnly &&
                            canConnect(graph, connection)
                        }

                        onPaneClick={() => {
                            setSelectedId(null);
                            setSelectedEdge(null);
                        }}

                        onNodeDragStart={startDrag}
                        onNodeDragStop={endDrag}

                        nodesDraggable={!readOnly}
                        nodesConnectable={!readOnly}
                        edgesReconnectable={false}
                        deleteKeyCode={null}
                        multiSelectionKeyCode={null}
                        selectionKeyCode={null}

                        fitView
                        fitViewOptions={{ maxZoom: 1 }}
                        snapToGrid
                        // Fine enough to line up any two connection points.
                        snapGrid={[1, 1]}
                    >

                        {selectedNode && !readOnly && !dragging && (
                            <NodeToolbar
                                key={selectedNode.id}
                                nodeId={selectedNode.id}
                                isVisible
                            >
                                <NodeActions
                                    type={selectedNode.type}
                                    onAddNext={addNextNode}
                                    onDuplicate={() =>
                                        insertNode(
                                            duplicateNode(graph, selectedNode)
                                        )
                                    }
                                    onDelete={deleteSelectedNode}
                                />
                            </NodeToolbar>
                        )}

                        {/* Clear, so the canvas colours show through. */}
                        <Background
                            gap={20}
                            bgColor="transparent"
                            color="var(--canvas-dots)"
                        />

                        <Controls />

                        <MiniMap
                            className="hidden lg:block"
                            pannable
                            zoomable
                            nodeColor={(node) =>
                                NODE_REGISTRY[
                                    (node.type ?? "output") as WorkflowNodeType
                                    ]?.color ?? "#64748b"
                            }
                        />

                    </ReactFlow>

                    {selectedEdge && !readOnly && (
                        <button
                            onClick={deleteSelectedEdge}
                            className="absolute right-4 top-4 rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm text-brand-red-dark"
                        >
                            Delete Connection
                        </button>
                    )}

                    {!graph.nodes.length && (
                        <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
                            <div className="rounded-xl border border-slate-200 bg-white p-6 text-center shadow-sm">

                                <h2 className="font-semibold">
                                    {readOnly
                                        ? "This workflow is empty"
                                        : "Create your workflow"}
                                </h2>

                                {!readOnly && (
                                    <>
                                        <p className="mt-2 text-sm text-gray-500">
                                            Add a node from the library.
                                        </p>

                                        <button
                                            onClick={() => addNode("trigger")}
                                            className="pointer-events-auto mt-4 rounded-lg bg-brand-blue px-4 py-2 text-white"
                                        >
                                            Add Trigger
                                        </button>
                                    </>
                                )}

                            </div>
                        </div>
                    )}

                </div>

                {/* Right sidebar */}

                <NodeConfiguration
                    organizationId={sync.workflow.organization_id}
                    workflowId={sync.workflow.id}
                    open={panel === "settings"}
                    node={selectedNode}
                    readOnly={readOnly}
                    onChange={updateNode}
                    onDelete={deleteSelectedNode}
                />

            </div>

            <footer className="border-t border-slate-200 bg-white px-5 py-3 text-xs text-gray-500">
                {graph.nodes.length} nodes ·{" "}
                {graph.edges.length} connections ·{" "}
                {sync.workflow.status}
            </footer>

        </div>
    );
}

export default function WorkflowEditor(
    props: Props
) {
    return (
        <ReactFlowProvider>
            <Editor {...props} />
        </ReactFlowProvider>
    );
}
