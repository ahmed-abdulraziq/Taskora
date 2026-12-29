import { show as meeting } from '@/routes/meetings';
import { index as clients } from '@/routes/clients';
import { show as erpClient } from '@/routes/erp/clients';
import { show as document } from '@/routes/erp/documents';
import { show as lead } from '@/routes/erp/leads';
import { index as files } from '@/routes/files';
import { index as members } from '@/routes/members';
import { show as project } from '@/routes/projects';

export const SEARCH_KINDS = [
    'task',
    'project',
    'client',
    'lead',
    'person',
    'meeting',
    'quote',
    'statement',
    'file',
] as const;

export type SearchResult = {
    kind: (typeof SEARCH_KINDS)[number];
    id: number;
    ref: string | null;
    title: string;
    detail: string | null;
    done: boolean;
};

/** Words the search box waits for before asking the server. */
export const MIN_SEARCH = 2;

/** The project's key in a task's reference: "WEB" in "WEB-12". */
export function projectKey(ref: string): string {
    return ref.slice(0, ref.lastIndexOf('-'));
}

/**
 * Where a result opens. A client opens in the ERP for whoever sells
 * there, and on the clients page otherwise.
 */
export function searchResultUrl(result: SearchResult, sales: boolean): string {
    const { kind, id, ref } = result;

    switch (kind) {
        case 'task':
            return project.url(
                { project: projectKey(ref ?? '') },
                { query: { task: ref ?? '' } },
            );
        case 'project':
            return project.url({ project: ref ?? '' });
        case 'client':
            return sales
                ? erpClient.url({ client: id })
                : `${clients.url()}#client-${id}`;
        case 'lead':
            return lead.url({ lead: id });
        case 'person':
            return members.url(undefined, {
                query: { q: result.detail ?? result.title },
            });
        case 'meeting':
            return meeting.url({ meeting: id });
        case 'quote':
        case 'statement':
            return document.url({ document: id });
        case 'file':
            return files.url(undefined, { query: { file: id } });
    }
}
