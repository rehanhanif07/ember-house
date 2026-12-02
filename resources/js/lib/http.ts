/** Laravel's CSRF cookie, sent back as a header on JSON requests. */
function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export class HttpError extends Error {
    constructor(
        public status: number,
        public body: unknown,
    ) {
        super(`Request failed with status ${status}`);
    }
}

export async function postJson<T>(
    url: string,
    data: unknown,
    signal?: AbortSignal,
): Promise<T> {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        credentials: 'same-origin',
        body: JSON.stringify(data),
        signal,
    });

    const body = await response.json().catch(() => null);

    if (!response.ok) {
        throw new HttpError(response.status, body);
    }

    return body as T;
}

export async function getJson<T>(
    url: string,
    signal?: AbortSignal,
): Promise<T> {
    const response = await fetch(url, {
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        signal,
    });

    const body = await response.json().catch(() => null);

    if (!response.ok) {
        throw new HttpError(response.status, body);
    }

    return body as T;
}
