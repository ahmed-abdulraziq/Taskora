import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Fragment } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useLocale } from '@/hooks/use-locale';
import { formatDay, formatMonth, formatTime, minutesOf } from '@/lib/calendar';
import { formatFullDate, formatMoney } from '@/lib/erp';
import { cn } from '@/lib/utils';
import type { ErpDocumentState, Paginated } from '@/types';

const WEEKDAY: Intl.DateTimeFormatOptions = {
    weekday: 'long',
    day: 'numeric',
    month: 'short',
};

/** Dates in the interface's language. */
export function useErpFormat() {
    const { locale } = useLocale();

    // The ERP writes its numbers in Latin digits in both languages.
    const latin = locale === 'ar' ? 'ar-EG-u-nu-latn' : locale;

    return {
        date: (date: string | null) => formatFullDate(date, locale),
        /** A month given as 2027-03. */
        month: (month: string) => formatMonth(`${month}-01`, latin),
        /** A day with its weekday, inside a month already named. */
        weekday: (day: string) => formatDay(day, latin, WEEKDAY),
        /** The name of an ISO day of the week: 1 is Monday. */
        dayName: (iso: number) =>
            formatDay(`2027-01-${String(iso + 3).padStart(2, '0')}`, latin, {
                weekday: 'long',
            }),
        /** A time given as 09:05. */
        time: (time: string) => formatTime(minutesOf(time), latin),
    };
}

/** An amount that keeps its order inside Arabic text. */
export function Money({
    amount,
    currency,
    className,
}: {
    amount: string | number;
    currency: string;
    className?: string;
}) {
    return (
        <bdi
            dir="ltr"
            className={cn('whitespace-nowrap tabular-nums', className)}
        >
            {formatMoney(amount, currency)}
        </bdi>
    );
}

/**
 * Small facts in one line, each kept whole so a Latin name or a date
 * doesn't reorder an Arabic line.
 */
export function Facts({ of }: { of: (string | null | undefined | false)[] }) {
    return of
        .filter((fact) => !!fact)
        .map((fact, i) => (
            <Fragment key={i}>
                {i > 0 && ' · '}
                <bdi>{fact}</bdi>
            </Fragment>
        ));
}

export function ErpPage({
    title,
    description,
    actions,
    children,
}: {
    title: string;
    description?: ReactNode;
    actions?: ReactNode;
    children: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-5 p-4 md:p-6">
            <div className="flex flex-wrap items-start gap-3">
                <div className="me-auto max-w-3xl space-y-1">
                    <h1 className="text-2xl font-semibold" dir="auto">
                        {title}
                    </h1>
                    {description && (
                        <div className="text-sm text-muted-foreground">
                            {description}
                        </div>
                    )}
                </div>
                {actions && (
                    <div className="flex flex-wrap gap-2">{actions}</div>
                )}
            </div>
            {children}
        </div>
    );
}

export function Panel({
    title,
    action,
    children,
    className,
}: {
    title?: string;
    action?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={cn('min-w-0 rounded-2xl border bg-card p-4', className)}
        >
            {(title || action) && (
                <div className="mb-3 flex items-center gap-2">
                    {title && (
                        <h2 className="me-auto text-base font-semibold">
                            {title}
                        </h2>
                    )}
                    {action}
                </div>
            )}
            {children}
        </section>
    );
}

/** Mine, waiting for me, everyone's: which of a list's rows show. */
export function ViewTabs<View extends string>({
    views,
    value,
    waiting = 0,
    onChange,
}: {
    views: readonly { value: View; label: string }[];
    value: View;
    /** How many wait for the person, next to "review". */
    waiting?: number;
    onChange: (view: View) => void;
}) {
    return (
        <div className="flex gap-1 rounded-lg bg-muted p-1">
            {views.map((view) => (
                <button
                    key={view.value}
                    type="button"
                    aria-pressed={value === view.value}
                    onClick={() => onChange(view.value)}
                    className={cn(
                        'rounded-md px-3 py-1 text-sm font-medium',
                        value === view.value
                            ? 'bg-background shadow-xs'
                            : 'text-muted-foreground',
                    )}
                >
                    {view.label}
                    {view.value === 'review' && waiting > 0 && (
                        <span className="ms-1.5 rounded-full bg-primary px-1.5 text-xs text-primary-foreground">
                            {waiting}
                        </span>
                    )}
                </button>
            ))}
        </div>
    );
}

