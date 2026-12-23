import { createHash } from 'node:crypto';
import { openAuthSessionAsync } from 'expo-web-browser';
import { askBrowser } from '@/lib/browser-sign-in';

jest.mock('expo-web-browser', () => ({ openAuthSessionAsync: jest.fn() }));
jest.mock('expo-linking', () => ({
    createURL: (path: string) => `taskora://${path}`,
}));
jest.mock('expo-crypto', () => {
    const crypto = jest.requireActual('node:crypto');

    return {
        CryptoDigestAlgorithm: { SHA256: 'sha256' },
        CryptoEncoding: { BASE64: 'base64' },
        getRandomBytes: (n: number) => new Uint8Array(crypto.randomBytes(n)),
        digestStringAsync: async (_: string, text: string) =>
            crypto.createHash('sha256').update(text).digest('base64'),
    };
});

const browser = openAuthSessionAsync as jest.Mock;
const asked = () => new URL(browser.mock.calls[0][0]).searchParams;

beforeEach(() => browser.mockReset());

test('brings back the code, with the secret the server was promised', async () => {
    browser.mockImplementation(async (url: string) => ({
        type: 'success',
        url: `taskora://signed-in?code=abc&state=${new URL(url).searchParams.get('state')}`,
    }));

    const answer = await askBrowser('https://taskora.example.com');

    expect(browser.mock.calls[0][0]).toMatch(
        /^https:\/\/taskora\.example\.com\/app\/sign-in\?/,
    );
    expect(asked().get('redirect')).toBe('taskora://signed-in');
    expect(answer?.code).toBe('abc');
    expect(
        createHash('sha256')
            .update(answer?.verifier ?? '')
            .digest('base64url'),
    ).toBe(asked().get('challenge'));
    // The secret itself never goes through the browser.
    expect(browser.mock.calls[0][0]).not.toContain(answer?.verifier);
});

test('nothing comes of a closed page or a stranger’s answer', async () => {
    browser.mockResolvedValue({ type: 'cancel' });
    await expect(askBrowser('https://a.example.com')).resolves.toBeNull();

    browser.mockResolvedValue({
        type: 'success',
        url: 'taskora://signed-in?code=abc&state=other',
    });
    await expect(askBrowser('https://a.example.com')).resolves.toBeNull();
});
