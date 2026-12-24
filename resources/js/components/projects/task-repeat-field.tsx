import { router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { NativeSelect } from '@/components/native-select';
import { useFormatDate } from '@/components/projects/bits';
import { Input } from '@/components/ui/input';
import {
    destroy as stopRepeating,
    update as repeat,
} from '@/routes/tasks/repeat';
import type { RepeatFrequency, Task } from '@/types';

const FREQUENCIES: RepeatFrequency[] = [
    'daily',
    'weekly',
    'biweekly',
    'monthly',
    'quarterly',
    'yearly',
];

/** How a task comes back: how often, until when, and when it's next. */
export function TaskRepeatField({
    task,
    disabled,
}: {
    task: Task;
    disabled: boolean;
}) {
    const { t } = useTranslation();
    const format = useFormatDate();
    const current = task.repeat ?? null;
    const options = { preserveScroll: true, preserveState: true };

    const save = (frequency: string, endsOn: string | null) =>
        frequency === ''
            ? router.delete(stopRepeating.url({ task: task.id }), options)
            : router.put(
                  repeat.url({ task: task.id }),
                  { frequency, ends_on: endsOn },
                  options,
              );

    return (
        <div className="grid gap-2">
            <NativeSelect
                value={current?.frequency ?? ''}
                disabled={disabled}
                aria-label={t('tasks.fields.repeat')}
                onChange={(e) => save(e.target.value, current?.ends_on ?? null)}
            >
                <option value="">{t('tasks.repeat.none')}</option>
                {FREQUENCIES.map((frequency) => (
                    <option key={frequency} value={frequency}>
                        {t(`tasks.repeat.frequencies.${frequency}`)}
                    </option>
                ))}
            </NativeSelect>
            {current && (
                <>
                    <p className="text-xs text-muted-foreground">
                        {t('tasks.repeat.next', {
                            date: format(current.next_on),
                        })}
                    </p>
                    <label className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                        {t('tasks.repeat.endsOn')}
                        <Input
                            key={current.ends_on ?? ''}
                            type="date"
                            className="h-8 w-40"
                            defaultValue={current.ends_on ?? ''}
                            min={current.next_on}
                            disabled={disabled}
                            onBlur={(e) =>
                                e.target.value !== (current.ends_on ?? '') &&
                                save(current.frequency, e.target.value || null)
                            }
                        />
                    </label>
                </>
            )}
        </div>
    );
}
