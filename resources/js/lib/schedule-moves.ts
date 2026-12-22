import { router } from '@inertiajs/react';
import { addDays, minutesOf, shiftTask, timeOf } from '@/lib/calendar';
import { toLocalInput } from '@/lib/meetings';
import { update as updateMeeting } from '@/routes/meetings';
import { update as updateMilestone } from '@/routes/projects/milestones';
import { update as updateTask } from '@/routes/tasks';
import type { CalendarMeeting, CalendarMilestone, CalendarTask } from '@/types';

const OPTIONS = { preserveScroll: true, preserveState: true } as const;

/**
 * A wall-clock start in the company's time zone, moved by some minutes
 * ("2026-12-20T10:00" + 90 = "2026-12-20T11:30").
 */
export function movedStart(
    startsAt: string,
    timezone: string,
    minutes: number,
): string {
    const local = toLocalInput(startsAt, timezone);
    const total = minutesOf(local.slice(11)) + minutes;
    const days = Math.floor(total / 1440);

    return `${addDays(local.slice(0, 10), days)}T${timeOf(total - days * 1440)}`;
}

/**
 * Saves an item dragged on the Calendar or the Timeline (T-302): tasks
 * and milestones move by days, meetings by minutes. Only the one meeting
 * moves, not the rest of its series.
 */
export const moves = {
    task(task: CalendarTask, days: number) {
        router.patch(
            updateTask.url({ task: task.id }),
            shiftTask(task, days),
            OPTIONS,
        );
    },
    milestone(milestone: CalendarMilestone, days: number) {
        router.patch(
            updateMilestone.url({
                project: milestone.project.key,
                milestone: milestone.id,
            }),
            { due_on: addDays(milestone.due_on, days) },
            OPTIONS,
        );
    },
    meeting(meeting: CalendarMeeting, timezone: string, minutes: number) {
        router.patch(
            updateMeeting.url({ meeting: meeting.id }),
            {
                starts_at: movedStart(meeting.starts_at, timezone, minutes),
                scope: 'one',
            },
            OPTIONS,
        );
    },
};
