/**
 * Must accept the same paths as FieldPath::valid in the backend, which checks
 * them again on publish.
 */
export function isFieldPath(path: string): boolean {
    return (
        path === "$" ||
        /^[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*$/.test(path)
    );
}
