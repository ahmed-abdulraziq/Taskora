import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { liveUpdates } from '@/lib/echo';

const PROJECT_EVENT = '.project.changed';
const NOTIFICATIONS_EVENT = '.notifications.changed';
const CHAT_EVENT = '.chat.updated';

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
 * Listens on the signed-in person's own channel in the current company.
 * Without live updates it calls back every minute while the page is
 * visible.
 */
function usePersonalChanges(event: string, onChange: () => void): void {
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
        echo.private(name).listen(event, listener);

        // Others listen on the same channel: stop listening, don't leave.
        return () => {
            echo.private(name).stopListening(event, listener);
        };
    }, [companyId, userId, event]);
}

/** Calls back when the person's notifications change (T-403). */
export function useNotificationChanges(onChange: () => void): void {
    usePersonalChanges(NOTIFICATIONS_EVENT, onChange);
}

/** Calls back when one of the person's chats changes (T-410). */
export function useChatChanges(onChange: () => void): void {
    usePersonalChanges(CHAT_EVENT, onChange);
}
