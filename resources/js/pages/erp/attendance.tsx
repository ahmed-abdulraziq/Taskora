import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    Download,
    House,
    Pencil,
    Plus,
    Settings2,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Cell,
    DataTable,
    Empty,
    ErpPage,
    Facts,
    Field,
    Pill,
    useErpFormat,
    ViewTabs,
} from '@/components/erp/bits';
import { confirmDelete, FormDialog, KEEP } from '@/components/erp/dialogs';
import {
    ClockCard,
    DayPill,
    PersonName,
    useDays,
} from '@/components/erp/people';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { addMonths } from '@/lib/calendar';
import { formatDuration } from '@/lib/duration';
import { index as erpHome } from '@/routes/erp';
import {
    destroy,
    exportMethod,
    index as attendanceIndex,
    setup,
    store,
    update,
} from '@/routes/erp/attendance';
import { index as homeWork } from '@/routes/erp/home';
import type {
    AttendanceDay,
    AttendanceEntry,
    AttendanceTotals,
    ClockNeeds,
    ErpPerson,
} from '@/types';

type View = 'mine' | 'team';
type Props = {
    filters: { view: View; month: string; user: number | null };
    reviews: boolean;
    runs: boolean;
    today: string;
    open: AttendanceEntry | null;
    settings: { enabled: boolean };
    check: ClockNeeds;
    /** What waits for the person's answer. */
    waiting: { home: number; devices: number };
    workHours: { start: string; end: string };
    person: (ErpPerson & { can_edit: boolean }) | null;
    sheet: { days: AttendanceDay[]; totals: AttendanceTotals } | null;
    team:
        | {
              person: ErpPerson;
              totals: AttendanceTotals;
              today: AttendanceDay | null;
          }[]
        | null;
};

