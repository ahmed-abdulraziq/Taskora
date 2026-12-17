import { router } from '@inertiajs/react';
import { useCallback } from 'react';

/**
 * Opens and closes the task drawer. The open task lives in the URL
 * (?task=VTX-123), so the link can be shared and the back button works;
 * only the page's `drawer` prop is reloaded.
 */
export function useTaskDrawer() {
    const visit = useCallback((ref: string | null) => {
        const url = new URL(window.location.href);

        if (ref) {
            url.searchParams.set('task', ref);
        } else {
            url.searchParams.delete('task');
        }

        router.get(
            url.pathname + url.search,
            {},
            {
                only: ['drawer'],
                preserveState: true,
                preserveScroll: true,
                replace: ref === null,
            },
        );
    }, []);

    return {
        open: useCallback((ref: string) => visit(ref), [visit]),
        close: useCallback(() => visit(null), [visit]),
    };
}
