import { useState } from 'react';

/**
 * The value, or the last one that was defined. A deferred prop is
 * undefined again while a visit fetches it anew; showing the last copy
 * meanwhile keeps the list from blinking after every change.
 */
export function useKept<T>(value: T | undefined): T | undefined {
    const [kept, setKept] = useState(value);

    if (value !== undefined && value !== kept) {
        setKept(value);
    }

    return value ?? kept;
}