export function Field({
    id,
    label,
    error,
    hint,
    children,
    className,
}: {
    id: string;
    label: string;
    error?: string;
    hint?: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('grid content-start gap-1.5', className)}>
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

const TONES = {
    neutral: 'bg-muted text-muted-foreground',
    info: 'bg-blue-500/15 text-blue-700 dark:text-blue-300',
    good: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
    warn: 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
    bad: 'bg-red-500/15 text-red-700 dark:text-red-300',
};

export function Pill({
    tone,
    children,
}: {
    tone: keyof typeof TONES;
    children: ReactNode;
}) {
    return (
        <span
            className={cn(
                'inline-flex w-fit items-center rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                TONES[tone],
            )}
        >
            {children}
        </span>
    );
}

const STATE_TONES: Record<ErpDocumentState, keyof typeof TONES> = {
    draft: 'neutral',
    issued: 'info',
    accepted: 'good',
    rejected: 'bad',
    expired: 'warn',
    partial: 'warn',
    paid: 'good',
    overdue: 'bad',
    void: 'neutral',
};

export function StatePill({ state }: { state: ErpDocumentState }) {
    const { t } = useTranslation();

    return <Pill tone={STATE_TONES[state]}>{t(`erp.states.${state}`)}</Pill>;
}

export function Pager({ page }: { page: Paginated<unknown> }) {
    const { t } = useTranslation();

    if (page.last_page <= 1) {
        return null;
    }

    return (
        <nav className="flex items-center justify-center gap-3 text-sm">
            <Button
                variant="outline"
                size="sm"
                disabled={!page.prev_page_url}
                asChild={!!page.prev_page_url}
            >
                {page.prev_page_url ? (
                    <Link href={page.prev_page_url} preserveScroll>
                        <ChevronLeft className="rtl:rotate-180" />
                        {t('erp.pager.newer')}
                    </Link>
                ) : (
                    <span>{t('erp.pager.newer')}</span>
                )}
            </Button>
            <span className="text-muted-foreground tabular-nums">
                {t('erp.pager.page', {
                    n: page.current_page,
                    of: page.last_page,
                })}
            </span>
            <Button
                variant="outline"
                size="sm"
                disabled={!page.next_page_url}
                asChild={!!page.next_page_url}
            >
                {page.next_page_url ? (
                    <Link href={page.next_page_url} preserveScroll>
                        {t('erp.pager.older')}
                        <ChevronRight className="rtl:rotate-180" />
                    </Link>
                ) : (
                    <span>{t('erp.pager.older')}</span>
                )}
            </Button>
        </nav>
    );
}

export function Empty({
    title,
    text,
    action,
}: {
    title: string;
    text?: string;
    action?: ReactNode;
}) {
    return (
        <div className="flex flex-col items-center gap-2 rounded-2xl border border-dashed p-10 text-center">
            <p className="font-medium">{title}</p>
            {text && (
                <p className="max-w-md text-sm text-muted-foreground">{text}</p>
            )}
            {action}
        </div>
    );
}

/** A table that scrolls sideways on a phone instead of the page. */
export function DataTable({
    head,
    children,
    foot,
}: {
    head: { label: string; numeric?: boolean }[];
    children: ReactNode;
    foot?: ReactNode;
}) {
    return (
        <div className="overflow-x-auto rounded-2xl border bg-card">
            <table className="w-full text-sm">
                <thead className="border-b bg-muted/40 text-xs text-muted-foreground">
                    <tr>
                        {head.map((column, i) => (
                            <th
                                key={i}
                                className={cn(
                                    'px-4 py-2.5 font-medium whitespace-nowrap',
                                    column.numeric ? 'text-end' : 'text-start',
                                )}
                            >
                                {column.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y">{children}</tbody>
                {foot && (
                    <tfoot className="border-t bg-muted/40 font-semibold">
                        {foot}
                    </tfoot>
                )}
            </table>
        </div>
    );
}

export function Cell({
    numeric = false,
    className,
    children,
}: {
    numeric?: boolean;
    className?: string;
    children?: ReactNode;
}) {
    return (
        <td
            className={cn(
                'px-4 py-2.5',
                numeric && 'text-end whitespace-nowrap tabular-nums',
                className,
            )}
        >
            {children}
        </td>
    );
}
