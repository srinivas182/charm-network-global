/**
 * Small JSON helpers for in-page requests (tree expansion, previews).
 * Sends Laravel's CSRF token from the XSRF-TOKEN cookie.
 */
function xsrfToken(): string {
    const match = document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='));
    return match ? decodeURIComponent(match.split('=')[1]) : '';
}

export class HttpError extends Error {
    constructor(
        public status: number,
        public errors: Record<string, string[]> = {},
        message = 'Request failed',
    ) {
        super(message);
    }
}

async function request<T>(method: string, url: string, body?: unknown): Promise<T> {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
            ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });

    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
        throw new HttpError(response.status, data.errors ?? {}, data.message ?? 'Request failed');
    }

    return data as T;
}

export const getJson = <T>(url: string) => request<T>('GET', url);
export const postJson = <T>(url: string, body: unknown = {}) => request<T>('POST', url, body);
export const putJson = <T>(url: string, body: unknown = {}) => request<T>('PUT', url, body);

/** First validation message for a field, if any. */
export function firstError(error: unknown, field: string): string | undefined {
    return error instanceof HttpError ? error.errors[field]?.[0] : undefined;
}
