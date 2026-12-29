import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

type Channel = {
    name: string;
};

type AuthData = {
    auth: string;
    channel_data?: string;
    shared_secret?: string;
};

type AuthCallback = (error: Error | null, data: AuthData | null) => void;

const AUTH_URL = '/broadcasting/auth';
const XSRF_COOKIE = 'XSRF-TOKEN=';
const JSON_TYPE = 'application/json';

let instance: Echo<'reverb'> | null | undefined;

function xsrfToken(): string {
    const cookie = document.cookie
        .split('; ')
        .find((part) => part.startsWith(XSRF_COOKIE));

    return cookie ? decodeURIComponent(cookie.slice(XSRF_COOKIE.length)) : '';
}

/**
 * The live updates connection (Laravel Reverb), or null when the app was
 * built without VITE_REVERB_APP_KEY: then chat still works, and pages
 * refresh when the person acts instead of live.
 */
export function liveUpdates(): Echo<'reverb'> | null {
    if (instance !== undefined) {
        return instance;
    }

    const key = import.meta.env.VITE_REVERB_APP_KEY as string | undefined;

    if (!key || typeof window === 'undefined') {
        instance = null;

        return instance;
    }

    const scheme =
        (import.meta.env.VITE_REVERB_SCHEME as string | undefined) ?? 'https';
    const port = Number(import.meta.env.VITE_REVERB_PORT ?? 0) || undefined;

    (window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher;

    instance = new Echo({
        broadcaster: 'reverb',
        key,
        wsHost:
            (import.meta.env.VITE_REVERB_HOST as string | undefined) ??
            window.location.hostname,
        wsPort: port ?? 80,
        wssPort: port ?? 443,
        forceTLS: scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        // Signs each channel with the session, reading the XSRF cookie at
        // the time, so it keeps working after the token rotates.
        authorizer: (channel: Channel) => ({
            authorize: (socketId: string, callback: AuthCallback) => {
                fetch(AUTH_URL, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: JSON_TYPE,
                        'Content-Type': JSON_TYPE,
                        'X-XSRF-TOKEN': xsrfToken(),
                    },
                    body: JSON.stringify({
                        socket_id: socketId,
                        channel_name: channel.name,
                    }),
                })
                    .then(async (response) => {
                        if (!response.ok) {
                            throw new Error(String(response.status));
                        }

                        callback(null, (await response.json()) as AuthData);
                    })
                    .catch((error: Error) => callback(error, null));
            },
        }),
    });

    return instance;
}
