import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useElementWidth } from '@/hooks/use-element-width';
import { useLocale } from '@/hooks/use-locale';
import { formatDay } from '@/lib/calendar';
import { labelled, ticks } from '@/lib/chart-scale';
import { cn } from '@/lib/utils';
import type { Burndown, Velocity } from '@/types';

const HEIGHT = 200;
const PAD = { top: 12, right: 16, bottom: 26, left: 36 };
const SHORT_DATE: Intl.DateTimeFormatOptions = {
    day: 'numeric',
    month: 'short',
};
const DASH = '6 4';

function Tooltip({
    x,
    lines,
    width,
}: {
    x: number;
    lines: string[];
    width: number;
}) {
    const left = Math.min(Math.max(x - 80, 0), width - 160);

    return (
        <div
            className="pointer-events-none absolute top-0 z-10 w-40 rounded-md border bg-popover px-2 py-1.5 text-xs text-popover-foreground shadow-md"
            style={{ left }}
        >
            {lines.map((line, i) => (
                <div key={i} className={cn(i === 0 && 'font-medium')}>
                    {line}
                </div>
            ))}
        </div>
    );
}

function LegendKey({
    dashed = false,
    bar = false,
    className,
}: {
    dashed?: boolean;
    bar?: boolean;
    className: string;
}) {
    return bar ? (
        <span className={cn('size-2.5 rounded-sm', className)} />
    ) : (
        <svg width="18" height="8" aria-hidden="true">
            <line
                x1="1"
                x2="17"
                y1="4"
                y2="4"
                strokeWidth={dashed ? 1.5 : 2}
                strokeDasharray={dashed ? '4 3' : undefined}
                strokeLinecap="round"
                className={className}
            />
        </svg>
    );
}

/**
 * The sprint's burndown (T-502): the work left at the end of each day,
 * from the daily snapshots, against the straight line to zero.
 */