/** Everyone's own clock and month, and the months a manager looks after. */
export default function Attendance(props: Props) {
    const { filters, reviews, runs, today, open, settings, person, sheet } =
        props;
    const { t } = useTranslation();
    const { month } = useErpFormat();
    const [editing, setEditing] = useState<{
        day: string;
        entry: AttendanceEntry | null;
    } | null>(null);

    const go = (next: Partial<Props['filters']>) => {
        const query = Object.fromEntries(
            Object.entries({ ...filters, ...next }).filter(([, v]) => v),
        );
        router.get(attendanceIndex.url(), query, { preserveScroll: true });
    };
    const step = (months: number) =>
        go({ month: addMonths(`${filters.month}-01`, months).slice(0, 7) });
    const isThisMonth = filters.month === today.slice(0, 7);

    return (
        <>
            <Head title={t('nav.erpAttendance')} />
            <ErpPage
                title={t('nav.erpAttendance')}
                description={t('erp.attendance.description')}
                actions={
                    <>
                        <Button variant="outline" asChild>
                            <Link href={homeWork()}>
                                <House />
                                {t('erp.home.title')}
                                <Waiting n={props.waiting.home} />
                            </Link>
                        </Button>
                        {runs && (
                            <Button variant="outline" asChild>
                                <Link href={setup()}>
                                    <Settings2 />
                                    {t('erp.attendance.settings')}
                                    <Waiting n={props.waiting.devices} />
                                </Link>
                            </Button>
                        )}
                    </>
                }
            >
                {!settings.enabled && (
                    <Empty
                        title={t('erp.attendance.offTitle')}
                        text={t(
                            runs
                                ? 'erp.attendance.offText'
                                : 'erp.attendance.offTextMember',
                        )}
                    />
                )}
                {settings.enabled &&
                    filters.view === 'mine' &&
                    isThisMonth &&
                    sheet && (
                        <ClockCard
                            open={open}
                            today={
                                sheet.days.find((d) => d.day === today) ?? null
                            }
                            check={props.check}
                        />
                    )}

                <div className="flex flex-wrap items-center gap-2">
                    {reviews && (
                        <ViewTabs
                            views={(['mine', 'team'] as const).map((value) => ({
                                value,
                                label: t(`erp.attendance.views.${value}`),
                            }))}
                            value={filters.view}
                            onChange={(view) => go({ view, user: null })}
                        />
                    )}
                    <div className="flex items-center gap-1">
                        <Button
                            variant="ghost"
                            size="icon"
                            className="size-8"
                            aria-label={t('calendar.previous')}
                            onClick={() => step(-1)}
                        >
                            <ChevronLeft className="rtl:rotate-180" />
                        </Button>
                        <span className="min-w-28 text-center text-sm font-medium">
                            {month(filters.month)}
                        </span>
                        <Button
                            variant="ghost"
                            size="icon"
                            className="size-8"
                            aria-label={t('calendar.next')}
                            disabled={isThisMonth}
                            onClick={() => step(1)}
                        >
                            <ChevronRight className="rtl:rotate-180" />
                        </Button>
                    </div>
                    {filters.view === 'team' && !person && (
                        <Button
                            variant="outline"
                            size="sm"
                            className="ms-auto"
                            asChild
                        >
                            <a
                                href={exportMethod.url(
                                    {},
                                    { query: { month: filters.month } },
                                )}
                            >
                                <Download />
                                {t('erp.attendance.export')}
                            </a>
                        </Button>
                    )}
                    {person?.can_edit && (
                        <Button
                            variant="outline"
                            size="sm"
                            className="ms-auto"
                            onClick={() =>
                                setEditing({
                                    day: isThisMonth
                                        ? today
                                        : `${filters.month}-01`,
                                    entry: null,
                                })
                            }
                        >
                            <Plus />
                            {t('erp.attendance.addTimes')}
                        </Button>
                    )}
                </div>

                {props.team && <Team team={props.team} month={filters.month} />}

                {person && sheet && (
                    <>
                        {filters.view === 'team' && (
                            <div className="flex items-center gap-3">
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="size-8"
                                    aria-label={t('erp.attendance.backToTeam')}
                                    onClick={() => go({ user: null })}
                                >
                                    <ChevronLeft className="rtl:rotate-180" />
                                </Button>
                                <PersonName
                                    person={person}
                                    note={person.department}
                                />
                            </div>
                        )}
                        <Totals totals={sheet.totals} />
                        <Days
                            days={sheet.days.filter((d) => d.day <= today)}
                            canEdit={person.can_edit}
                            onEdit={(entry) =>
                                setEditing({ day: entry.day, entry })
                            }
                        />
                    </>
                )}
            </ErpPage>

            {editing && person && (
                <TimesDialog
                    {...editing}
                    person={person}
                    workHours={props.workHours}
                    today={today}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function Waiting({ n }: { n: number }) {
    return n > 0 ? (
        <span className="rounded-full bg-primary px-1.5 text-xs text-primary-foreground">
            {n}
        </span>
    ) : null;
}

/** Whether a day was worked from home, or will be. */
const atHome = (day: AttendanceDay) =>
    day.entries.length > 0
        ? day.entries[0].from === 'home'
        : day.home && day.status !== 'absent';

function Totals({ totals }: { totals: AttendanceTotals }) {
    const { t } = useTranslation();
    const figures = [
        ['present', totals.present],
        ['late', totals.late],
        ['absent', totals.absent],
        ['onLeave', totals.leave],
        ...(totals.home > 0 ? [['home', totals.home] as const] : []),
        ['hours', formatDuration(totals.seconds)],
    ] as const;

    return (
        <dl className="grid grid-cols-2 gap-3 sm:auto-cols-fr sm:grid-flow-col sm:grid-cols-none">
            {figures.map(([key, value]) => (
                <div key={key} className="rounded-2xl border bg-card p-3">
                    <dt className="text-xs text-muted-foreground">
                        {t(`erp.attendance.${key}`)}
                    </dt>
                    <dd className="text-lg font-semibold tabular-nums">
                        <bdi>{value}</bdi>
                    </dd>
                </div>
            ))}
        </dl>
    );
}

function Team({
    team,
    month,
}: {
    team: NonNullable<Props['team']>;
    month: string;
}) {
    const { t } = useTranslation();

    if (team.length === 0) {
        return <Empty title={t('erp.people.noTeam')} />;
    }

    return (
        <DataTable
            head={[
                { label: t('erp.people.person') },
                { label: t('calendar.today') },
                ...(
                    ['present', 'late', 'absent', 'onLeave', 'hours'] as const
                ).map((key) => ({
                    label: t(`erp.attendance.${key}`),
                    numeric: true,
                })),
            ]}
        >
            {team.map(({ person, totals, today }) => (
                <tr key={person.id}>
                    <Cell className="min-w-52">
                        <Link
                            href={attendanceIndex(
                                {},
                                {
                                    query: {
                                        view: 'team',
                                        month,
                                        user: person.id,
                                    },
                                },
                            )}
                            className="hover:text-primary"
                        >
                            <PersonName
                                person={person}
                                note={person.department}
                            />
                        </Link>
                    </Cell>
                    <Cell>
                        {today && today.status !== 'untracked' ? (
                            <span className="flex flex-wrap gap-1">
                                <DayPill status={today.status} />
                                {atHome(today) && (
                                    <Pill tone="info">
                                        {t('erp.attendance.fromHome')}
                                    </Pill>
                                )}
                            </span>
                        ) : (
                            '—'
                        )}
                    </Cell>
                    <Cell numeric>{totals.present}</Cell>
                    <Cell numeric>
                        <bdi>{totals.late}</bdi>
                    </Cell>
                    <Cell numeric>
                        <span
                            className={
                                totals.absent > 0
                                    ? 'font-semibold text-destructive'
                                    : undefined
                            }
                        >
                            {totals.absent}
                        </span>
                    </Cell>
                    <Cell numeric>{totals.leave}</Cell>
                    <Cell numeric>
                        <bdi>{formatDuration(totals.seconds)}</bdi>
                        {totals.forgotten > 0 && (
                            <p className="text-xs text-amber-700 dark:text-amber-300">
                                {t('erp.attendance.forgottenCount', {
                                    n: totals.forgotten,
                                })}
                            </p>
                        )}
                    </Cell>
                </tr>
            ))}
        </DataTable>
    );
}

/** The month's days up to today, the latest first. */
function Days({
    days,
    canEdit,
    onEdit,
}: {
    days: AttendanceDay[];
    canEdit: boolean;
    onEdit: (entry: AttendanceEntry) => void;
}) {
    const { t } = useTranslation();
    const { weekday, time: clock } = useErpFormat();
    const say = useDays();
    const shown = days
        .filter(
            (d) =>
                d.status !== 'untracked' &&
                d.status !== 'off' &&
                (d.status !== 'upcoming' || d.leave !== null),
        )
        .reverse();

    if (shown.length === 0) {
        return <Empty title={t('erp.attendance.empty')} />;
    }

    return (
        <ul className="divide-y rounded-2xl border bg-card">
            {shown.map((day) => (
                <li
                    key={day.day}
                    className="flex flex-wrap items-start gap-x-4 gap-y-1.5 px-4 py-3"
                >
                    <p className="w-36 shrink-0 text-sm font-medium">
                        {weekday(day.day)}
                    </p>
                    <div className="flex shrink-0 flex-wrap items-center gap-2 sm:w-44">
                        {day.status !== 'upcoming' && (
                            <DayPill status={day.status} />
                        )}
                        {atHome(day) && (
                            <Pill tone="info">
                                {t('erp.attendance.fromHome')}
                            </Pill>
                        )}
                        {day.late_minutes > 0 && (
                            <span className="text-xs text-muted-foreground">
                                {t('erp.attendance.lateBy', {
                                    n: day.late_minutes,
                                })}
                            </span>
                        )}
                        {day.leave && day.leave.days < 1 && (
                            <Pill tone="info">
                                {t('erp.attendance.partLeave', {
                                    days: say(day.leave.days),
                                })}
                            </Pill>
                        )}
                    </div>
                    <div className="me-auto min-w-40 flex-1 space-y-1 text-sm">
                        {day.leave?.days === 1 && (
                            <p className="text-muted-foreground" dir="auto">
                                {day.leave.name}
                            </p>
                        )}
                        {day.holiday && (
                            <p className="text-muted-foreground" dir="auto">
                                {day.holiday}
                            </p>
                        )}
                        {day.entries.map((entry) => (
                            <div
                                key={entry.id}
                                className="flex flex-wrap items-center gap-x-2"
                            >
                                <span className="tabular-nums">
                                    {t('erp.attendance.times', {
                                        in: clock(entry.in),
                                        out: entry.out
                                            ? clock(entry.out)
                                            : t(
                                                  entry.forgotten
                                                      ? 'erp.attendance.noOut'
                                                      : 'erp.attendance.now',
                                              ),
                                    })}
                                </span>
                                {canEdit && (
                                    <EntryActions
                                        entry={entry}
                                        onEdit={() => onEdit(entry)}
                                    />
                                )}
                                {entry.left_elsewhere && (
                                    <Pill tone="warn">
                                        {t('erp.attendance.leftElsewhere')}
                                    </Pill>
                                )}
                                {(entry.place || entry.device) && (
                                    <span className="basis-full text-xs text-muted-foreground">
                                        <Facts
                                            of={[entry.place, entry.device]}
                                        />
                                    </span>
                                )}
                                {(entry.note || entry.edited_by) && (
                                    <span
                                        className="basis-full text-xs text-muted-foreground"
                                        dir="auto"
                                    >
                                        {[
                                            entry.edited_by &&
                                                t('erp.attendance.editedBy', {
                                                    name: entry.edited_by,
                                                }),
                                            entry.note,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                )}
                            </div>
                        ))}
                    </div>
                    {day.seconds > 0 && (
                        <p className="text-sm tabular-nums">
                            <bdi>{formatDuration(day.seconds)}</bdi>
                        </p>
                    )}
                </li>
            ))}
        </ul>
    );
}

function EntryActions({
    entry,
    onEdit,
}: {
    entry: AttendanceEntry;
    onEdit: () => void;
}) {
    const { t } = useTranslation();

    return (
        <span className="flex">
            <Button
                variant="ghost"
                size="icon"
                className="size-7"
                aria-label={t('erp.attendance.editTimes')}
                onClick={onEdit}
            >
                <Pencil className="size-3.5" />
            </Button>
            <Button
                variant="ghost"
                size="icon"
                className="size-7 text-destructive"
                aria-label={t('erp.attendance.deleteTimes')}
                onClick={() =>
                    confirmDelete(
                        t('erp.attendance.confirmDelete'),
                        destroy.url({ attendanceEntry: entry.id }),
                    )
                }
            >
                <Trash2 className="size-3.5" />
            </Button>
        </span>
    );
}

function TimesDialog({
    day,
    entry,
    person,
    workHours,
    today,
    onClose,
}: {
    day: string;
    entry: AttendanceEntry | null;
    person: ErpPerson;
    workHours: Props['workHours'];
    today: string;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({
        user_id: person.id,
        day,
        in: entry?.in ?? workHours.start,
        out: entry ? (entry.out ?? '') : workHours.end,
        note: entry?.note ?? '',
    });
    const options = { ...KEEP, onSuccess: onClose };

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t(
                entry ? 'erp.attendance.editTimes' : 'erp.attendance.addTimes',
            )}
            description={t('erp.attendance.timesHelp', { name: person.name })}
            processing={form.processing}
            onSubmit={() =>
                entry
                    ? form.put(
                          update.url({ attendanceEntry: entry.id }),
                          options,
                      )
                    : form.post(store.url(), options)
            }
            error={form.errors.user_id}
        >
            <div className="grid gap-4 sm:grid-cols-3">
                <Field
                    id="at-day"
                    label={t('erp.leave.day')}
                    error={form.errors.day}
                >
                    <Input
                        id="at-day"
                        type="date"
                        required
                        max={today}
                        value={form.data.day}
                        onChange={(e) => form.setData('day', e.target.value)}
                    />
                </Field>
                <Field
                    id="at-in"
                    label={t('erp.attendance.in')}
                    error={form.errors.in}
                >
                    <Input
                        id="at-in"
                        type="time"
                        required
                        value={form.data.in}
                        onChange={(e) => form.setData('in', e.target.value)}
                    />
                </Field>
                <Field
                    id="at-out"
                    label={t('erp.attendance.out')}
                    error={form.errors.out}
                >
                    <Input
                        id="at-out"
                        type="time"
                        value={form.data.out}
                        onChange={(e) => form.setData('out', e.target.value)}
                    />
                </Field>
            </div>
            <Field
                id="at-note"
                label={t('erp.people.note')}
                error={form.errors.note}
            >
                <Input
                    id="at-note"
                    dir="auto"
                    maxLength={300}
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

Attendance.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpAttendance', href: attendanceIndex() },
    ],
};
