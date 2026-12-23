import * as Device from 'expo-device';
import {
    createContext,
    use,
    useEffect,
    useState,
    type PropsWithChildren,
} from 'react';
import { Platform } from 'react-native';
import { api, ApiError, connection } from '@/api/client';
import type { AppInfo, Company, User } from '@/api/types';
import { askBrowser } from './browser-sign-in';
import { useLocale } from './locale';
import { forgetPush } from './push';
import { persister, queryClient } from './query';
import { DEFAULT_SERVER } from './server';
import { settings, tokenStore } from './storage';

type Credentials = {
    email: string;
    password: string;
    code?: string;
    recovery_code?: string;
};

type Account = { user: User; companies: Company[] };

type SessionState = {
    /** offline: signed in, but the server can't be reached to say who. */
    status: 'loading' | 'out' | 'in' | 'offline';
    server: string;
    user: User | null;
    companies: Company[];
    company: Company | null;
    setServer: (server: string) => Promise<AppInfo>;
    signIn: (credentials: Credentials) => Promise<void>;
    /** Google, Microsoft or a passkey, on the server's own page. */
    signInWithBrowser: () => Promise<void>;
    signOut: () => Promise<void>;
    /** Drop the session without telling the server (it already knows). */
    leave: () => Promise<void>;
    switchCompany: (slug: string) => void;
    reload: () => Promise<void>;
};

const Context = createContext<SessionState | null>(null);
const ACCOUNT = ['account'];

async function loadAccount(): Promise<Account> {
    const [me, mine] = await Promise.all([
        api<{ data: User }>('me'),
        api<{ data: Company[] }>('companies'),
    ]);

    return { user: me.data, companies: mine.data };
}

export function SessionProvider({ children }: PropsWithChildren) {
    const { setLocale } = useLocale();
    const [status, setStatus] = useState<SessionState['status']>('loading');
    const [server, setServerState] = useState(DEFAULT_SERVER);
    const [account, setAccount] = useState<Account | null>(null);
    const [slug, setSlug] = useState<string | null>(null);

    const companies = account?.companies ?? [];
    const company =
        companies.find((c) => c.slug === slug) ?? companies[0] ?? null;

    const enter = (next: Account, wanted: string | null) => {
        const chosen =
            next.companies.find((c) => c.slug === wanted) ??
            next.companies[0] ??
            null;
        connection.company = chosen?.slug ?? null;
        setSlug(chosen?.slug ?? null);
        setAccount(next);
        setStatus('in');
        queryClient.setQueryData(ACCOUNT, next);
    };

    const arrive = async (path: string, proof: Record<string, string>) => {
        const answer = await api<{ token: string; user: User }>(path, {
            method: 'POST',
            body: { ...proof, device_name: deviceName() },
        });
        connection.token = answer.token;
        connection.company = null;
        await tokenStore.set(answer.token);
        setLocale(answer.user.locale);
        enter(await loadAccount(), null);
    };

    const leave = async () => {
        connection.token = null;
        connection.company = null;
        setStatus('out');
        setAccount(null);
        queryClient.clear();
        await Promise.all([
            tokenStore.clear(),
            persister.removeClient(),
            settings.clear('company'),
        ]);
    };

    const resume = async () => {
        const wanted = await settings.get('company');

        try {
            enter(await loadAccount(), wanted);
        } catch (error) {
            if (error instanceof ApiError && error.status === 401) {
                return; // onSignedOut already took care of it.
            }

            // No signal: open with what the phone kept, if anything.
            const kept = await persister.restoreClient();
            const last = kept?.clientState.queries.find(
                (q) => q.queryKey[0] === ACCOUNT[0],
            )?.state.data as Account | undefined;

            if (last) {
                enter(last, wanted);
            } else {
                setStatus('offline');
            }
        }
    };

    useEffect(() => {
        connection.onSignedOut = () => void leave();

        void (async () => {
            const [savedServer, token] = await Promise.all([
                settings.get('server'),
                tokenStore.get(),
            ]);
            connection.server = savedServer ?? DEFAULT_SERVER;
            setServerState(connection.server);

            if (!token) {
                setStatus('out');

                return;
            }

            connection.token = token;
            await resume();
        })();
        // Once, when the app opens.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <Context
            value={{
                status,
                server,
                user: account?.user ?? null,
                companies,
                company,
                setServer: async (next) => {
                    const info = await api<{ data: AppInfo }>('app', {
                        server: next,
                    });
                    connection.server = next;
                    setServerState(next);
                    await settings.set('server', next);

                    return info.data;
                },
                signIn: (credentials) => arrive('auth/token', credentials),
                signInWithBrowser: async () => {
                    const answer = await askBrowser(server);

                    if (answer) {
                        await arrive('auth/browser', answer);
                    }
                },
                signOut: async () => {
                    await forgetPush();
                    // Signing out works with no signal too; the token then
                    // ends by itself, or from Settings > Devices.
                    await api('auth/token', { method: 'DELETE' }).catch(
                        () => {},
                    );
                    await leave();
                },
                leave,
                switchCompany: (next) => {
                    connection.company = next;
                    setSlug(next);
                    void settings.set('company', next);
                },
                reload: async () => {
                    setStatus('loading');
                    await resume();
                },
            }}
        >
            {children}
        </Context>
    );
}

export function useSession(): SessionState {
    const session = use(Context);

    if (!session) {
        throw new Error('useSession needs a SessionProvider');
    }

    return session;
}

/** How this phone shows in Settings > Devices. */
function deviceName(): string {
    const model = Device.deviceName ?? Device.modelName;

    return model ? `Taskora · ${model}` : `Taskora · ${Platform.OS}`;
}
