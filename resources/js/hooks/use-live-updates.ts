import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { liveUpdates } from '@/lib/echo';

const PROJECT_EVENT = '.project.changed';
const NOTIFICATIONS_EVENT = '.notifications.changed';

export type ProjectChange = { kinds: string[]; task_ids: number[] };

/**
 * Calls back when something changes in a project that others are working
 * on (T-404): a task moved on the Board, a comment, an activity entry.
 * Changes that arrive together are handled once. Without live updates
 * (no Reverb), nothing happens and pages refresh on the person's own
 * actions.
 */
export function useProjectChanges(
    projectId: number,
    onChange: (change: ProjectChange) => void,
): void {
    const { currentCompany } = usePage().props;
    const companyId = currentCompany?.id;
    const callback = useRef(onChange);

    useEffect(() => {
        callback.current = onChange;
    });

    useEffect(() => {
        const echo = liveUpdates();

        if (!echo || !companyId) {
            return;
        }

        const name = `company.${companyId}.project.${projectId}`;
        let pending: ProjectChange | null = null;
        let timer: ReturnType<typeof setTimeout> | undefined;

        echo.private(name).listen(PROJECT_EVENT, (change: ProjectChange) => {
            pending = {
                kinds: [
                    ...new Set([...(pending?.kinds ?? []), ...change.kinds]),
                ],
                task_ids: [
                    ...new Set([
                        ...(pending?.task_ids ?? []),
                        ...change.task_ids,
                    ]),
                ],
            };
            clearTimeout(timer);
            timer = setTimeout(() => {
                if (pending) {
                    callback.current(pending);
                    pending = null;
                }
            }, 250);
        });

        return () => {
            clearTimeout(timer);
            echo.leave(name);
        };
    }, [companyId, projectId]);
}

/**
 * Calls back when the signed-in person's notifications change in the
 * current company (T-403). Without live updates it checks every minute
 * while the page is visible.
 */
export function useNotificationChanges(onChange: () => void): void {
    const { currentCompany, auth } = usePage().props;
    const companyId = currentCompany?.id;
    const userId = auth.user?.id;
    const callback = useRef(onChange);

    useEffect(() => {
        callback.current = onChange;
    });

    useEffect(() => {
        if (!companyId || !userId) {
            return;
        }

        const echo = liveUpdates();

        if (!echo) {
            const id = setInterval(() => {
                if (document.visibilityState === 'visible') {
                    callback.current();
                }
            }, 60_000);

            return () => clearInterval(id);
        }

        const name = `company.${companyId}.user.${userId}`;
        const listener = () => callback.current();
        echo.private(name).listen(NOTIFICATIONS_EVENT, listener);

        // Chat listens on the same channel: stop listening, don't leave.
        return () => {
            echo.private(name).stopListening(NOTIFICATIONS_EVENT, listener);
        };
    }, [companyId, userId]);
}
