export interface SwitchCase {
    id: string;
    value: string | number | boolean | null;
}

export function parseSwitchCases(
    raw: unknown
): SwitchCase[] {

    if (typeof raw !== 'string') {
        return [];
    }

    try {

        const parsed: unknown = JSON.parse(raw);

        if (!Array.isArray(parsed)) {
            return [];
        }

        const used = new Set<string>();

        const result: SwitchCase[] = [];

        for (const item of parsed) {

            if (
                !item
                || typeof item !== 'object'
                || typeof item.id !== 'string'
                || !/^[a-zA-Z0-9_-]{1,32}$/.test(item.id)
                || used.has(item.id)
            ) {
                return [];
            }

            if (
                item.value !== null
                && !['string', 'number', 'boolean'].includes(
                    typeof item.value
                )
            ) {
                return [];
            }

            used.add(item.id);

            result.push({
                id: item.id,
                value: item.value,
            });
        }

        return result.length <= 8
            ? result
            : [];

    } catch {
        return [];
    }
}

export function sourceHandles(
    type: string,
    data: Record<string, unknown>
): string[] {

    if (type === 'output') {
        return [];
    }

    if (type === 'condition') {
        return ['true', 'false'];
    }

    if (type === 'switch') {

        return [
            ...parseSwitchCases(data.cases_json)
                .map(item => `case-${item.id}`),
            'default',
        ];
    }

    return ['out'];
}