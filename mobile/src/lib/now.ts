import { useEffect, useState } from 'react';

/** The current time, moving every so many seconds while on screen. */
export function useNow(seconds = 30, running = true): number {
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        if (!running) {
            return;
        }

        const id = setInterval(() => setNow(Date.now()), seconds * 1000);

        return () => clearInterval(id);
    }, [seconds, running]);

    return now;
}
