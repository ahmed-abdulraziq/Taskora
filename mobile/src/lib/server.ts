/** The server the app opens with, unless the person picked another. */
export const DEFAULT_SERVER = normalizeServer(
    process.env.EXPO_PUBLIC_SERVER_URL ?? '',
);

/**
 * A typed address as the start of every request: "taskora.app/ " becomes
 * "https://taskora.app". Addresses on the local network, which have no
 * certificate, get http.
 */
export function normalizeServer(input: string): string {
    const text = input.trim().replace(/\/+$/, '');

    if (text === '') {
        return '';
    }

    if (/^https?:\/\//i.test(text)) {
        return text;
    }

    return `${isLocal(text) ? 'http' : 'https'}://${text}`;
}

function isLocal(address: string): boolean {
    const host = address.split(/[:/]/)[0] ?? '';

    return (
        host === 'localhost' ||
        /\.(test|local)$/i.test(host) ||
        /^(127|10)\.\d+\.\d+\.\d+$/.test(host) ||
        /^192\.168\.\d+\.\d+$/.test(host) ||
        /^172\.(1[6-9]|2\d|3[01])\.\d+\.\d+$/.test(host)
    );
}
