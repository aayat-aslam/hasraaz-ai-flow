import type {
    WorkflowPackage,
} from '../types';

export const MAX_WORKFLOW_FILE_BYTES = 262_144;

export function parseWorkflowPackage(
    text: string,
): WorkflowPackage {
    if (
        new TextEncoder().encode(text).length >
        MAX_WORKFLOW_FILE_BYTES
    ) {
        throw new Error('Workflow file is too large.');
    }

    const value: unknown = JSON.parse(text);

    if (
        !value ||
        typeof value !== 'object' ||
        Array.isArray(value)
    ) {
        throw new Error('Invalid workflow package.');
    }

    const pkg = value as Partial<WorkflowPackage>;

    if (
        pkg.format !== 'hasraaz.workflow' ||
        pkg.format_version !== 1 ||
        typeof pkg.checksum !== 'string' ||
        !/^[a-f0-9]{64}$/.test(pkg.checksum) ||
        !pkg.definition ||
        !Array.isArray(pkg.definition.nodes) ||
        !Array.isArray(pkg.definition.edges)
    ) {
        throw new Error('Unsupported workflow package.');
    }

    return pkg as WorkflowPackage;
}

export async function readWorkflowFile(
    file: File,
): Promise<WorkflowPackage> {
    if (file.size > MAX_WORKFLOW_FILE_BYTES) {
        throw new Error(
            'Workflow file must not exceed 256 KiB.',
        );
    }

    return parseWorkflowPackage(
        await file.text(),
    );
}

export function downloadWorkflowPackage(
    workflowPackage: WorkflowPackage,
    name: string,
): void {
    const safeName =
        name.replace(/[^a-zA-Z0-9_-]/g, '-')
            .slice(0, 100) || 'workflow';

    const blob = new Blob(
        [JSON.stringify(workflowPackage)],
        { type: 'application/json' },
    );

    const url = URL.createObjectURL(blob);

    const anchor = document.createElement('a');

    anchor.href = url;

    anchor.download = `${safeName}.hasraaz.json`;

    document.body.appendChild(anchor);

    anchor.click();

    anchor.remove();

    window.setTimeout(
        () => URL.revokeObjectURL(url),
        1000,
    );
}