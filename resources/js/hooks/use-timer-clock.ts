import { useEffect, useMemo, useState } from 'react';
import type { TimerState } from '@/types';

/**
 * Seconds on the running timer, ticking every second. Counted from the
 * server's started_at, corrected by the gap between the server's clock and
 * this device's, so a wrong device clock doesn't change the time shown.
 */
export function useTimerClock(timer: TimerState | null): number {
    const offset = useMemo(
        () => (timer ? new Date(timer.server_time).getTime() - Date.now() : 0),
        // Recompute only when the server sends a new timer state.
        [timer?.server_time],
    );
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        if (!timer) {
            return;
        }

        setNow(Date.now());
        const id = window.setInterval(() => setNow(Date.now()), 1000);

        return () => window.clearInterval(id);
    }, [timer?.id]);

    if (!timer) {
        return 0;
    }

    return Math.max(
        0,
        Math.floor(
            (now + offset - new Date(timer.started_at).getTime()) / 1000,
        ),
    );
}
