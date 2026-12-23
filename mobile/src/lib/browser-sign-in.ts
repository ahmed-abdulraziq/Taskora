import {
    CryptoDigestAlgorithm,
    CryptoEncoding,
    digestStringAsync,
    getRandomBytes,
} from 'expo-crypto';
import { createURL } from 'expo-linking';
import { openAuthSessionAsync } from 'expo-web-browser';

const LETTERS =
    'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';

/** 64 letters leave no remainder, so each is as likely as the next. */
function secret(length: number): string {
    return [...getRandomBytes(length)]
        .map((byte) => LETTERS[byte % LETTERS.length])
        .join('');
}

export type BrowserAnswer = { code: string; verifier: string };

/**
 * Opens the server's own sign-in page, where Google, Microsoft and
 * passkeys work (T-702). It comes back with a code that is worth nothing
 * without the secret kept here. Null when the person closes the page.
 */
export async function askBrowser(
    server: string,
): Promise<BrowserAnswer | null> {
    const verifier = secret(64);
    const state = secret(32);
    const digest = await digestStringAsync(
        CryptoDigestAlgorithm.SHA256,
        verifier,
        { encoding: CryptoEncoding.BASE64 },
    );
    const challenge = digest
        .replace(/\+/g, '-')
        .replace(/\//g, '_')
        .replace(/=+$/, '');
    // taskora://signed-in, or this computer's address in Expo Go.
    const redirect = createURL('signed-in');
    const query = new URLSearchParams({ challenge, state, redirect });
    const result = await openAuthSessionAsync(
        `${server}/app/sign-in?${query.toString()}`,
        redirect,
    );

    if (result.type !== 'success') {
        return null;
    }

    const answer = new URLSearchParams(result.url.split('?')[1] ?? '');
    const code = answer.get('code');

    // An answer to a question this phone didn't ask is ignored.
    return code && answer.get('state') === state ? { code, verifier } : null;
}
