import type { TFunction } from 'i18next';
import type { RepositoryEventKind } from '@/types';

/**
 * Keeps a name from GitHub reading left to right inside an Arabic
 * sentence: without it, #12 shows as 12#.
 */
function ltr(value: string): string {
    return value === '' ? '' : `\u2066${value}\u2069`;
}

/**
 * What happened in a repository linked to a project, in the reader's
 * language, such as "mona merged pull request #12".
 */
export function repositoryEventSentence(
    t: TFunction,
    event: {
        kind: RepositoryEventKind;
        author: string | null;
        ref: string | null;
        count: number | null;
    },
): string {
    return t(`github.events.${event.kind}`, {
        by: event.author
            ? ltr(event.author)
            : t('collaboration.notifications.someone'),
        ref: ltr(event.ref ?? ''),
        count: event.count ?? 0,
    });
}
