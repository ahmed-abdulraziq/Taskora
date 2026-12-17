import { DirectionProvider } from '@radix-ui/react-direction';
import type { ReactNode } from 'react';
import { useLocale } from '@/hooks/use-locale';

/**
 * Tells Radix (menus, selects, tabs, sliders) which way the page reads,
 * and re-renders the tree when the language changes.
 */
export function LocaleProvider({ children }: { children: ReactNode }) {
    const { direction } = useLocale();

    return <DirectionProvider dir={direction}>{children}</DirectionProvider>;
}
