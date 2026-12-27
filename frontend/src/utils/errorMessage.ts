import { isAxiosError } from "axios";

// Statuses whose message is written for the user: no permission, conflict and
// failed validation. Others, such as 404, can expose internal details.
const READABLE_STATUSES = [403, 409, 422];

export function errorMessage(error: unknown, fallback: string): string {
    if (isAxiosError<{ message?: string }>(error)) {
        if (READABLE_STATUSES.includes(error.response?.status ?? 0)) {
            return error.response?.data?.message || fallback;
        }
    }

    return fallback;
}
