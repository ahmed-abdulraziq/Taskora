import { useEffect, useRef, useState } from 'react';

/**
 * The rendered width of an element, kept up to date as it resizes, for
 * charts drawn in pixels.
 */
export function useElementWidth<T extends HTMLElement>(initial = 480) {
    const ref = useRef<T>(null);
    const [width, setWidth] = useState(initial);

    useEffect(() => {
        const element = ref.current;

        if (!element) {
            return;
        }

        const observer = new ResizeObserver(([entry]) =>
            setWidth(Math.max(200, Math.floor(entry.contentRect.width))),
        );
        observer.observe(element);

        return () => observer.disconnect();
    }, []);

    return { ref, width };
}
