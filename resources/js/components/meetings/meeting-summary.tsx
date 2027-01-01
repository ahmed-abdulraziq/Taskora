import { router, useForm } from '@inertiajs/react';
import { CircleAlert, Sparkles } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Field } from '@/components/erp/bits';
import { FormDialog, KEEP } from '@/components/erp/dialogs';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { summaries } from '@/routes/meetings';
import { destroy, store, update } from '@/routes/meetings/summary';
import type {
    MeetingDetail,
    MeetingPerson,
    MeetingSummaryDraft,
} from '@/types';

const WORDS = ['minutes', 'decisions'] as const;
const POLL_MS = 3000;
const ONLY_MEETING = { only: ['meeting'] };

/** Asks for the meeting's text, or to turn summaries on first. */
export function SummarizeButton({ meeting }: { meeting: MeetingDetail }) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const summary = meeting.summary;

    if (
        !summary ||
        summary.status === 'pending' ||
        summary.status === 'ready'
    ) {
        return null;
    }

    const close = () => setOpen(false);

    return (
        <>
            <Button size="sm" variant="outline" onClick={() => setOpen(true)}>
                <Sparkles />
                {t('meetings.summary.start')}
            </Button>
            {open &&
                (summary.on ? (
                    <TextDialog
                        meetingId={meeting.id}
                        left={summary.left}
                        onClose={close}
                    />
                ) : (
                    <TurnOnDialog
                        canTurnOn={summary.can_turn_on}
                        onClose={close}
                    />
                ))}
        </>
    );
}

function TurnOnDialog({
    canTurnOn,
    onClose,
}: {
    canTurnOn: boolean;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({ on: true });

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('meetings.summary.offTitle')}
            description={t(
                canTurnOn
                    ? 'meetings.summary.off'
                    : 'meetings.summary.askAdmin',
            )}
            submitLabel={t('meetings.summary.turnOn')}
            processing={form.processing || !canTurnOn}
            onSubmit={() => form.post(summaries.url(), KEEP)}
        >
            {null}
        </FormDialog>
    );
}

function TextDialog({
    meetingId,
    left,
    onClose,
}: {
    meetingId: number;
    left: number;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({ text: '' });

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('meetings.summary.title')}
            description={t('meetings.summary.hint')}
            submitLabel={t('meetings.summary.write')}
            processing={form.processing}
            onSubmit={() =>
                form.post(store.url({ meeting: meetingId }), {
                    ...KEEP,
                    onSuccess: onClose,
                })
            }
        >
            <Field
                id="ms-text"
                label={t('meetings.summary.text')}
                error={form.errors.text}
            >
                <Textarea
                    id="ms-text"
                    required
                    dir="auto"
                    className="max-h-72 min-h-48"
                    value={form.data.text}
                    onChange={(e) => form.setData('text', e.target.value)}
                />
            </Field>
            <Field id="ms-file" label={t('meetings.summary.file')}>
                <Input
                    id="ms-file"
                    type="file"
                    accept=".txt,.vtt,.srt,text/plain,text/vtt"
                    onChange={(e) => {
                        void e.target.files?.[0]
                            ?.text()
                            .then((text) => form.setData('text', text));
                    }}
                />
            </Field>
            <p className="text-xs text-muted-foreground">
                {t('meetings.summary.privacy')}{' '}
                {t('meetings.summary.left', { n: left })}
            </p>
        </FormDialog>
    );
}

/** The draft being written, why it wasn't, or the draft to review. */
export function SummaryDraft({
    meeting,
    people,
    dirty,
}: {
    meeting: MeetingDetail;
    people: MeetingPerson[];
    /** The minutes have words that aren't saved yet. */
    dirty: boolean;
}) {
    const { t } = useTranslation();
    const status = meeting.summary?.status;

    useEffect(() => {
        if (status !== 'pending') {
            return;
        }

        const timer = setInterval(() => router.reload(ONLY_MEETING), POLL_MS);

        return () => clearInterval(timer);
    }, [status]);

    if (status === 'pending') {
        return (
            <p
                role="status"
                className="flex items-center gap-2 rounded-xl bg-muted/60 p-3 text-sm"
            >
                <Spinner />
                {t('meetings.summary.pending')}
            </p>
        );
    }

    if (status === 'failed' && meeting.summary?.error) {
        return (
            <p
                role="alert"
                className="flex items-center gap-2 rounded-xl bg-destructive/5 p-3 text-sm"
            >
                <CircleAlert className="size-4 shrink-0 text-destructive" />
                {t(`meetings.summary.failed.${meeting.summary.error}`)}
            </p>
        );
    }

    return status === 'ready' && meeting.summary?.draft ? (
        <Review
            meeting={meeting}
            draft={meeting.summary.draft}
            people={people}
            dirty={dirty}
        />
    ) : null;
}

