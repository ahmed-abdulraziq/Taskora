import { useCallback } from 'react';
import { useLocale } from '@/hooks/use-locale';

/**
 * Formats an ISO date as a short day ("17 Dec 2026") in the interface
 * language.
 */
export function useShortDate(withTime = false): (iso: string | null) => string {
    const { locale } = useLocale();

    return useCallback(
        (iso: string | null) => {
            if (!iso) {
                return '';
            }

            return new Intl.DateTimeFormat(
                locale === 'ar' ? 'ar-EG' : 'en-GB',
                {
                    day: 'numeric',
                    month: 'short',
                    year: 'numeric',
                    ...(withTime ? { hour: '2-digit', minute: '2-digit' } : {}),
                },
            ).format(new Date(iso));
        },
        [locale, withTime],
    );
}
