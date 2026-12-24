import { useEffect, useState } from 'react';
import type { SearchResult } from '@/lib/search';
import { MIN_SEARCH } from '@/lib/search';
import { search } from '@/routes';

const WAIT_MS = 200;

/**
 * What the server finds for the words typed, a moment after typing
 * stops. Results of earlier words never replace newer ones.
 */
export function useSearchResults(query: string, enabled: boolean) {
    const [found, setFound] = useState<{
        query: string;
        results: SearchResult[];
        failed: boolean;
    }>({ query: '', results: [], failed: false });
    const words = query.trim();
    const asking = enabled && words.length >= MIN_SEARCH;

    useEffect(() => {
        if (!asking) {
            return;
        }

        const abort = new AbortController();
        const timer = setTimeout(async () => {
            try {
                const response = await fetch(
                    search.url(undefined, { query: { q: words } }),
                    {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                        signal: abort.signal,
                    },
                );

                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                const { results } = (await response.json()) as {
                    results: SearchResult[];
                };
                setFound({ query: words, results, failed: false });
            } catch {
                if (!abort.signal.aborted) {
                    setFound({ query: words, results: [], failed: true });
                }
            }
        }, WAIT_MS);

        return () => {
            clearTimeout(timer);
            abort.abort();
        };
    }, [asking, words]);

    return {
        results: asking ? found.results : [],
        failed: asking && found.failed && found.query === words,
        loading: asking && found.query !== words,
    };
}