function Review({
    meeting,
    draft,
    people,
    dirty,
}: {
    meeting: MeetingDetail;
    draft: NonNullable<MeetingSummaryDraft['draft']>;
    people: MeetingPerson[];
    dirty: boolean;
}) {
    const { t } = useTranslation();
    const form = useForm({
        minutes: draft.minutes,
        decisions: draft.decisions,
        items: draft.items.map((item) => ({ ...item, keep: true })),
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const attendees = people.filter((p) =>
        meeting.attendees.some((a) => a.person?.id === p.id),
    );
    const at = { meeting: meeting.id };

    const change = (
        index: number,
        next: Partial<(typeof form.data.items)[number]>,
    ) =>
        form.setData(
            'items',
            form.data.items.map((item, i) =>
                i === index ? { ...item, ...next } : item,
            ),
        );

    const add = () => {
        form.transform((data) => ({
            ...data,
            items: data.items
                .filter((item) => item.keep)
                .map(({ title, assignee_id, due_on }) => ({
                    title,
                    assignee_id,
                    due_on: due_on || null,
                })),
        }));
        form.put(update.url(at), KEEP);
    };

    return (
        <div className="grid gap-4 rounded-xl border border-primary/30 bg-primary/5 p-4">
            <div>
                <h3 className="flex items-center gap-2 text-sm font-semibold">
                    <Sparkles className="size-4 text-primary" />
                    {t('meetings.summary.draft')}
                </h3>
                <p className="text-xs text-muted-foreground">
                    {t('meetings.summary.draftHint')}
                </p>
            </div>
            {WORDS.map((field) => (
                <div key={field} className="grid gap-1">
                    <Label htmlFor={`ms-${field}`}>
                        {t(`meetings.${field}`)}
                    </Label>
                    <Textarea
                        id={`ms-${field}`}
                        dir="auto"
                        className={
                            field === 'minutes'
                                ? 'min-h-48 bg-background'
                                : 'min-h-20 bg-background'
                        }
                        value={form.data[field]}
                        onChange={(e) => form.setData(field, e.target.value)}
                    />
                    <InputError message={errors[field]} />
                </div>
            ))}
            {form.data.items.length > 0 && (
                <fieldset className="grid gap-2">
                    <legend className="mb-1 text-sm font-medium">
                        {t('meetings.summary.items')}
                    </legend>
                    {form.data.items.map((item, i) => {
                        const title = draft.items[i].title;

                        return (
                            <div
                                key={i}
                                className="flex flex-wrap items-center gap-2"
                            >
                                <Checkbox
                                    checked={item.keep}
                                    aria-label={t('meetings.summary.include', {
                                        title,
                                    })}
                                    onCheckedChange={(keep) =>
                                        change(i, { keep: keep === true })
                                    }
                                />
                                <Input
                                    dir="auto"
                                    maxLength={200}
                                    className="min-w-52 flex-1 bg-background"
                                    aria-label={t('meetings.summary.itemTitle')}
                                    disabled={!item.keep}
                                    value={item.title}
                                    onChange={(e) =>
                                        change(i, { title: e.target.value })
                                    }
                                />
                                <NativeSelect
                                    className="w-auto max-w-44 bg-background"
                                    aria-label={t('meetings.summary.assignee', {
                                        title,
                                    })}
                                    disabled={!item.keep}
                                    value={item.assignee_id ?? ''}
                                    onChange={(e) =>
                                        change(i, {
                                            assignee_id: e.target.value
                                                ? Number(e.target.value)
                                                : null,
                                        })
                                    }
                                >
                                    <option value="">
                                        {t('meetings.summary.nobody')}
                                    </option>
                                    {attendees.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                                <Input
                                    type="date"
                                    className="w-auto bg-background"
                                    aria-label={t('meetings.summary.due', {
                                        title,
                                    })}
                                    disabled={!item.keep}
                                    value={item.due_on ?? ''}
                                    onChange={(e) =>
                                        change(i, { due_on: e.target.value })
                                    }
                                />
                            </div>
                        );
                    })}
                </fieldset>
            )}
            <InputError message={errors.summary ?? errors.assignee_id} />
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    disabled={form.processing || dirty}
                    onClick={add}
                >
                    {t('meetings.summary.add')}
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    disabled={form.processing}
                    onClick={() => {
                        if (
                            window.confirm(t('meetings.summary.confirmDismiss'))
                        ) {
                            router.delete(destroy.url(at), KEEP);
                        }
                    }}
                >
                    {t('meetings.summary.dismiss')}
                </Button>
                {dirty && (
                    <p className="text-xs text-muted-foreground">
                        {t('meetings.summary.saveFirst')}
                    </p>
                )}
            </div>
        </div>
    );
}
