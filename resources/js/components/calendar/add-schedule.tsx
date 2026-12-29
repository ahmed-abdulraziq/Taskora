import { CalendarClock, CheckSquare, Flag, Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    MilestoneDialog,
    type MilestoneProject,
} from '@/components/calendar/milestone-dialog';
import { MeetingFormDialog } from '@/components/meetings/meeting-form-dialog';
import { NewTaskDialog } from '@/components/projects/new-task-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useLocale } from '@/hooks/use-locale';
import { formatDay } from '@/lib/calendar';
import type { MeetingFormOptions } from '@/types';

export type ScheduleKind = 'meeting' | 'milestone' | 'task';

const ICONS = { meeting: CalendarClock, milestone: Flag, task: CheckSquare };

type Options = {
    /** Projects whose tasks the person edits: tasks and milestones go there. */
    projects: MilestoneProject[];
    /** What the meeting form needs; without it, no meetings. */
    meetingForm?: MeetingFormOptions | null;
    /** The project to start with, as on a project's Timeline. */
    projectId?: number | null;
    /** The day to start with when none is picked. */
    defaultDate: string;
};

/**
 * Add Schedule (T-301): a meeting, a milestone or a task with a due date,
 * on a chosen day. `start` opens it; with no kind it first asks which.
 */
export function useAddSchedule({
    projects,
    meetingForm,
    projectId,
    defaultDate,
}: Options) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [choosing, setChoosing] = useState(false);
    const [kind, setKind] = useState<ScheduleKind | null>(null);
    const [date, setDate] = useState(defaultDate);

    const kinds: ScheduleKind[] = [
        ...(meetingForm?.canOrganize ? (['meeting'] as const) : []),
        ...(projects.length > 0 ? (['milestone', 'task'] as const) : []),
    ];
    const project = projects.find((p) => p.id === projectId);

    const start = (day?: string, chosen?: ScheduleKind) => {
        setDate(day ?? defaultDate);

        if (chosen) {
            setKind(chosen);
        } else if (kinds.length === 1) {
            setKind(kinds[0]);
        } else if (kinds.length > 1) {
            setChoosing(true);
        }
    };

    const close = (open: boolean) => {
        if (!open) {
            setKind(null);
        }
    };

    const element = (
        <>
            <Dialog open={choosing} onOpenChange={setChoosing}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('calendar.chooseTitle')}</DialogTitle>
                        <DialogDescription>
                            {t('calendar.chooseDescription', {
                                date: formatDay(date, locale, {
                                    weekday: 'long',
                                    day: 'numeric',
                                    month: 'long',
                                }),
                            })}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        {kinds.map((k) => {
                            const Icon = ICONS[k];

                            return (
                                <button
                                    key={k}
                                    type="button"
                                    className="flex items-start gap-3 rounded-xl border p-3 text-start hover:bg-muted"
                                    onClick={() => {
                                        setChoosing(false);
                                        setKind(k);
                                    }}
                                >
                                    <Icon className="mt-0.5 size-5 text-primary" />
                                    <span>
                                        <span className="block text-sm font-medium">
                                            {t(`calendar.kinds.${k}`)}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            {t(`calendar.kindHelp.${k}`)}
                                        </span>
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                </DialogContent>
            </Dialog>

            {meetingForm && (
                <MeetingFormDialog
                    open={kind === 'meeting'}
                    onOpenChange={close}
                    people={meetingForm.people}
                    projects={meetingForm.projects}
                    providers={meetingForm.providers}
                    defaultProvider={meetingForm.defaultProvider}
                    timezone={meetingForm.timezone}
                    projectId={projectId}
                    startsAt={`${date}T10:00`}
                />
            )}
            <MilestoneDialog
                open={kind === 'milestone'}
                onOpenChange={close}
                projects={projects}
                projectId={projectId}
                date={date}
            />
            <NewTaskDialog
                open={kind === 'task'}
                onOpenChange={close}
                projects={projects}
                projectKey={project?.key}
                dueOn={date}
            />
        </>
    );

    return { start, kinds, element };
}

/**
 * The Add Schedule button: a menu of what can be added.
 */
export function AddScheduleButton({
    kinds,
    onPick,
}: {
    kinds: ScheduleKind[];
    onPick: (kind: ScheduleKind) => void;
}) {
    const { t } = useTranslation();

    if (kinds.length === 0) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button>
                    <Plus className="size-4" />
                    {t('calendar.addSchedule')}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {kinds.map((k) => {
                    const Icon = ICONS[k];

                    return (
                        <DropdownMenuItem key={k} onSelect={() => onPick(k)}>
                            <Icon className="size-4" />
                            {t(`calendar.kinds.${k}`)}
                        </DropdownMenuItem>
                    );
                })}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
