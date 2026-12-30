import type {
    WorkflowDefinition,
    WorkflowNode,
    WorkflowNodeType,
    WorkflowEdge,
} from "../../types/workflow";
import { AUTOMATION_NODES } from './automationNodes';
import { parseSwitchCases, sourceHandles } from "./nodeHandles";
import { uuid } from "../../../../utils/network";

export const NODE_REGISTRY = {
    trigger: {
        label: "Trigger",
        description: "Start a workflow",
        color: "#27690f",
        defaults: { mode: "manual" },
    },

    ai: {
        label: "AI Model",
        description: "Generate text or structured data",
        color: "#162ec7",
        defaults: {
            provider: "openai",
            credential_id: "",
            model: "",
            prompt: "",
            response_format: "text",
            schema_fields: "",
            voice_id: "",
        },
    },

    condition: {
        label: "Condition",
        description: "True or false branch",
        color: "#f4b64c",
        defaults: {
            field: '$',
            operator: 'equals',
            value: '',
            value_json: '',
            rules_mode: 'all',
            rules_json: '',
        },
    },

    transform: {
        label: "Transform",
        description: "Transform workflow data",
        color: "#10229a",
        defaults: {
            expression: "",
        },
    },

    output: {
        label: "Output",
        description: "Return workflow results",
        color: "#64748b",
        defaults: {},
    },
    ...AUTOMATION_NODES,

    connector: {
        label: "Integration",
        description: "Execute a connected application action",
        color: "#0284c7",
        defaults: {
            connector_action: "",
            connection_id: "",
            parameters_json: "{}",
        },
    },

    subworkflow: {
        label: "Sub-workflow",
        description: "Reuse a published workflow version",
        color: "#0f766e",
        defaults: {
            workflow_version_id: "",
        },
    },
};

// The API rejects anything larger.
export const MAX_NODES = 200;
export const MAX_EDGES = 500;

const GRID = 16;
const NODE_SIZE = { width: 210, height: 72 };

// Conditions and switches also list their branches.
const TALL: Partial<Record<WorkflowNodeType, number>> = {
    condition: 176,
    switch: 240,
};

/** The room a node usually takes. */
export function nodeSize(type: WorkflowNodeType) {
    return {
        width: NODE_SIZE.width,
        height: TALL[type] ?? 128,
    };
}

/**
 * Find a place near the given centre for a new node. Nodes added one after
 * another form short diagonal rows, so each stays visible.
 */
export function freePosition(
    graph: WorkflowDefinition,
    center: { x: number; y: number }
): { x: number; y: number } {
    const snap = (value: number) => Math.round(value / GRID) * GRID;
    const perRow = 6;
    const rows = 8;

    let position = { x: 0, y: 0 };

    for (let index = 0; index < perRow * rows; index++) {
        const step = (index % perRow) - perRow / 2;
        const row = Math.floor(index / perRow);

        position = {
            x: snap(center.x - NODE_SIZE.width / 2 + step * 32 + row * 32),
            y: snap(center.y - NODE_SIZE.height / 2 + step * 32),
        };

        const { x, y } = position;

        const taken = graph.nodes.some(
            (node) =>
                Math.abs(node.position.x - x) < GRID &&
                Math.abs(node.position.y - y) < GRID
        );

        if (!taken) break;
    }

    return position;
}

export function createNode(
    type: WorkflowNodeType,
    position: { x: number; y: number }
): WorkflowNode {
    const item = NODE_REGISTRY[type];

    return {
        id: uuid(),
        type,
        position,
        data: {
            label: item.label,
            ...item.defaults,
        },
    };
}

export function hasCycle(
    graph: WorkflowDefinition
): boolean {
    const degrees = new Map(
        graph.nodes.map((node) => [node.id, 0])
    );

    const adjacency = new Map(
        graph.nodes.map((node) => [
            node.id,
            [] as string[],
        ])
    );

    for (const edge of graph.edges) {
        if (
            !degrees.has(edge.target) ||
            !adjacency.has(edge.source)
        ) {
            continue;
        }

        degrees.set(
            edge.target,
            (degrees.get(edge.target) ?? 0) + 1
        );

        adjacency.get(edge.source)?.push(edge.target);
    }

    const queue = [...degrees]
        .filter(([, count]) => count === 0)
        .map(([id]) => id);

    let visited = 0;

    while (queue.length) {
        const id = queue.shift()!;

        visited++;

        for (const target of adjacency.get(id) ?? []) {
            const degree = (degrees.get(target) ?? 0) - 1;

            degrees.set(target, degree);

            if (degree === 0) {
                queue.push(target);
            }
        }
    }

    return visited !== graph.nodes.length;
}

