import { describe, expect, it } from 'vitest';
import { projectKey, searchResultUrl } from '@/lib/search';

const result = {
    id: 7,
    ref: null,
    title: 'Acme',
    detail: null,
    done: false,
} as const;

describe('searchResultUrl', () => {
    it('opens a task in its project', () => {
        expect(projectKey('WEB-12')).toBe('WEB');
        expect(
            searchResultUrl({ ...result, kind: 'task', ref: 'WEB-12' }, false),
        ).toContain('/projects/WEB?task=WEB-12');
    });

    it('opens a client where the person can see it', () => {
        expect(searchResultUrl({ ...result, kind: 'client' }, true)).toContain(
            '/erp/clients/7',
        );
        expect(searchResultUrl({ ...result, kind: 'client' }, false)).toContain(
            '/clients#client-7',
        );
    });
});
