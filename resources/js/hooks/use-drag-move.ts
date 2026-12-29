import { useCallback, useRef, useState } from 'react';
import type { PointerEvent as ReactPointerEvent } from 'react';

/**
 * Dragging an item sideways by whole steps (days or quarter hours) on the
 * Timeline (T-302). Steps count along the reading direction, so in Arabic
 * dragging left moves later. A drag doesn't also count as a click.
 */
export function useDragMove() {
    const [drag, setDrag] = useState<{ key: string; offset: number } | null>(
        null,
    );
    const dragged = useRef(false);

    const begin = useCallback(
        (
            event: ReactPointerEvent<HTMLElement>,
            key: string,
            stepPx: number,
            onDone: (steps: number) => void,
        ) => {
            if (event.button !== 0 || stepPx <= 0) {
                return;
            }

            const el = event.currentTarget;
            const rtl = getComputedStyle(el).direction === 'rtl';
            const startX = event.clientX;
            let moved = false;
            let steps = 0;

            el.setPointerCapture(event.pointerId);

            const move = (e: PointerEvent) => {
                const dx = e.clientX - startX;

                if (Math.abs(dx) > 4) {
                    moved = true;
                }

                steps = Math.round(((rtl ? -1 : 1) * dx) / stepPx);

                if (moved) {
                    setDrag({ key, offset: steps * stepPx * (rtl ? -1 : 1) });
                }
            };

            const up = () => {
                el.removeEventListener('pointermove', move);
                el.removeEventListener('pointerup', up);
                el.removeEventListener('pointercancel', up);
                setDrag(null);

                if (moved) {
                    dragged.current = true;
                    setTimeout(() => (dragged.current = false), 0);

                    if (steps !== 0) {
                        onDone(steps);
                    }
                }
            };

            el.addEventListener('pointermove', move);
            el.addEventListener('pointerup', up);
            el.addEventListener('pointercancel', up);
        },
        [],
    );

    return {
        /** The item being dragged and how far, in pixels, to draw it. */
        drag,
        begin,
        /** Whether the click that follows a drag should be ignored. */
        wasDragged: () => dragged.current,
    };
}
