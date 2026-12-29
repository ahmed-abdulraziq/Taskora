/** Clean axis steps: 0 and up to three more, rounded to 1, 2 or 5. */
export function ticks(max: number): number[] {
    if (max <= 0) {
        return [0, 1];
    }

    const raw = max / 3;
    const power = 10 ** Math.floor(Math.log10(raw));
    const step =
        [1, 2, 5, 10].map((m) => m * power).find((s) => s >= raw) ?? 10 * power;
    const top = Math.ceil(max / step) * step;

    return Array.from({ length: top / step + 1 }, (_, i) => i * step);
}

/** Which of n points get an axis label: at most about six, ends included. */
export function labelled(n: number, most = 6): Set<number> {
    const every = Math.max(1, Math.ceil(n / most));
    const shown = new Set<number>();

    for (let i = 0; i < n; i += every) {
        // Not so close to the last point that their labels collide.
        if (i === 0 || n - 1 - i >= every / 2 + 0.5) {
            shown.add(i);
        }
    }

    shown.add(n - 1);

    return shown;
}
