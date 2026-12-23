import { useQuery } from '@tanstack/react-query';
import Pusher from 'pusher-js';
import {
    createContext,
    use,
    useEffect,
    useEffectEvent,
    useState,
    type PropsWithChildren,
} from 'react';
import { api } from '@/api/client';
import type { AppInfo } from '@/api/types';
import { refresh } from './query';
import { useSession } from './session';

type LiveState = { pusher: Pusher | null; connected: boolean };

const Context = createContext<LiveState>({ pusher: null, connected: false });

/** While live updates are off, open screens ask again this often. */
const POLL = 20 * 1000;

/** What the server offers, asked before sign-in too. */
export function useAppInfo() {
    const { server } = useSession();

    return useQuery({
        queryKey: ['app-info', server],
        queryFn: async () => (await api<{ data: AppInfo }>('app')).data,
        enabled: server !== '',
        staleTime: 60 * 60 * 1000,
    });
}

/**
 * The live updates connection (T-703), when the server runs Reverb: the
 * same channels and events as the web app. Events carry only ids; the
 * screens fetch again through the API.
 */
export function LiveProvider({ children }: PropsWithChildren) {
    const { server, status, company, user } = useSession();
    const { data: info } = useAppInfo();
    const [state, setState] = useState<LiveState>({
        pusher: null,
        connected: false,
    });
    const live = info?.live;
    const signedIn = status === 'in';
    const key = live?.key;
    const port = live?.port;
    const secure = live?.scheme === 'https';
    // A server that calls itself localhost is at the address we reach it by.
    const host =
        !live?.host || live.host === 'localhost' ? hostOf(server) : live.host;

    useEffect(() => {
        if (!signedIn || !key) {
            return;
        }

        const pusher = new Pusher(key, {
            cluster: '',
            wsHost: host,
            wsPort: port,
            wssPort: port,
            forceTLS: secure,
            enabledTransports: ['ws', 'wss'],
            disableStats: true,
            channelAuthorization: {
                transport: 'ajax',
                endpoint: '',
                customHandler: ({ socketId, channelName }, callback) => {
                    api<{ auth: string }>('broadcasting/auth', {
                        method: 'POST',
                        body: {
                            socket_id: socketId,
                            channel_name: channelName,
                        },
                    }).then(
                        (answer) => callback(null, answer),
                        (error: Error) => callback(error, null),
                    );
                },
            },
        });
        const follow = () =>
            setState({
                pusher,
                connected: pusher.connection.state === 'connected',
            });
        pusher.connection.bind('state_change', follow);

        return () => {
            pusher.connection.unbind('state_change', follow);
            pusher.disconnect();
            setState({ pusher: null, connected: false });
        };
    }, [signedIn, key, host, port, secure]);

    return (
        <Context value={state}>
            {company && user && (
                <OwnUpdates companyId={company.id} userId={user.id} />
            )}
            {children}
        </Context>
    );
}

/** The person's own channel: the bell, the chat list and unread counts. */
function OwnUpdates(props: { companyId: number; userId: number }) {
    const { company } = useSession();

    useLive(`company.${props.companyId}.user.${props.userId}`, (event) => {
        void refresh(company?.slug ?? null, [
            event === 'chat.updated' ? 'chat' : 'notifications',
        ]);
    });

    return null;
}

/** A project and its task are open at once: the last to leave closes it. */
const listeners = new Map<string, number>();

/** Calls back for each event on a private channel, while mounted. */
export function useLive(
    channel: string | null,
    onEvent: (event: string) => void,
) {
    const { pusher } = use(Context);
    const handle = useEffectEvent(onEvent);

    useEffect(() => {
        if (!pusher || !channel) {
            return;
        }

        const name = `private-${channel}`;
        const subscription = pusher.subscribe(name);
        listeners.set(name, (listeners.get(name) ?? 0) + 1);
        const listener = (event: string) => {
            if (!event.startsWith('pusher:')) {
                handle(event);
            }
        };
        subscription.bind_global(listener);

        return () => {
            subscription.unbind_global(listener);
            const left = (listeners.get(name) ?? 1) - 1;
            listeners.set(name, left);

            if (left === 0) {
                pusher.unsubscribe(name);
            }
        };
    }, [pusher, channel]);
}

/** Refreshes a project's tasks and comments when anyone changes them. */
export function useProjectUpdates(projectId: number | undefined) {
    const { company } = useSession();

    useLive(
        company && projectId
            ? `company.${company.id}.project.${projectId}`
            : null,
        () =>
            void refresh(company?.slug ?? null, [
                'tasks',
                'projects',
                'my-tasks',
            ]),
    );
}

/** How often an open screen should ask again: never while live. */
export function usePolling(): number | false {
    return use(Context).connected ? false : POLL;
}

function hostOf(server: string): string {
    return server.replace(/^https?:\/\//, '').split(/[:/]/)[0] ?? '';
}