export function canConnect(
    graph: WorkflowDefinition,
    edge: Omit<WorkflowEdge, "id">
): boolean {
    const source = graph.nodes.find(
        (node) => node.id === edge.source
    );

    const target = graph.nodes.find(
        (node) => node.id === edge.target
    );

    if (!source || !target || source.id === target.id) {
        return false;
    }

    if (
        source.type === "output" ||
        target.type === "trigger"
    ) {
        return false;
    }

    const allowedHandles = sourceHandles(source.type, source.data);

    if (!allowedHandles.includes(edge.sourceHandle ?? "out")) {
        return false;
    }

    if (
        graph.edges.some(
            (existing) =>
                existing.source === edge.source &&
                existing.target === edge.target &&
                (existing.sourceHandle ?? "out") ===
                (edge.sourceHandle ?? "out") &&
                (existing.targetHandle ?? "in") ===
                (edge.targetHandle ?? "in")
        )
    ) {
        return false;
    }

    return !hasCycle({
        ...graph,
        edges: [
            ...graph.edges,
            { ...edge, id: "candidate" },
        ],
    });
}

export function removeNode(
    graph: WorkflowDefinition,
    id: string
): WorkflowDefinition {
    return {
        ...graph,

        nodes: graph.nodes.filter(
            (node) => node.id !== id
        ),

        edges: graph.edges.filter(
            (edge) =>
                edge.source !== id &&
                edge.target !== id
        ),
    };
}

/** The case IDs of a switch. Empty while its cases are not valid. */
export function switchCaseIds(data: Record<string, unknown>): string[] {
    return parseSwitchCases(data.cases_json).map(({ id }) => id);
}

/**
 * Change a node's settings. When a switch case gets another ID, its
 * connection moves along. Connections of removed cases are removed too, as
 * they would stop the workflow from being published.
 *
 * previousIds are the case IDs from before the edit.
 */
export function updateNodeData(
    graph: WorkflowDefinition,
    id: string,
    data: Record<string, unknown>,
    previousIds: string[] = []
): WorkflowDefinition {
    const nodes = graph.nodes.map((node) =>
        node.id === id ? { ...node, data } : node
    );

    const isSwitch = nodes.some(
        (node) => node.id === id && node.type === "switch"
    );

    const ids = isSwitch ? switchCaseIds(data) : [];

    // Half-typed cases say nothing about which ones will stay.
    if (!ids.length) return { ...graph, nodes };

    const renamed = new Map<string, string>();

    if (ids.length === previousIds.length) {
        ids.forEach((next, index) => {
            const previous = previousIds[index];

            if (!previousIds.includes(next) && !ids.includes(previous)) {
                renamed.set(`case-${previous}`, `case-${next}`);
            }
        });
    }

    const handles = sourceHandles("switch", data);

    return {
        ...graph,
        nodes,
        edges: graph.edges.flatMap((edge) => {
            if (edge.source !== id) return [edge];

            const handle = edge.sourceHandle ?? "out";
            const sourceHandle = renamed.get(handle) ?? handle;

            if (!handles.includes(sourceHandle)) return [];

            return [
                sourceHandle === handle ? edge : { ...edge, sourceHandle },
            ];
        }),
    };
}

const NEXT_X = 288;

/** Move a position down until the node there would not cover another one. */
function moveClear(
    graph: WorkflowDefinition,
    type: WorkflowNodeType,
    { x, y }: { x: number; y: number }
): { x: number; y: number } {
    const gap = 24;

    const covers = () =>
        graph.nodes.some(
            ({ position, type: other }) =>
                Math.abs(position.x - x) < NODE_SIZE.width &&
                y < position.y + nodeSize(other).height + gap &&
                position.y < y + nodeSize(type).height + gap
        );

    while (covers()) y += GRID;

    return { x, y };
}

/**
 * A new node to the right of another one, connected to it. Conditions and
 * switches use their first branch without a connection.
 */
export function createNextNode(
    graph: WorkflowDefinition,
    source: WorkflowNode,
    type: WorkflowNodeType
): { node: WorkflowNode; edge: WorkflowEdge } {
    const handles = sourceHandles(source.type, source.data);

    const used = graph.edges
        .filter((edge) => edge.source === source.id)
        .map((edge) => edge.sourceHandle);

    const sourceHandle =
        handles.find((handle) => !used.includes(handle)) ?? handles[0];

    const node = createNode(
        type,
        moveClear(graph, type, {
            x: source.position.x + NEXT_X,
            y: source.position.y,
        })
    );

    return {
        node,
        edge: {
            id: uuid(),
            source: source.id,
            sourceHandle,
            target: node.id,
            targetHandle: "in",
        },
    };
}

/** A copy below the original, with its settings but without connections. */
export function duplicateNode(
    graph: WorkflowDefinition,
    node: WorkflowNode
): WorkflowNode {
    const label = String(
        node.data.label || NODE_REGISTRY[node.type].label
    );

    return {
        ...node,
        id: uuid(),
        position: moveClear(graph, node.type, {
            x: node.position.x,
            y: node.position.y + GRID,
        }),
        data: {
            ...structuredClone(node.data),
            // The API allows 120 characters.
            label: `${label.slice(0, 115)} copy`,
        },
    };
}
