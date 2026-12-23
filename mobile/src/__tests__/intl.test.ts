import { PluralRules, RelativeDays } from '@/lib/intl';

test.each(['ar', 'en'] as const)('stands in for the engine in %s', (tag) => {
    const ours = new PluralRules(tag);
    const real = new Intl.PluralRules(tag);
    const relative = new Intl.RelativeTimeFormat(tag, { numeric: 'auto' });

    for (const n of [...Array(230).keys(), 1.5, 2.5, 1000, 1003]) {
        expect([n, ours.select(n)]).toEqual([n, real.select(n)]);
    }

    // formatDay passes -0 for today.
    for (const n of [-0, -1]) {
        expect(new RelativeDays(tag).format(n)).toBe(relative.format(n, 'day'));
    }
});
