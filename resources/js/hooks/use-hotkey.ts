import { useEffect } from 'react';

/**
 * Run `handler` on Ctrl+<key> (Windows/Linux) or ⌘+<key> (macOS).
 */
export function useHotkey(key: string, handler: () => void): void {
    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            if (
                (event.ctrlKey || event.metaKey) &&
                !event.altKey &&
                event.key.toLowerCase() === key.toLowerCase()
            ) {
                event.preventDefault();
                handler();
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [key, handler]);
}
