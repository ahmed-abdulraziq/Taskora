import { QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen } from '@testing-library/react-native';
import { Text } from 'react-native';
import SignIn from '@/app/sign-in';
import { api, ApiError, connection } from '@/api/client';
import { LocaleProvider } from '@/lib/locale';
import { queryClient } from '@/lib/query';
import { SessionProvider, useSession } from '@/lib/session';
import { settings, tokenStore } from '@/lib/storage';
import { AppThemeProvider } from '@/lib/theme';

jest.mock('@/api/client', () => ({
    ...jest.requireActual('@/api/client'),
    api: jest.fn(),
}));
jest.mock('expo-secure-store', () => {
    const kept = new Map<string, string>();

    return {
        getItemAsync: async (key: string) => kept.get(key) ?? null,
        setItemAsync: async (key: string, value: string) =>
            void kept.set(key, value),
        deleteItemAsync: async (key: string) => void kept.delete(key),
    };
});

const server = api as jest.Mock;
const user = { id: 4, name: 'منى', locale: 'ar', has_password: true };
const companies = [
    { id: 1, name: 'Delta', slug: 'delta' },
    { id: 2, name: 'النيل', slug: 'nile' },
];

function Screen() {
    const { status, user: who, company } = useSession();

    return status === 'in' ? (
        <Text>
            {who?.name} @ {company?.name}
        </Text>
    ) : status === 'out' ? (
        <SignIn />
    ) : (
        <Text>{status}</Text>
    );
}

const open = () =>
    render(
        <QueryClientProvider client={queryClient}>
            <AppThemeProvider>
                <LocaleProvider>
                    <SessionProvider>
                        <Screen />
                    </SessionProvider>
                </LocaleProvider>
            </AppThemeProvider>
        </QueryClientProvider>,
    );

/** Answers by path; a function decides from what was sent. */
function answers(paths: Record<string, unknown>) {
    server.mockImplementation(async (path: string, options) => {
        const answer = paths[path];
        const value = typeof answer === 'function' ? answer(options) : answer;

        if (value instanceof Error) {
            throw value;
        }

        return value;
    });
}

beforeEach(async () => {
    queryClient.clear();
    await settings.set('server', 'https://taskora.example.com');
    await settings.set('locale', 'ar');
    await settings.clear('company');
    await tokenStore.clear();
});

afterEach(() => queryClient.clear());

test('signing in asks for the two-factor code only when it is on', async () => {
    answers({
        'auth/token': ({ body }: { body: Record<string, string> }) =>
            body.code === '123456'
                ? { token: 'secret', user }
                : new ApiError(422, '', { code: ['مطلوب'] }),
        me: { data: user },
        companies: { data: companies },
    });
    await open();

    await fireEvent.changeText(
        await screen.findByLabelText('البريد الإلكتروني'),
        ' member@example.com ',
    );
    await fireEvent.changeText(
        screen.getByLabelText('كلمة المرور'),
        'password',
    );
    await fireEvent.press(screen.getByRole('button', { name: 'تسجيل الدخول' }));

    await fireEvent.changeText(
        await screen.findByLabelText('كود التحقق'),
        '123456',
    );
    await fireEvent.press(screen.getByRole('button', { name: 'تسجيل الدخول' }));

    expect(await screen.findByText('منى @ Delta')).toBeTruthy();
    expect(await tokenStore.get()).toBe('secret');
    expect(connection).toMatchObject({ token: 'secret', company: 'delta' });
});

test('opening again goes back to the company last used', async () => {
    await tokenStore.set('secret');
    await settings.set('company', 'nile');
    answers({ me: { data: user }, companies: { data: companies } });
    await open();

    expect(await screen.findByText('منى @ النيل')).toBeTruthy();
});

test('no signal keeps the session', async () => {
    await tokenStore.set('secret');
    answers({ me: new ApiError(0, ''), companies: new ApiError(0, '') });
    await open();

    expect(await screen.findByText('offline')).toBeTruthy();
    expect(await tokenStore.get()).toBe('secret');
});
