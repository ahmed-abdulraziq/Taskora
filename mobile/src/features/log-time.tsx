import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { parseDuration } from '@web/lib/duration';
import { api, ApiError } from '@/api/client';
import { todayIn } from '@/lib/format';
import { useAction, useErrorText } from '@/lib/query';
import { useSession } from '@/lib/session';
import { DateField } from '@/ui/date-field';
import { Button, Field, Sheet, Text } from '@/ui/kit';

/** Time spent without the timer, added by hand. */
export function LogTime(props: {
    open: boolean;
    onClose: () => void;
    task: { id: number; ref: string; title: string };
}) {
    const { t } = useTranslation();

    return (
        <Sheet
            open={props.open}
            onClose={props.onClose}
            title={t('time.addManual')}
        >
            <Form {...props} />
        </Sheet>
    );
}

function Form({
    task,
    onClose,
}: {
    task: { id: number; ref: string; title: string };
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const { company } = useSession();
    const errorText = useErrorText();
    const [day, setDay] = useState(todayIn(company?.timezone));
    const [duration, setDuration] = useState('');
    const [note, setNote] = useState('');
    const minutes = parseDuration(duration);
    const unreadable = duration !== '' && minutes === null;
    const save = useAction(
        () =>
            api('time-entries', {
                method: 'POST',
                body: {
                    task_id: task.id,
                    spent_on: day,
                    minutes,
                    note: note.trim() || null,
                },
            }),
        {
            touches: ['timesheet', 'time-entries'],
            onDone: onClose,
            silent: true,
        },
    );
    const error = save.error instanceof ApiError ? save.error : null;

    return (
        <>
            <Text size="small" color="muted">
                {task.ref} · {task.title}
            </Text>
            <DateField
                label={t('time.day')}
                value={day}
                onChange={(next) => next && setDay(next)}
                error={error?.field('spent_on')}
            />
            <Field
                label={t('time.duration')}
                value={duration}
                onChangeText={setDuration}
                placeholder={t('time.durationPlaceholder')}
                error={
                    unreadable
                        ? t('time.invalidDuration')
                        : error?.field('minutes')
                }
            />
            <Field
                label={t('time.note')}
                value={note}
                onChangeText={setNote}
                error={error?.field('note')}
            />
            {save.error && !error?.status.toString().startsWith('422') && (
                <Text size="small" color="danger">
                    {errorText(save.error)}
                </Text>
            )}
            <Button
                label={t('time.add')}
                busy={save.isPending}
                disabled={!minutes}
                onPress={() => save.mutate()}
            />
        </>
    );
}
