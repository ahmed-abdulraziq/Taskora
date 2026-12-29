import { router, useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useLocale } from '@/hooks/use-locale';
import { addDays, formatDay } from '@/lib/calendar';
import {
    complete,
    destroy,
    start,
    store,
    update,
} from '@/routes/projects/sprints';
import type { Sprint, SprintWithTasks } from '@/types';

/** A sprint runs two weeks unless told otherwise. */
const SPRINT_DAYS = 14;
const SHORT_DATE: Intl.DateTimeFormatOptions = {
    day: 'numeric',
    month: 'short',
};

/**
 * Planning a sprint, or changing one (T-501): its name, goal and dates.
 * A running sprint keeps the day it started.
 */
export function SprintDialog({
    open,
    onOpenChange,
    projectKey,
    sprint,
    suggestion,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    projectKey: string;
    sprint?: Sprint | null;
    /** A name and first day for a new sprint. */
    suggestion: { name: string; starts_on: string };
}) {
    const { t } = useTranslation();
    const editing = !!sprint;

    const initial = () => ({
        name: sprint?.name ?? suggestion.name,
        goal: sprint?.goal ?? '',
        starts_on: sprint?.starts_on ?? suggestion.starts_on,
        ends_on:
            sprint?.ends_on ?? addDays(suggestion.starts_on, SPRINT_DAYS - 1),
    });

    const form = useForm(initial());

    useEffect(() => {
        if (open) {
            form.setData(initial());
            form.clearErrors();
        }
        // Only when the dialog opens.
    }, [open]);

    const running = sprint?.status === 'active';

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            name: data.name,
            goal: data.goal || null,
            ...(running ? {} : { starts_on: data.starts_on }),
            ends_on: data.ends_on,
        }));

        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        if (sprint) {
            form.patch(
                update.url({ project: projectKey, sprint: sprint.id }),
                options,
            );
        } else {
            form.post(store.url({ project: projectKey }), options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {editing ? t('sprints.edit') : t('sprints.new')}
                    </DialogTitle>
                    <DialogDescription>
                        {t('sprints.dialogDescription')}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-1">
                        <Label htmlFor="sprint-name">{t('sprints.name')}</Label>
                        <Input
                            id="sprint-name"
                            required
                            autoFocus
                            maxLength={120}
                            dir="auto"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-1">
                            <Label htmlFor="sprint-starts">
                                {t('sprints.startsOn')}
                            </Label>
                            <Input
                                id="sprint-starts"
                                type="date"
                                required
                                disabled={running}
                                value={form.data.starts_on}
                                onChange={(e) =>
                                    form.setData('starts_on', e.target.value)
                                }
                            />
                            <InputError message={form.errors.starts_on} />
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="sprint-ends">
                                {t('sprints.endsOn')}
                            </Label>
                            <Input
                                id="sprint-ends"
                                type="date"
                                required
                                min={form.data.starts_on}
                                value={form.data.ends_on}
                                onChange={(e) =>
                                    form.setData('ends_on', e.target.value)
                                }
                            />
                            <InputError message={form.errors.ends_on} />
                        </div>
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="sprint-goal">{t('sprints.goal')}</Label>
                        <Textarea
                            id="sprint-goal"
                            rows={2}
                            maxLength={500}
                            dir="auto"
                            placeholder={t('sprints.goalPlaceholder')}
                            value={form.data.goal}
                            onChange={(e) =>
                                form.setData('goal', e.target.value)
                            }
                        />
                        <InputError message={form.errors.goal} />
                    </div>
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {editing ? t('sprints.save') : t('sprints.create')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Starting a planned sprint: it starts today, and what it holds now is
 * what it commits to. The end date can still change here.
 */
export function StartSprintDialog({
    sprint,
    projectKey,
    today,
    onOpenChange,
}: {
    sprint: SprintWithTasks | null;
    projectKey: string;
    today: string;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const form = useForm({ ends_on: sprint?.ends_on ?? today });

    useEffect(() => {
        if (sprint) {
            form.setData({
                ends_on: sprint.ends_on < today ? today : sprint.ends_on,
            });
            form.clearErrors();
        }
        // Only when it opens on a sprint.
    }, [sprint?.id]);

    if (!sprint) {
        return null;
    }

    const points = sprint.tasks.reduce((n, x) => n + (x.story_points ?? 0), 0);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(start.url({ project: projectKey, sprint: sprint.id }), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {t('sprints.startTitle', { name: sprint.name })}
                    </DialogTitle>
                    <DialogDescription>
                        {t('sprints.startDescription', {
                            count: sprint.tasks.length,
                            points,
                            day: formatDay(today, locale, SHORT_DATE),
                        })}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-1">
                        <Label htmlFor="start-ends">
                            {t('sprints.endsOn')}
                        </Label>
                        <Input
                            id="start-ends"
                            type="date"
                            required
                            min={today}
                            value={form.data.ends_on}
                            onChange={(e) =>
                                form.setData('ends_on', e.target.value)
                            }
                        />
                        <InputError
                            message={
                                form.errors.ends_on ??
                                (form.errors as Record<string, string>).sprint
                            }
                        />
                    </div>
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {t('sprints.start')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Completing the running sprint: how much got done, and where the
 * unfinished tasks go: a planned sprint or the backlog.
 */
export function CompleteSprintDialog({
    sprint,
    projectKey,
    planned,
    onOpenChange,
}: {
    sprint: SprintWithTasks | null;
    projectKey: string;
    planned: Sprint[];
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();
    const form = useForm({ move_to: '' });

    useEffect(() => {
        if (sprint) {
            form.setData({ move_to: planned[0] ? String(planned[0].id) : '' });
            form.clearErrors();
        }
        // Only when it opens on a sprint.
    }, [sprint?.id]);

    if (!sprint) {
        return null;
    }

    const done = sprint.tasks.filter((x) => x.is_done).length;
    const open = sprint.tasks.length - done;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            move_to: data.move_to ? Number(data.move_to) : null,
        }));
        form.post(complete.url({ project: projectKey, sprint: sprint.id }), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {t('sprints.completeTitle', { name: sprint.name })}
                    </DialogTitle>
                    <DialogDescription>
                        {t('sprints.completeDescription', {
                            done,
                            count: sprint.tasks.length,
                        })}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    {open > 0 && (
                        <div className="grid gap-1">
                            <Label htmlFor="complete-move">
                                {t('sprints.moveUnfinished', { count: open })}
                            </Label>
                            <NativeSelect
                                id="complete-move"
                                value={form.data.move_to}
                                onChange={(e) =>
                                    form.setData('move_to', e.target.value)
                                }
                            >
                                {planned.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name}
                                    </option>
                                ))}
                                <option value="">{t('sprints.backlog')}</option>
                            </NativeSelect>
                            <InputError message={form.errors.move_to} />
                        </div>
                    )}
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {t('sprints.complete')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Deletes a planned sprint after asking; its tasks go back to the backlog. */
export function deleteSprint(
    projectKey: string,
    sprint: Sprint,
    confirmText: string,
) {
    if (!window.confirm(confirmText)) {
        return;
    }

    router.delete(destroy.url({ project: projectKey, sprint: sprint.id }), {
        preserveScroll: true,
    });
}
