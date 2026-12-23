import type { Locale } from './types';

/** What every request carries. The session keeps it up to date. */
export const connection: {
    server: string;
    token: string | null;
    company: string | null;
    locale: Locale;
    onSignedOut: () => void;
} = {
    server: '',
    token: null,
    company: null,
    locale: 'ar',
    onSignedOut: () => {},
};

/** Seconds before giving up on a server that doesn't answer. */
const TIMEOUT = 20;
const UPLOAD_TIMEOUT = 120;

export class ApiError extends Error {
    constructor(
        /** 0 when the server could not be reached. */
        readonly status: number,
        message: string,
        /** What's wrong with each field, for a 422. */
        readonly errors: Record<string, string[]> = {},
    ) {
        super(message);
    }

    /** The first complaint about a field, if there is one. */
    field(name: string): string | undefined {
        return this.errors[name]?.[0];
    }
}

type Options = {
    method?: 'GET' | 'POST' | 'PATCH' | 'PUT' | 'DELETE';
    body?: Record<string, unknown> | FormData;
    /** Ask a server other than the current one (when changing it). */
    server?: string;
};

export async function api<T>(
    path: string,
    { method = 'GET', body, server }: Options = {},
): Promise<T> {
    const { token, company, locale } = connection;
    const form = body instanceof FormData;
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'Accept-Language': locale,
    };

    // The token goes to the server it came from, and nowhere else.
    if (token && !server) {
        headers.Authorization = `Bearer ${token}`;

        if (company) {
            headers['X-Company'] = company;
        }
    }

    if (body && !form) {
        headers['Content-Type'] = 'application/json';
    }

    const abort = new AbortController();
    const timer = setTimeout(
        () => abort.abort(),
        (form ? UPLOAD_TIMEOUT : TIMEOUT) * 1000,
    );

    let response: Response;

    try {
        response = await fetch(
            `${server ?? connection.server}/api/v1/${path}`,
            {
                method,
                headers,
                body: form ? body : body ? JSON.stringify(body) : undefined,
                signal: abort.signal,
            },
        );
    } catch {
        throw new ApiError(0, '');
    } finally {
        clearTimeout(timer);
    }

    if (response.status === 204) {
        return undefined as T;
    }

    const answer = await response.json().catch(() => null);

    if (!response.ok) {
        // The token ran out, or the device was signed out from the web.
        if (response.status === 401 && token && token === connection.token) {
            connection.onSignedOut();
        }

        throw new ApiError(
            response.status,
            typeof answer?.message === 'string' ? answer.message : '',
            answer?.errors ?? {},
        );
    }

    if (answer === null) {
        // Something answered, but it isn't Taskora.
        throw new ApiError(0, '');
    }

    return answer as T;
}
