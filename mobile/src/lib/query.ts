import AsyncStorage from '@react-native-async-storage/async-storage';
import NetInfo from '@react-native-community/netinfo';
import { createAsyncStoragePersister } from '@tanstack/query-async-storage-persister';
import {
    focusManager,
    onlineManager,
    QueryClient,
    useInfiniteQuery,
    useMutation,
    useQuery,
    type QueryKey,
} from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { AppState, Platform } from 'react-native';
import { api, ApiError } from '@/api/client';
import { useToast } from '@/ui/toast';
import { useSession } from './session';

const DAY = 24 * 60 * 60 * 1000;

export const queryClient = new QueryClient({
    defaultOptions: {
        queries: {
            // What was last seen stays on the phone, to open the app with
            // no signal (T-703).
            gcTime: 7 * DAY,
            staleTime: 15 * 1000,
            retry: (count, error) =>
                count < 2 &&
                (!(error instanceof ApiError) ||
                    error.status === 0 ||
                    error.status >= 500),
        },
        // Changes are never queued: one made with no signal fails and says so.
        mutations: { retry: false, networkMode: 'always' },
    },
});

export const persister = createAsyncStoragePersister({
    storage: AsyncStorage,
    key: 'taskora.cache',
});

/** Raise when the kept answers no longer fit what the screens expect. */
export const CACHE_VERSION = '1';
export const CACHE_AGE = 7 * DAY;

/** Refresh when the app comes back to the front, or the signal does. */
export function watchPhone(): () => void {
    if (Platform.OS === 'web') {
        return () => {};
    }

    onlineManager.setEventListener((setOnline) =>
        NetInfo.addEventListener((state) =>
            setOnline(state.isConnected !== false),
        ),
    );
    const subscription = AppState.addEventListener('change', (state) =>
        focusManager.setFocused(state === 'active'),
    );

    return () => subscription.remove();
}

/** Answers are kept per company: switching never shows another one's. */
export function keyOf(company: string | null, path: string): QueryKey {
    return ['api', company, ...path.split(/[/?]/)];
}

type ReadOptions = {
    enabled?: boolean;
    /** Milliseconds between refreshes while the screen is open. */
    every?: number | false;
};

/** GET a path of the API, kept and refreshed. */
export function useApi<T>(path: string, options: ReadOptions = {}) {
    const { company } = useSession();

    return useQuery({
        queryKey: keyOf(company?.slug ?? null, path),
        queryFn: () => api<T>(path),
        enabled: options.enabled ?? true,
        refetchInterval: options.every,
    });
}

/** The same for a path that comes in pages. */
export function useApiPages<T>(
    path: string,
    next: (page: T) => string | null,
    options: ReadOptions = {},
) {
    const { company } = useSession();

    return useInfiniteQuery({
        queryKey: [...keyOf(company?.slug ?? null, path), 'pages'],
        queryFn: ({ pageParam }) =>
            api<T>(
                pageParam
                    ? `${path}${path.includes('?') ? '&' : '?'}${pageParam}`
                    : path,
            ),
        initialPageParam: null as string | null,
        getNextPageParam: next,
        enabled: options.enabled ?? true,
        refetchInterval: options.every,
    });
}

/** Marks everything under these paths stale: "tasks" covers "tasks/WEB-1". */
export function refresh(company: string | null, paths: string[]) {
    return Promise.all(
        paths.map((path) =>
            queryClient.invalidateQueries({ queryKey: keyOf(company, path) }),
        ),
    );
}

/**
 * A change on the server. Says what went wrong in a toast, and refreshes
 * the paths it touches once it's done.
 */
export function useAction<V = void, R = unknown>(
    run: (input: V) => Promise<R>,
    {
        touches = [],
        onDone,
        silent = false,
    }: {
        touches?: string[];
        onDone?: (result: R, input: V) => void;
        /** The form shows its own errors. */
        silent?: boolean;
    } = {},
) {
    const { company } = useSession();
    const toast = useToast();
    const errorText = useErrorText();

    return useMutation({
        mutationFn: run,
        onSuccess: (result, input) => onDone?.(result, input),
        onError: (error) => {
            if (!silent) {
                toast(errorText(error), 'error');
            }
        },
        onSettled: () => refresh(company?.slug ?? null, touches),
    });
}

/** What to tell the person about a failed request. */
export function useErrorText() {
    const { t } = useTranslation();

    return (error: unknown): string => {
        if (!(error instanceof ApiError)) {
            return t('common.somethingWentWrong');
        }

        switch (error.status) {
            case 0:
                return t('mobile.errors.offline');
            case 403:
                // Laravel's own refusal is always in English.
                return error.message === '' ||
                    error.message === 'This action is unauthorized.'
                    ? t('mobile.errors.forbidden')
                    : error.message;
            case 404:
                return t('mobile.errors.notFound');
            case 429:
                return t('mobile.errors.tooMany');
            default:
                return error.status >= 500 || error.message === ''
                    ? t('common.somethingWentWrong')
                    : error.message;
        }
    };
}
