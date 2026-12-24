import { router, useForm } from '@inertiajs/react';
import { House, LogIn, LogOut, MonitorSmartphone } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { Field, Pill, useErpFormat } from '@/components/erp/bits';
import { ACT, FormDialog, KEEP } from '@/components/erp/dialogs';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useInitials } from '@/hooks/use-initials';
import { formatDuration } from '@/lib/duration';
import { daysKey } from '@/lib/leave';
import { locate } from '@/lib/place';
import type { LocateProblem, Whereabouts } from '@/lib/place';
import { cn } from '@/lib/utils';
import { inMethod as clockIn, out as clockOut } from '@/routes/erp/attendance';
import { store as storeDevice } from '@/routes/erp/attendance/devices';
import type {
    AttendanceDay,
    AttendanceEntry,
    AttendanceStatus,
    ClockNeeds,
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
    check,
    className,
}: {
    open: AttendanceEntry | null;
    today: AttendanceDay | null;
    check: ClockNeeds;
    className?: string;
}) {
    const { t } = useTranslation();
    const { time: clock } = useErpFormat();
    const [sending, setSending] = useState(false);
    const [registering, setRegistering] = useState(false);
    const done = today?.entries.filter((entry) => entry.out) ?? [];

    const press = async (fromHome: boolean) => {
        setSending(true);
        let location: Whereabouts | null = null;
        // Leaving works without one, and coming in from home needs none.
        const asks =
            check.asks_location && (open ? open.from === 'office' : !fromHome);

        if (asks) {
            try {
                location = await locate();
            } catch (why) {
                if (!open) {
                    toast.error(
                        t(`erp.attendance.locate.${why as LocateProblem}`),
                    );
                    setSending(false);

                    return;
                }
            }
        }

        router.post(
            open ? clockOut.url() : clockIn.url(),
            location ? { location } : {},
            { ...ACT, onFinish: () => setSending(false) },
        );
    };

    return (
        <section
            className={cn(
                'space-y-3 rounded-2xl border bg-card p-4',
                className,
            )}
        >
            <div className="flex flex-wrap items-center gap-4">
                <div className="me-auto space-y-1">
                    <h2 className="text-base font-semibold">
                        {open
                            ? t('erp.attendance.inSince', {
                                  time: clock(open.in),
                              })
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
                                        : check.home
                                          ? 'erp.attendance.homeToday'
                                          : `erp.attendance.needs.${open ? 'none' : check.mode}`,
                                ))}
                    </p>
                </div>
                {!open && check.home && check.asks_location && (
                    <Button
                        size="lg"
                        variant="ghost"
                        disabled={sending}
                        onClick={() => press(false)}
                    >
                        {t('erp.attendance.atCompany')}
                    </Button>
                )}
                <Button
                    size="lg"
                    variant={open ? 'outline' : 'default'}
                    disabled={sending}
                    onClick={() => press(check.home)}
                >
                    {sending ? (
                        <Spinner />
                    ) : open ? (
                        <LogOut className="rtl:rotate-180" />
                    ) : check.home ? (
                        <House />
                    ) : (
                        <LogIn className="rtl:rotate-180" />
                    )}
                    {t(
                        open
                            ? 'erp.attendance.out'
                            : check.home
                              ? 'erp.attendance.inFromHome'
                              : 'erp.attendance.in',
                    )}
                </Button>
            </div>
            {!open &&
                !check.home &&
                check.uses_device &&
                check.device !== 'approved' && (
                    <p className="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg bg-muted px-3 py-2 text-sm">
                        <MonitorSmartphone className="size-4 shrink-0 text-muted-foreground" />
                        <span className="me-auto">
                            {t(
                                check.device === 'waiting'
                                    ? 'erp.attendance.deviceWaiting'
                                    : 'erp.attendance.deviceUnknown',
                            )}
                        </span>
                        {check.device === null && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => setRegistering(true)}
                            >
                                {t('erp.attendance.askDevice')}
                            </Button>
                        )}
                    </p>
                )}
            {registering && (
                <DeviceDialog
                    forEveryone={false}
                    onClose={() => setRegistering(false)}
                />
            )}
        </section>
    );
}

/** Registers the device this page is open on, or asks for it. */
export function DeviceDialog({
    forEveryone,
    onClose,
}: {
    forEveryone: boolean;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({ name: '', for_everyone: forEveryone });

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t(
                forEveryone
                    ? 'erp.attendance.addDevice'
                    : 'erp.attendance.askDevice',
            )}
            description={t(
                forEveryone
                    ? 'erp.attendance.addDeviceHelp'
                    : 'erp.attendance.askDeviceHelp',
            )}
            submitLabel={forEveryone ? undefined : t('erp.people.send')}
            processing={form.processing}
            onSubmit={() =>
                form.post(storeDevice.url(), { ...KEEP, onSuccess: onClose })
            }
        >
            <Field
                id="dv-name"
                label={t('erp.attendance.deviceName')}
                error={form.errors.name}
                hint={t('erp.attendance.deviceNameHint')}
            >
                <Input
                    id="dv-name"
                    dir="auto"
                    required
                    maxLength={100}
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}