export function BurndownChart({ data }: { data: Burndown }) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { ref, width } = useElementWidth<HTMLDivElement>();
    const [hover, setHover] = useState<number | null>(null);
    const [table, setTable] = useState(false);

    const days = data.days;
    const unit = t(`sprints.units.${data.unit}`);
    const max = Math.max(
        1,
        data.start,
        ...days.map((d) => d.remaining ?? 0),
        ...days.map((d) => d.ideal),
    );
    const yTicks = ticks(max);
    const top = yTicks[yTicks.length - 1];
    const plotW = width - PAD.left - PAD.right;
    const plotH = HEIGHT - PAD.top - PAD.bottom;
    const x = (i: number) =>
        PAD.left + (days.length > 1 ? (i / (days.length - 1)) * plotW : 0);
    const y = (v: number) => PAD.top + plotH - (v / top) * plotH;
    const known = days
        .map((d, i) => ({ i, v: d.remaining }))
        .filter((p): p is { i: number; v: number } => p.v !== null);
    const line = known.map((p) => `${x(p.i)},${y(p.v)}`).join(' ');
    const last = known[known.length - 1];
    const area =
        known.length > 1
            ? `M${x(known[0].i)},${y(0)} L${line.replaceAll(' ', ' L')} L${x(last.i)},${y(0)} Z`
            : '';
    const shown = labelled(days.length);
    const column = days.length > 1 ? plotW / (days.length - 1) : plotW;
    const dayLabel = (day: string) => formatDay(day, locale, SHORT_DATE);

    return (
        <figure className="grid gap-2">
            <div className="flex flex-wrap items-center gap-4 text-xs text-muted-foreground">
                <span className="flex items-center gap-1.5">
                    <LegendKey className="stroke-primary" />
                    {t('sprints.burndown.remaining', { unit })}
                </span>
                <span className="flex items-center gap-1.5">
                    <LegendKey dashed className="stroke-muted-foreground" />
                    {t('sprints.burndown.ideal')}
                </span>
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
                    aria-label={t('sprints.burndown.aria', {
                        name: data.sprint.name,
                    })}
                    onMouseLeave={() => setHover(null)}
                >
                    {yTicks.map((v) => (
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
                                x={PAD.left - 6}
                                y={y(v)}
                                dy="0.32em"
                                textAnchor="end"
                                className="fill-muted-foreground text-[10px] tabular-nums"
                            >
                                {v.toLocaleString(locale)}
                            </text>
                        </g>
                    ))}
                    {days.map(
                        (d, i) =>
                            shown.has(i) && (
                                <text
                                    key={d.day}
                                    x={x(i)}
                                    y={HEIGHT - 8}
                                    textAnchor={
                                        i === 0
                                            ? 'start'
                                            : i === days.length - 1
                                              ? 'end'
                                              : 'middle'
                                    }
                                    className="fill-muted-foreground text-[10px]"
                                >
                                    {dayLabel(d.day)}
                                </text>
                            ),
                    )}
                    {hover !== null && (
                        <line
                            x1={x(hover)}
                            x2={x(hover)}
                            y1={PAD.top}
                            y2={PAD.top + plotH}
                            className="stroke-muted-foreground/40"
                            strokeWidth={1}
                        />
                    )}
                    <polyline
                        points={days
                            .map((d, i) => `${x(i)},${y(d.ideal)}`)
                            .join(' ')}
                        fill="none"
                        className="stroke-muted-foreground"
                        strokeWidth={1.5}
                        strokeDasharray={DASH}
                    />
                    {area && <path d={area} className="fill-primary/10" />}
                    {known.length > 0 && (
                        <polyline
                            points={line}
                            fill="none"
                            className="stroke-primary"
                            strokeWidth={2}
                            strokeLinejoin="round"
                            strokeLinecap="round"
                        />
                    )}
                    {last && (
                        <>
                            <circle
                                cx={x(last.i)}
                                cy={y(last.v)}
                                r={5}
                                className="fill-primary stroke-card"
                                strokeWidth={2}
                            />
                            <text
                                x={x(last.i)}
                                y={y(last.v) - 10}
                                textAnchor={
                                    last.i > days.length * 0.85
                                        ? 'end'
                                        : 'middle'
                                }
                                className="fill-foreground text-[11px] font-medium tabular-nums"
                            >
                                {last.v.toLocaleString(locale)}
                            </text>
                        </>
                    )}
                    {hover !== null && days[hover].remaining !== null && (
                        <circle
                            cx={x(hover)}
                            cy={y(days[hover].remaining ?? 0)}
                            r={4}
                            className="fill-primary stroke-card"
                            strokeWidth={2}
                        />
                    )}
                    {days.map((d, i) => (
                        <rect
                            key={d.day}
                            x={x(i) - column / 2}
                            y={PAD.top}
                            width={column}
                            height={plotH}
                            fill="transparent"
                            onMouseEnter={() => setHover(i)}
                        />
                    ))}
                </svg>
                {hover !== null && (
                    <Tooltip
                        x={x(hover)}
                        width={width}
                        lines={[
                            dayLabel(days[hover].day),
                            days[hover].remaining === null
                                ? t('sprints.burndown.noReading')
                                : t('sprints.burndown.remainingValue', {
                                      value: days[hover].remaining,
                                      unit,
                                  }),
                            t('sprints.burndown.idealValue', {
                                value: days[hover].ideal,
                            }),
                        ]}
                    />
                )}
            </div>
            <table className={cn('text-xs', table ? 'w-full' : 'sr-only')}>
                <caption className="sr-only">
                    {t('sprints.burndown.aria', { name: data.sprint.name })}
                </caption>
                <thead>
                    <tr className="border-b text-muted-foreground">
                        <th className="py-1 text-start font-medium">
                            {t('sprints.burndown.day')}
                        </th>
                        <th className="py-1 text-end font-medium">
                            {t('sprints.burndown.remaining', { unit })}
                        </th>
                        <th className="py-1 text-end font-medium">
                            {t('sprints.burndown.ideal')}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {days.map((d) => (
                        <tr key={d.day} className="border-b last:border-0">
                            <td className="py-1">{dayLabel(d.day)}</td>
                            <td className="py-1 text-end tabular-nums">
                                {d.remaining ?? '—'}
                            </td>
                            <td className="py-1 text-end tabular-nums">
                                {d.ideal}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </figure>
    );
}

/**
 * Velocity (T-502): what each of the last completed sprints committed to
 * and what it finished, with the average finished as a reference line.
 */
export function VelocityChart({ data }: { data: Velocity }) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { ref, width } = useElementWidth<HTMLDivElement>();
    const [hover, setHover] = useState<number | null>(null);
    const [table, setTable] = useState(false);

    const unit = t(`sprints.units.${data.unit}`);
    const sprints = data.sprints;
    const max = Math.max(
        1,
        ...sprints.map((s) => Math.max(s.committed, s.completed)),
    );
    const yTicks = ticks(max);
    const top = yTicks[yTicks.length - 1];
    const plotW = width - PAD.left - PAD.right;
    const plotH = HEIGHT - PAD.top - PAD.bottom;
    const band = plotW / Math.max(1, sprints.length);
    const bar = Math.min(24, Math.max(6, (band - 16) / 2));
    const y = (v: number) => PAD.top + plotH - (v / top) * plotH;
    const center = (i: number) => PAD.left + band * i + band / 2;

    /** A column with a 4px rounded top and a square foot. */
    const column = (left: number, value: number) => {
        const h = Math.max(0, y(0) - y(value));
        const r = Math.min(4, h, bar / 2);

        return h === 0
            ? ''
            : `M${left},${y(0)} V${y(value) + r} Q${left},${y(value)} ${left + r},${y(value)} H${left + bar - r} Q${left + bar},${y(value)} ${left + bar},${y(value) + r} V${y(0)} Z`;
    };

    return (
        <figure className="grid gap-2">
            <div className="flex flex-wrap items-center gap-4 text-xs text-muted-foreground">
                <span className="flex items-center gap-1.5">
                    <LegendKey bar className="bg-muted-foreground/30" />
                    {t('sprints.velocity.committed')}
                </span>
                <span className="flex items-center gap-1.5">
                    <LegendKey bar className="bg-primary" />
                    {t('sprints.velocity.completed')}
                </span>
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
                    aria-label={t('sprints.velocity.aria', { unit })}
                    onMouseLeave={() => setHover(null)}
                >
                    {yTicks.map((v) => (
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
                                x={PAD.left - 6}
                                y={y(v)}
                                dy="0.32em"
                                textAnchor="end"
                                className="fill-muted-foreground text-[10px] tabular-nums"
                            >
                                {v.toLocaleString(locale)}
                            </text>
                        </g>
                    ))}
                    {sprints.map((s, i) => (
                        <g key={s.id}>
                            {hover === i && (
                                <rect
                                    x={PAD.left + band * i + 2}
                                    y={PAD.top}
                                    width={band - 4}
                                    height={plotH}
                                    rx={4}
                                    className="fill-muted/60"
                                />
                            )}
                            <path
                                d={column(center(i) - bar - 1, s.committed)}
                                className="fill-muted-foreground/30"
                            />
                            <path
                                d={column(center(i) + 1, s.completed)}
                                className="fill-primary"
                            />
                            <text
                                x={center(i) + 1 + bar / 2}
                                y={y(s.completed) - 4}
                                textAnchor="middle"
                                className="fill-foreground text-[10px] font-medium tabular-nums"
                            >
                                {s.completed.toLocaleString(locale)}
                            </text>
                            <text
                                x={center(i)}
                                y={HEIGHT - 8}
                                textAnchor="middle"
                                className="fill-muted-foreground text-[10px]"
                            >
                                {s.name.length > 14
                                    ? `${s.name.slice(0, 13)}…`
                                    : s.name}
                            </text>
                            <rect
                                x={PAD.left + band * i}
                                y={PAD.top}
                                width={band}
                                height={plotH}
                                fill="transparent"
                                onMouseEnter={() => setHover(i)}
                            />
                        </g>
                    ))}
                    {data.average !== null && (
                        <g className="pointer-events-none">
                            <line
                                x1={PAD.left}
                                x2={width - PAD.right}
                                y1={y(data.average)}
                                y2={y(data.average)}
                                className="stroke-muted-foreground"
                                strokeWidth={1.5}
                                strokeDasharray={DASH}
                            />
                            <text
                                x={width - PAD.right}
                                y={y(data.average) - 4}
                                textAnchor="end"
                                className="fill-muted-foreground text-[10px]"
                            >
                                {t('sprints.velocity.average', {
                                    value: data.average,
                                })}
                            </text>
                        </g>
                    )}
                </svg>
                {hover !== null && (
                    <Tooltip
                        x={center(hover)}
                        width={width}
                        lines={[
                            sprints[hover].name,
                            t('sprints.velocity.committedValue', {
                                value: sprints[hover].committed,
                                unit,
                            }),
                            t('sprints.velocity.completedValue', {
                                value: sprints[hover].completed,
                                unit,
                            }),
                        ]}
                    />
                )}
            </div>
            <table className={cn('text-xs', table ? 'w-full' : 'sr-only')}>
                <caption className="sr-only">
                    {t('sprints.velocity.aria', { unit })}
                </caption>
                <thead>
                    <tr className="border-b text-muted-foreground">
                        <th className="py-1 text-start font-medium">
                            {t('sprints.velocity.sprint')}
                        </th>
                        <th className="py-1 text-end font-medium">
                            {t('sprints.velocity.committed')}
                        </th>
                        <th className="py-1 text-end font-medium">
                            {t('sprints.velocity.completed')}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {sprints.map((s) => (
                        <tr key={s.id} className="border-b last:border-0">
                            <td className="py-1">{s.name}</td>
                            <td className="py-1 text-end tabular-nums">
                                {s.committed}
                            </td>
                            <td className="py-1 text-end tabular-nums">
                                {s.completed}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </figure>
    );
}
