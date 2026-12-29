import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Money } from '@/components/erp/bits';
import { useElementWidth } from '@/hooks/use-element-width';
import { useLocale } from '@/hooks/use-locale';
import { ticks } from '@/lib/chart-scale';
import { cn } from '@/lib/utils';

const HEIGHT = 200;
const PAD = { top: 12, right: 8, bottom: 26, left: 52 };
const BAR = 20;
const GAP = 2;

type Month = { month: string; billed: string; collected: string };

const SERIES = [
    { key: 'billed', fill: 'fill-indigo-600 dark:fill-indigo-500' },
    { key: 'collected', fill: 'fill-teal-600 dark:fill-teal-600' },
] as const;
const SWATCH = {
    billed: 'bg-indigo-600 dark:bg-indigo-500',
    collected: 'bg-teal-600',
};

/** A bar with rounded top corners, flat on the baseline. */
function bar(x: number, y: number, w: number, h: number): string {
    const r = Math.min(4, h, w / 2);

    return `M${x},${y + h} V${y + r} Q${x},${y} ${x + r},${y} H${x + w - r} Q${x + w},${y} ${x + w},${y + r} V${y + h} Z`;
}

/**
 * What was billed on statements and what was collected, month by month,
 * with the same numbers as a table.
 */
export function BilledChart({
    months,
    currency,
}: {
    months: Month[];
    currency: string;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { ref, width } = useElementWidth<HTMLDivElement>();
    const [hover, setHover] = useState<number | null>(null);
    const [table, setTable] = useState(false);

    const top =
        ticks(
            Math.max(
                1,
                ...months.flatMap((m) => [
                    Number(m.billed),
                    Number(m.collected),
                ]),
            ),
        ).at(-1) ?? 1;
    const plotW = width - PAD.left - PAD.right;
    const plotH = HEIGHT - PAD.top - PAD.bottom;
    const slot = plotW / months.length;
    const barW = Math.min(BAR, (slot - GAP) / 2 - 4);
    const y = (v: number) => PAD.top + plotH - (v / top) * plotH;
    // Time runs the way the page reads.
    const order = locale === 'ar' ? months.toReversed() : months;
    const label = (month: string, long = false) =>
        new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', {
            month: long ? 'long' : 'short',
            ...(long ? { year: 'numeric' } : {}),
            numberingSystem: 'latn',
        }).format(new Date(`${month}-15T00:00:00`));
    const axis = (v: number) =>
        new Intl.NumberFormat('en', {
            notation: 'compact',
            maximumFractionDigits: 1,
        }).format(v);

    return (
        <figure className="grid grid-cols-1 gap-2">
            <div className="flex flex-wrap items-center gap-4 text-xs text-muted-foreground">
                {SERIES.map((series) => (
                    <span
                        key={series.key}
                        className="flex items-center gap-1.5"
                    >
                        <span
                            className={cn(
                                'size-2.5 rounded-sm',
                                SWATCH[series.key],
                            )}
                        />
                        {t(`erp.overview.${series.key}`)}
                    </span>
                ))}
                <button
                    type="button"
                    className="ms-auto underline-offset-2 hover:underline"
                    onClick={() => setTable(!table)}
                    aria-expanded={table}
                >
                    {table ? t('sprints.hideTable') : t('sprints.showTable')}
                </button>
            </div>
            <div ref={ref} className="relative" dir="ltr">
                <svg
                    width={width}
                    height={HEIGHT}
                    role="img"
                    aria-label={t('erp.overview.chartLabel')}
                    onMouseLeave={() => setHover(null)}
                >
                    {ticks(top).map((v) => (
                        <g key={v}>
                            <line
                                x1={PAD.left}
                                x2={width - PAD.right}
                                y1={y(v)}
                                y2={y(v)}
                                className="stroke-border"
                                strokeWidth={1}
                            />
                            <text
                                x={PAD.left - 8}
                                y={y(v)}
                                dy="0.32em"
                                textAnchor="end"
                                className="fill-muted-foreground text-[10px] tabular-nums"
                            >
                                {axis(v)}
                            </text>
                        </g>
                    ))}
                    {order.map((month, i) => {
                        const middle = PAD.left + slot * (i + 0.5);

                        return (
                            <g key={month.month}>
                                {hover === i && (
                                    <rect
                                        x={PAD.left + slot * i + 2}
                                        y={PAD.top}
                                        width={slot - 4}
                                        height={plotH}
                                        rx={6}
                                        className="fill-muted/60"
                                    />
                                )}
                                {SERIES.map((series, s) => {
                                    const value = Number(month[series.key]);
                                    // The first series leads in the reading direction.
                                    const side = locale === 'ar' ? 1 - s : s;

                                    return value > 0 ? (
                                        <path
                                            key={series.key}
                                            d={bar(
                                                side === 0
                                                    ? middle - barW - GAP / 2
                                                    : middle + GAP / 2,
                                                y(value),
                                                barW,
                                                PAD.top + plotH - y(value),
                                            )}
                                            className={series.fill}
                                        />
                                    ) : null;
                                })}
                                <text
                                    x={middle}
                                    y={HEIGHT - 8}
                                    textAnchor="middle"
                                    className="fill-muted-foreground text-[10px]"
                                >
                                    {label(month.month)}
                                </text>
                                <rect
                                    x={PAD.left + slot * i}
                                    y={0}
                                    width={slot}
                                    height={HEIGHT}
                                    fill="transparent"
                                    onMouseEnter={() => setHover(i)}
                                />
                            </g>
                        );
                    })}
                </svg>
                {hover !== null && (
                    <div
                        dir="auto"
                        className="pointer-events-none absolute top-0 z-10 w-48 rounded-md border bg-popover px-2 py-1.5 text-xs text-popover-foreground shadow-md"
                        style={{
                            left: Math.min(
                                Math.max(
                                    PAD.left + slot * (hover + 0.5) - 96,
                                    0,
                                ),
                                width - 192,
                            ),
                        }}
                    >
                        <div className="font-medium">
                            {label(order[hover].month, true)}
                        </div>
                        {SERIES.map((series) => (
                            <div
                                key={series.key}
                                className="flex items-center gap-1.5"
                            >
                                <span
                                    className={cn(
                                        'size-2 rounded-sm',
                                        SWATCH[series.key],
                                    )}
                                />
                                <span className="me-auto text-muted-foreground">
                                    {t(`erp.overview.${series.key}`)}
                                </span>
                                <Money
                                    amount={order[hover][series.key]}
                                    currency={currency}
                                />
                            </div>
                        ))}
                    </div>
                )}
            </div>
            {table && (
                <table className="w-full text-sm">
                    <thead className="text-xs text-muted-foreground">
                        <tr>
                            <th className="py-1 text-start font-medium">
                                {t('erp.overview.month')}
                            </th>
                            {SERIES.map((series) => (
                                <th
                                    key={series.key}
                                    className="py-1 text-end font-medium"
                                >
                                    {t(`erp.overview.${series.key}`)}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {months.map((month) => (
                            <tr key={month.month}>
                                <td className="py-1">
                                    {label(month.month, true)}
                                </td>
                                {SERIES.map((series) => (
                                    <td
                                        key={series.key}
                                        className="py-1 text-end"
                                    >
                                        <Money
                                            amount={month[series.key]}
                                            currency={currency}
                                        />
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </figure>
    );
}
