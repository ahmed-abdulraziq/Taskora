/** Rounds to two decimals, halves away from zero, like the server. */
export function round2(value: number): number {
    const sign = value < 0 ? -1 : 1;

    return (sign * Math.round(Math.abs(value) * 100 + 1e-7)) / 100;
}

export type DraftLine = {
    quantity: string;
    unit_price: string;
    tax_rate: string;
};

export type DraftTotals = {
    subtotal: number;
    discount: number;
    net: number;
    tax: number;
    total: number;
};

const number = (value: string): number => {
    const parsed = Number(value);

    return Number.isFinite(parsed) ? parsed : 0;
};

/**
 * A preview of the totals while someone types, in the server's order:
 * each line rounded, the discount and tax once per tax rate. The server
 * works them out again when it saves, and its answer is what counts.
 */
export function draftTotals(
    lines: DraftLine[],
    discountPercent: string,
    taxed: boolean,
): DraftTotals {
    const byRate = new Map<number, number>();

    for (const line of lines) {
        const rate = taxed ? number(line.tax_rate) : 0;
        const net = round2(number(line.quantity) * number(line.unit_price));
        byRate.set(rate, round2((byRate.get(rate) ?? 0) + net));
    }

    const totals = { subtotal: 0, discount: 0, net: 0, tax: 0, total: 0 };

    for (const [rate, net] of byRate) {
        const off = round2((net * number(discountPercent)) / 100);
        totals.subtotal = round2(totals.subtotal + net);
        totals.discount = round2(totals.discount + off);
        totals.tax = round2(totals.tax + round2(((net - off) * rate) / 100));
    }

    totals.net = round2(totals.subtotal - totals.discount);
    totals.total = round2(totals.net + totals.tax);

    return totals;
}

/**
 * An amount with its currency code, such as 1,234.50 SAR, the same in both
 * languages. Show it left to right, so a minus sign stays in front.
 */
export function formatMoney(amount: string | number, currency: string): string {
    const digits = new Intl.NumberFormat('en', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(amount));

    return `${digits} ${currency}`;
}

/** "15.00" as "15". */
export function trimNumber(value: string): string {
    return value.includes('.') ? value.replace(/\.?0+$/, '') : value;
}

/** A date with its year, in Latin digits. */
export function formatFullDate(date: string | null, locale: string): string {
    if (!date) {
        return '';
    }

    const [y, m, d] = date.slice(0, 10).split('-').map(Number);

    return new Intl.DateTimeFormat(
        locale === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB',
        { day: 'numeric', month: 'short', year: 'numeric' },
    ).format(new Date(y, m - 1, d));
}

/** Today, or a day some days away, as the date inputs want it. */
export function isoDay(offset = 0): string {
    const day = new Date();
    day.setDate(day.getDate() + offset);
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${day.getFullYear()}-${pad(day.getMonth() + 1)}-${pad(day.getDate())}`;
}
