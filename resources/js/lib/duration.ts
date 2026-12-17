/**
 * Time amounts in the UI. Durations are stored in seconds (entries) or
 * minutes (timesheet cells and estimates); people type them as "1:30",
 * "1.5", "90m", "2h" or "1h 30m".
 */

/** "5h 20m", "45m", "0m". */
export function formatDuration(seconds: number): string {
    const minutes = Math.floor(Math.max(0, seconds) / 60);
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;

    if (h === 0) {
        return `${m}m`;
    }

    return m === 0 ? `${h}h` : `${h}h ${m}m`;
}

/** A timesheet cell: "1:30", or "" for nothing. */
export function formatMinutes(minutes: number): string {
    if (minutes <= 0) {
        return '';
    }

    return `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, '0')}`;
}

/** A running clock: "01:24:05". */
export function formatClock(seconds: number): string {
    const s = Math.max(0, Math.floor(seconds));
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${pad(Math.floor(s / 3600))}:${pad(Math.floor((s % 3600) / 60))}:${pad(s % 60)}`;
}

/** Hours with one decimal: "7.5". */
export function formatHours(seconds: number): string {
    return (Math.round((seconds / 3600) * 10) / 10).toString();
}

/**
 * Reads what someone typed as a number of minutes. Returns null when it
 * can't be read; an empty string is 0.
 */
export function parseDuration(input: string): number | null {
    const text = input
        .trim()
        .toLowerCase()
        // Arabic-Indic digits and separators.
        .replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x0660))
        .replace(/[٫,]/g, '.')
        .replace(/ساعة|ساعات|س/g, 'h')
        .replace(/دقيقة|دقائق|د/g, 'm');

    if (text === '') {
        return 0;
    }

    let match = text.match(/^(\d{1,2}):([0-5]?\d)$/);

    if (match) {
        return Number(match[1]) * 60 + Number(match[2]);
    }

    match = text.match(/^(?:(\d+(?:\.\d+)?)\s*h)?\s*(?:(\d+)\s*m)?$/);

    if (match && (match[1] !== undefined || match[2] !== undefined)) {
        return Math.round(Number(match[1] ?? 0) * 60 + Number(match[2] ?? 0));
    }

    match = text.match(/^\d+(?:\.\d+)?$/);

    if (match) {
        // A bare number is hours.
        return Math.round(Number(text) * 60);
    }

    return null;
}
