import { Head, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    AddScheduleButton,
    useAddSchedule,
} from '@/components/calendar/add-schedule';
import { MilestoneDialog } from '@/components/calendar/milestone-dialog';
import { MonthGrid } from '@/components/calendar/month-grid';
import { NativeSelect } from '@/components/native-select';
import { TaskDrawer } from '@/components/projects/task-drawer';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useTaskDrawer } from '@/hooks/use-task-drawer';
import { useLocale } from '@/hooks/use-locale';
import { addDays, addMonths, formatDay, formatMonth } from '@/lib/calendar';
import { dashboard as companyDashboard } from '@/routes/company';
import { index } from '@/routes/calendar';
import { timeline } from '@/routes/projects';
import type {
    CalendarFeed,
    CalendarMilestone,
    MeetingFormOptions,
    TaskDrawerData,
    WorkHours,
} from '@/types';

const VIEWS = ['month', 'week'] as const;

type Props = {
    view: 'month' | 'week';
    date: string;
    from: string;
    to: string;
    today: string;
    weekStartsOn: number;
    workWeek: number[];
    holidays: Record<string, string>;
    leave: Record<string, string[]>;
    workHours: WorkHours;
    filters: { project: number | null; mine: boolean };
    feed: CalendarFeed;
    editableProjectIds: number[];
    meetingForm: MeetingFormOptions;
    drawer: TaskDrawerData | null;
};

/**
 * The Calendar (T-303): a month or a week of the meetings, task due dates
 * and milestones the person can see, filtered by project, with Add
 * Schedule (T-301) on any day.
 */
export default function CalendarPage({
    view,
    date,
    from,
    to,
    today,
    weekStartsOn,
    workWeek,
    holidays,
    leave,
    filters,
    feed,
    editableProjectIds,
    meetingForm,
    drawer,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const taskDrawer = useTaskDrawer();
    const [milestone, setMilestone] = useState<CalendarMilestone | null>(null);

    const projects = meetingForm.projects;
    const editable = projects.filter((p) => editableProjectIds.includes(p.id));
    const schedule = useAddSchedule({
        projects: editable,
        meetingForm,
        projectId: filters.project,
        defaultDate: date,
    });

    const go = (
        changes: Partial<{
            view: Props['view'];
            date: string;
            project: number | null;
            mine: boolean;
        }>,
    ) => {
        const next = { view, date, ...filters, ...changes };
        const query: Record<string, string | number> = {};

        if (next.view !== 'month') {
            query.view = next.view;
        }

        if (next.date !== today) {
            query.date = next.date;
        }

        if (next.project) {
            query.project = next.project;
        }

        if (next.mine) {
            query.mine = 1;
        }

        router.get(
            index.url({}, { query }),
            {},
            { preserveState: true, preserveScroll: true },
        );
    };

    const step = (direction: 1 | -1) =>
        go({
            date:
                view === 'month'
                    ? addMonths(date, direction)
                    : addDays(date, 7 * direction),
        });

    const heading =
        view === 'month'
            ? formatMonth(date, locale)
            : `${formatDay(from, locale, { day: 'numeric', month: 'short' })} – ${formatDay(to, locale, { day: 'numeric', month: 'short', year: 'numeric' })}`;

    return (
        <>
            <Head title={t('calendar.title')} />
            <div className="flex min-w-0 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-start gap-3">
                    <div className="me-auto">
                        <h1 className="text-2xl font-semibold">
                            {t('calendar.title')}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {t('calendar.description')}
                        </p>
                    </div>
                    <AddScheduleButton
                        kinds={schedule.kinds}
                        onPick={(kind) => schedule.start(date, kind)}
                    />
                </div>

                <div className="flex flex-wrap items-center gap-2 rounded-2xl border bg-card p-3">
                    <div className="flex items-center gap-1">
                        <Button
                            variant="ghost"
                            size="icon"
                            className="size-8"
                            aria-label={t('calendar.previous')}
                            onClick={() => step(-1)}
                        >
                            <ChevronLeft className="size-4 rtl:rotate-180" />
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => go({ date: today })}
                        >
                            {t('calendar.today')}
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon"
                            className="size-8"
                            aria-label={t('calendar.next')}
                            onClick={() => step(1)}
                        >
                            <ChevronRight className="size-4 rtl:rotate-180" />
                        </Button>
                    </div>
                    <h2 className="me-auto text-lg font-semibold">{heading}</h2>
                    <NativeSelect
                        value={filters.project ?? ''}
                        onChange={(e) =>
                            go({
                                project: e.target.value
                                    ? Number(e.target.value)
                                    : null,
                            })
                        }
                        aria-label={t('milestones.project')}
                        className="w-auto"
                    >
                        <option value="">{t('calendar.allProjects')}</option>
                        {projects.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.name}
                            </option>
                        ))}
                    </NativeSelect>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={filters.mine}
                            onCheckedChange={(on) => go({ mine: on === true })}
                        />
                        {t('calendar.onlyMine')}
                    </label>
                    <div
                        className="flex rounded-md border p-0.5 text-sm"
                        role="group"
                    >
                        {VIEWS.map((mode) => (
                            <button
                                key={mode}
                                type="button"
                                aria-pressed={view === mode}
                                className={
                                    view === mode
                                        ? 'rounded bg-muted px-2.5 py-1 font-medium'
                                        : 'rounded px-2.5 py-1 text-muted-foreground hover:text-foreground'
                                }
                                onClick={() => go({ view: mode })}
                            >
                                {t(`calendar.${mode}`)}
                            </button>
                        ))}
                    </div>
                </div>

                <MonthGrid
                    from={from}
                    to={to}
                    month={date}
                    today={today}
                    weekStartsOn={weekStartsOn}
                    workWeek={workWeek}
                    holidays={holidays}
                    leave={leave}
                    timezone={meetingForm.timezone}
                    feed={feed}
                    tall={view === 'week'}
                    onOpenTask={taskDrawer.open}
                    onOpenMilestone={(m) =>
                        m.can_edit
                            ? setMilestone(m)
                            : router.visit(
                                  timeline.url(
                                      { project: m.project.key },
                                      { query: { date: m.due_on } },
                                  ),
                              )
                    }
                    onAdd={
                        schedule.kinds.length > 0
                            ? (day) => schedule.start(day)
                            : undefined
                    }
                    onShowDay={(day) => go({ view: 'week', date: day })}
                />
                <p className="text-xs text-muted-foreground">
                    {t('calendar.dragHint')}
                </p>
            </div>

            {schedule.element}
            <MilestoneDialog
                open={milestone !== null}
                onOpenChange={(open) => !open && setMilestone(null)}
                projects={editable}
                milestone={milestone}
            />
            <TaskDrawer data={drawer} />
        </>
    );
}

CalendarPage.layout = {
    breadcrumbs: [
        { title: 'nav.dashboard', href: companyDashboard() },
        { title: 'nav.calendar', href: index() },
    ],
};
