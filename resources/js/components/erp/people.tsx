import { router } from '@inertiajs/react';
import { LogIn, LogOut } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Pill, useErpFormat } from '@/components/erp/bits';
import { ACT } from '@/components/erp/dialogs';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/hooks/use-initials';
import { formatDuration } from '@/lib/duration';
import { daysKey } from '@/lib/leave';
import { cn } from '@/lib/utils';
import { inMethod as clockIn, out as clockOut } from '@/routes/erp/attendance';
import type {
    AttendanceDay,
    AttendanceEntry,
    AttendanceStatus,
    LeaveBalance,
    LeaveStatus,
} from '@/types';

/** A number of days in words: "3 days", "half a day". */
export function useDays() {
    const { t } = useTranslation();

    return (days: number) => t(`erp.people.days.${daysKey(days)}`, { n: days });
}

export function PersonName({
    person,
    note,
}: {
    person: { name: string; avatar_url: string | null };
    note?: string | null;
}) {
    const initials = useInitials();

    return (
        <span className="flex min-w-0 items-center gap-2.5">
            <Avatar className="size-8 shrink-0">
                <AvatarImage src={person.avatar_url ?? undefined} alt="" />
                <AvatarFallback className="text-xs">
                    {initials(person.name)}
                </AvatarFallback>
            </Avatar>
            <span className="grid min-w-0 text-start">
                <span className="truncate font-medium" dir="auto">
                    {person.name}
                </span>
                {note && (
                    <span className="truncate text-xs text-muted-foreground">
                        {note}
                    </span>
                )}
            </span>
        </span>
    );
}

const LEAVE_TONES = {
    submitted: 'warn',
    approved: 'good',
    rejected: 'bad',
    cancelled: 'neutral',
} as const;

export function LeavePill({ status }: { status: LeaveStatus }) {
    const { t } = useTranslation();

    return (
        <Pill tone={LEAVE_TONES[status]}>
            {t(`erp.leave.states.${status}`)}
        </Pill>
    );
}

const DAY_TONES: Record<
    AttendanceStatus,
    'good' | 'warn' | 'bad' | 'info' | 'neutral'
> = {
    present: 'good',
    late: 'warn',
    absent: 'bad',
    leave: 'info',
    holiday: 'neutral',
    off: 'neutral',
    upcoming: 'neutral',
    untracked: 'neutral',
};

export function DayPill({ status }: { status: AttendanceStatus }) {
    const { t } = useTranslation();

    return (
        <Pill tone={DAY_TONES[status]}>
            {t(`erp.attendance.states.${status}`)}
        </Pill>
    );
}

/** What is left of a leave type, with a bar of what is gone. */
export function BalanceBar({
    name,
    balance,
}: {
    name: string;
    balance: LeaveBalance;
}) {
    const { t } = useTranslation();
    const days = useDays();
    const { total, left, used, waiting } = balance;
    const share = (part: number) =>
        total ? `${Math.min(100, (part / total) * 100)}%` : '0%';

    return (
        <div className="grid gap-1.5">
            <div className="flex items-baseline justify-between gap-3 text-sm">
                <span className="truncate font-medium" dir="auto">
                    {name}
                </span>
                <span className="shrink-0">
                    {left === null
                        ? t('erp.leave.noLimit')
                        : t('erp.leave.leftOf', {
                              left: days(left),
                              total,
                          })}
                </span>
            </div>
            {total !== null && (
                <div className="flex h-1.5 overflow-hidden rounded-full bg-muted">
                    <div
                        className="bg-primary"
                        style={{ width: share(used) }}
                    />
                    <div
                        className="bg-primary/40"
                        style={{ width: share(waiting) }}
                    />
                </div>
            )}
            {(used > 0 || waiting > 0) && (
                <p className="text-xs text-muted-foreground">
                    {[
                        used > 0 && t('erp.leave.used', { days: days(used) }),
                        waiting > 0 &&
                            t('erp.leave.waitingDays', { days: days(waiting) }),
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                </p>
            )}
        </div>
    );
}

/** Coming in and leaving, with today's times so far. */
export function ClockCard({
    open,
    today,
    className,
}: {
    open: AttendanceEntry | null;
    today: AttendanceDay | null;
    className?: string;
}) {
    const { t } = useTranslation();
    const { time: clock } = useErpFormat();
    const [sending, setSending] = useState(false);
    const press = () =>
        router.post(
            open ? clockOut.url() : clockIn.url(),
            {},
            {
                ...ACT,
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
            },
        );
    const done = today?.entries.filter((entry) => entry.out) ?? [];

    return (
        <section
            className={cn(
                'flex flex-wrap items-center gap-4 rounded-2xl border bg-card p-4',
                className,
            )}
        >
            <div className="me-auto space-y-1">
                <h2 className="text-base font-semibold">
                    {open
                        ? t('erp.attendance.inSince', { time: clock(open.in) })
                        : t(
                              done.length > 0
                                  ? 'erp.attendance.outNow'
                                  : 'erp.attendance.notYet',
                          )}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {done.length > 0
                        ? t('erp.attendance.doneToday', {
                              time: formatDuration(today?.seconds ?? 0),
                          })
                        : today?.leave
                          ? t('erp.attendance.onLeaveToday')
                          : (today?.holiday ??
                            t(
                                today?.status === 'off'
                                    ? 'erp.attendance.offToday'
                                    : 'erp.attendance.clockHelp',
                            ))}
                </p>
            </div>
            <Button
                size="lg"
                variant={open ? 'outline' : 'default'}
                disabled={sending}
                onClick={press}
            >
                {open ? (
                    <LogOut className="rtl:rotate-180" />
                ) : (
                    <LogIn className="rtl:rotate-180" />
                )}
                {t(open ? 'erp.attendance.out' : 'erp.attendance.in')}
            </Button>
        </section>
    );
}
