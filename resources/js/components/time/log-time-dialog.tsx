import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { parseDuration } from '@/lib/duration';
import { store } from '@/routes/time/entries';
import type { TaskOption } from '@/types';

/** Today on this device, as Y-m-d. */
export function localToday(): string {
    const now = new Date();
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

/**
 * Add time by hand (T-203): a task, a day, how long, a note and whether it
 * is billable. With `taskId` the task is fixed (from the task drawer).
 */
export function LogTimeDialog({
    open,
    onOpenChange,
    tasks = [],
    taskId,
    day,
    defaultBillable = false,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    tasks?: TaskOption[];
    taskId?: number;
    day: string;
    /** Whether new time starts billable, when the task is fixed. */
    defaultBillable?: boolean;
}) {
    const { t } = useTranslation();
    const form = useForm({
        task_id: taskId ? String(taskId) : '',
        spent_on: day,
        duration: '',
        note: '',
        billable: defaultBillable,
    });
    const minutes = parseDuration(form.data.duration);
    // Billable by default when the task's project is (T-508).
    const billableFor = (id: string) =>
        taskId
            ? defaultBillable
            : (tasks.find((task) => String(task.id) === id)?.billable ?? false);

    useEffect(() => {
        if (open) {
            form.clearErrors();
            form.setData((data) => {
                const id = taskId
                    ? String(taskId)
                    : data.task_id || String(tasks[0]?.id ?? '');

                return {
                    ...data,
                    task_id: id,
                    spent_on: day,
                    billable: billableFor(id),
                };
            });
        }
        // Only when the dialog opens.
    }, [open, taskId, day]);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (!minutes) {
            form.setError('duration', t('time.invalidDuration'));

            return;
        }

        form.transform((data) => ({
            task_id: Number(data.task_id),
            spent_on: data.spent_on,
            minutes,
            note: data.note || null,
            billable: data.billable,
        }));
        form.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('duration', 'note');
                onOpenChange(false);
            },
        });
    };

    const errors = form.errors as Record<string, string | undefined>;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('time.addManual')}</DialogTitle>
                    <DialogDescription>
                        {t('time.addManualHint')}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    {!taskId && (
                        <div className="grid gap-2">
                            <Label htmlFor="log-task">{t('time.task')}</Label>
                            <NativeSelect
                                id="log-task"
                                value={form.data.task_id}
                                onChange={(e) =>
                                    form.setData((data) => ({
                                        ...data,
                                        task_id: e.target.value,
                                        billable: billableFor(e.target.value),
                                    }))
                                }
                                required
                            >
                                {tasks.map((task) => (
                                    <option key={task.id} value={task.id}>
                                        {task.ref} · {task.title}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={errors.task_id} />
                        </div>
                    )}
                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="log-day">{t('time.day')}</Label>
                            <Input
                                id="log-day"
                                type="date"
                                value={form.data.spent_on}
                                onChange={(e) =>
                                    form.setData('spent_on', e.target.value)
                                }
                                required
                            />
                            <InputError message={errors.spent_on} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="log-duration">
                                {t('time.duration')}
                            </Label>
                            <Input
                                id="log-duration"
                                value={form.data.duration}
                                onChange={(e) =>
                                    form.setData('duration', e.target.value)
                                }
                                placeholder={t('time.durationPlaceholder')}
                                inputMode="decimal"
                                dir="ltr"
                                required
                            />
                            <InputError
                                message={errors.minutes ?? errors.duration}
                            />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="log-note">{t('time.note')}</Label>
                        <Input
                            id="log-note"
                            value={form.data.note}
                            onChange={(e) =>
                                form.setData('note', e.target.value)
                            }
                            dir="auto"
                            maxLength={500}
                        />
                    </div>
                    <Label className="flex items-center gap-2 font-normal">
                        <Checkbox
                            checked={form.data.billable}
                            onCheckedChange={(checked) =>
                                form.setData('billable', checked === true)
                            }
                        />
                        {t('time.billable')}
                    </Label>
                    <div className="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => onOpenChange(false)}
                        >
                            {t('common.cancel')}
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {t('time.add')}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
