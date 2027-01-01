import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    CalendarPlus,
    Check,
    CircleAlert,
    Link2,
    RefreshCw,
    Download,
    ListTodo,
    MapPin,
    MoreHorizontal,
    Pencil,
    Plus,
    Repeat,
    Send,
    Timer,
    Trash2,
    Upload,
    Video,
    X,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { ItemIcon } from '@/components/files/file-icon';
import InputError from '@/components/input-error';
import { LinkOnlineDialog } from '@/components/meetings/link-online-dialog';
import { MeetingFormDialog } from '@/components/meetings/meeting-form-dialog';
import {
    SummarizeButton,
    SummaryDraft,
} from '@/components/meetings/meeting-summary';
import { NativeSelect } from '@/components/native-select';
import { ColorDot, PersonAvatar } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useLocale } from '@/hooks/use-locale';
import { formatDuration } from '@/lib/duration';
import { formatBytes } from '@/lib/files';
import { formatWhen } from '@/lib/meetings';
import { cn } from '@/lib/utils';
import { dashboard as companyDashboard } from '@/routes/company';
import { index as filesIndex } from '@/routes/files';
import { download } from '@/routes/files/items';
import { cancel, ics, index, respond } from '@/routes/meetings';
import {
    convert,
    destroy as destroyItem,
    store as storeItem,
} from '@/routes/meetings/action-items';
import { update as updateAgenda } from '@/routes/meetings/agenda';
import {
    confirm as confirmAttendance,
    sync as syncAttendance,
    update as updateAttendance,
} from '@/routes/meetings/attendance';
import { store as storeFiles } from '@/routes/meetings/files';
import { retry as retryOnline } from '@/routes/meetings/online';
import {
    close as closeMinutes,
    update as updateMinutes,
} from '@/routes/meetings/minutes';
import {
    destroy as dismissTime,
    store as logTime,
} from '@/routes/meetings/time';
import type {
    AttendeeResponse,
    MeetingDetail,
    MeetingPerson,
    MeetingProvider,
} from '@/types';

type Props = {
    meeting: MeetingDetail;
    people: MeetingPerson[];
    providers: MeetingProvider[];
    timezone: string;
};

const KEEP = { preserveScroll: true } as const;

const JOIN_EARLY_MS = 15 * 60 * 1000;

const ANSWERS: AttendeeResponse[] = ['accepted', 'tentative', 'declined'];

function Section({
    title,
    action,
    children,
}: {
    title: string;
    action?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="space-y-3 rounded-2xl border p-4">
            <div className="flex items-center justify-between gap-2">
                <h2 className="text-sm font-semibold">{title}</h2>
                {action}
            </div>
            {children}
        </section>
    );
}

/**
 * One meeting (T-310 to T-312): when and where, the answers, the agenda,
 * minutes and decisions, action items that become tasks, who attended,
 * the meeting's files, and the time it suggests logging afterwards.
 */
export default function MeetingPage({
    meeting,
    people,
    providers,
    timezone,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [editing, setEditing] = useState(false);
    const [linking, setLinking] = useState(false);
    const cancelled = meeting.status === 'cancelled';
    const started = Date.parse(meeting.starts_at) <= Date.now();
    // Join shows from 15 minutes before until the end (T-308); before
    // that the link is still there, as a plain link.
    const joinOpen =
        Date.parse(meeting.starts_at) - JOIN_EARLY_MS <= Date.now() &&
        Date.now() <= Date.parse(meeting.ends_at);
    const canEdit = meeting.can.edit && !cancelled;
    const PlaceIcon = meeting.provider === 'in_person' ? MapPin : Video;

    const cancelMeeting = (following: boolean) => {
        if (window.confirm(t('meetings.cancelConfirm'))) {
            router.post(
                cancel.url({ meeting: meeting.id }),
                { following },
                KEEP,
            );
        }
    };

    return (
        <>
            <Head title={meeting.title} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0 space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <h1
                                className={cn(
                                    'text-2xl font-semibold',
                                    cancelled &&
                                        'text-muted-foreground line-through',
                                )}
                                dir="auto"
                            >
                                {meeting.title}
                            </h1>
                            {cancelled && (
                                <span className="rounded-full bg-destructive/10 px-2 py-0.5 text-xs text-destructive">
                                    {t('meetings.cancelledBadge')}
                                </span>
                            )}
                        </div>
                        <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground">
                            <span>
                                {formatWhen(
                                    meeting.starts_at,
                                    timezone,
                                    locale,
                                )}
                                {' – '}
                                {formatWhen(
                                    meeting.ends_at,
                                    timezone,
                                    locale,
                                    false,
                                )}
                            </span>
                            {meeting.recurring && meeting.frequency && (
                                <span className="flex items-center gap-1">
                                    <Repeat className="size-3.5" />
                                    {t(`meetings.repeat.${meeting.frequency}`)}
                                </span>
                            )}
                            <span className="flex items-center gap-1">
                                <PlaceIcon className="size-3.5" />
                                {meeting.location ||
                                    t(`meetings.providers.${meeting.provider}`)}
                            </span>
                            {meeting.project && (
                                <span className="flex items-center gap-1">
                                    <ColorDot color={meeting.project.color} />
                                    {meeting.project.name}
                                </span>
                            )}
                            {meeting.organizer && (
                                <span>
                                    {t('meetings.organizedBy', {
                                        name: meeting.organizer.name,
                                    })}
                                </span>
                            )}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        {meeting.join_url && !cancelled && (
                            <Button
                                asChild
                                variant={joinOpen ? 'default' : 'outline'}
                            >
                                <a
                                    href={meeting.join_url}
                                    target="_blank"
                                    rel="noreferrer noopener"
                                >
                                    <Video />
                                    {joinOpen
                                        ? t('meetings.join')
                                        : t('meetings.openLink')}
                                </a>
                            </Button>
                        )}
                        <Button variant="outline" asChild>
                            <a href={ics.url({ meeting: meeting.id })}>
                                <CalendarPlus />
                                {t('meetings.addToCalendar')}
                            </a>
                        </Button>
                        {canEdit && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        aria-label={t('common.more')}
                                    >
                                        <MoreHorizontal />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem
                                        onSelect={() => setEditing(true)}
                                    >
                                        <Pencil />
                                        {t('meetings.edit')}
                                    </DropdownMenuItem>
                                    {meeting.online.can_link && (
                                        <DropdownMenuItem
                                            onSelect={() => setLinking(true)}
                                        >
                                            <Link2 />
                                            {t('meetings.online.linkTitle')}
                                        </DropdownMenuItem>
                                    )}
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem
                                        variant="destructive"
                                        onSelect={() => cancelMeeting(false)}
                                    >
                                        <X />
                                        {meeting.series_id
                                            ? t('meetings.cancelOne')
                                            : t('meetings.cancel')}
                                    </DropdownMenuItem>
                                    {meeting.series_id && (
                                        <DropdownMenuItem
                                            variant="destructive"
                                            onSelect={() => cancelMeeting(true)}
                                        >
                                            <X />
                                            {t('meetings.cancelFollowing')}
                                        </DropdownMenuItem>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                    </div>
                </header>

                {meeting.online.error && !cancelled && !meeting.join_url && (
                    <OnlineProblem
                        meeting={meeting}
                        onLink={() => setLinking(true)}
                    />
                )}
                {meeting.me && !meeting.is_organizer && !cancelled && (
                    <Answer meeting={meeting} />
                )}
                {meeting.me && <TimeSuggestion meeting={meeting} />}

                <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <div className="flex min-w-0 flex-col gap-6">
                        {meeting.description && (
                            <p
                                className="text-sm whitespace-pre-line"
                                dir="auto"
                            >
                                {meeting.description}
                            </p>
                        )}
                        <Agenda meeting={meeting} canEdit={canEdit} />
                        <Minutes
                            // Starts over with what a draft added.
                            key={`${meeting.minutes}|${meeting.decisions}`}
                            meeting={meeting}
                            people={people}
                            canEdit={canEdit}
                        />
                        <ActionItems
                            meeting={meeting}
                            people={people}
                            canEdit={canEdit}
                        />
                    </div>
                    <div className="flex flex-col gap-6">
                        <Attendees
                            meeting={meeting}
                            canEdit={canEdit}
                            started={started}
                            timezone={timezone}
                        />
                        <Files meeting={meeting} />
                    </div>
                </div>
            </div>

            {meeting.online.can_link && (
                <LinkOnlineDialog
                    meetingId={meeting.id}
                    services={meeting.online.link_services}
                    timezone={timezone}
                    open={linking}
                    onOpenChange={setLinking}
                />
            )}
            {canEdit && (
                <MeetingFormDialog
                    open={editing}
                    onOpenChange={setEditing}
                    meeting={meeting}
                    people={people}
                    providers={providers}
                    defaultProvider={meeting.provider}
                    timezone={timezone}
                />
            )}
        </>
    );
}

/**
 * Teams or Google Meet refused to make the meeting (T-308): say why, and
 * offer to try again or link one made there. The meeting itself is saved.
 */
function OnlineProblem({
    meeting,
    onLink,
}: {
    meeting: MeetingDetail;
    onLink: () => void;
}) {
    const { t } = useTranslation();
    const [retrying, setRetrying] = useState(false);
    const service = t(`meetings.providers.${meeting.provider}`);

    return (
        <div
            role="alert"
            className="flex flex-wrap items-center gap-3 rounded-2xl border border-destructive/30 bg-destructive/5 px-4 py-3"
        >
            <CircleAlert className="size-5 shrink-0 text-destructive" />
            <div className="min-w-0 flex-1 space-y-0.5 text-sm">
                <p className="font-medium">
                    {t('meetings.online.failed', { service })}
                </p>
                <p className="text-muted-foreground">
                    {t(
                        `integrations.reasons.${meeting.provider}.${meeting.online.error}`,
                    )}
                </p>
            </div>
            <div className="flex flex-wrap gap-2">
                {meeting.online.can_retry && (
                    <Button
                        size="sm"
                        disabled={retrying}
                        onClick={() => {
                            setRetrying(true);
                            router.post(
                                retryOnline.url({ meeting: meeting.id }),
                                {},
                                { ...KEEP, onFinish: () => setRetrying(false) },
                            );
                        }}
                    >
                        {retrying ? <Spinner /> : <RefreshCw />}
                        {t('meetings.online.retry')}
                    </Button>
                )}
                {meeting.online.can_link && (
                    <Button size="sm" variant="outline" onClick={onLink}>
                        <Link2 />
                        {t('meetings.online.linkTitle')}
                    </Button>
                )}
            </div>
        </div>
    );
}

function Answer({ meeting }: { meeting: MeetingDetail }) {
    const { t } = useTranslation();
    const [following, setFollowing] = useState(false);
    const current = meeting.me!.response;

    return (
        <div className="flex flex-wrap items-center gap-3 rounded-2xl border bg-muted/40 px-4 py-3">
            <span className="text-sm font-medium">
                {current === 'pending'
                    ? t('meetings.willYouAttend')
                    : t('meetings.yourAnswer', {
                          answer: t(`meetings.responses.${current}`),
                      })}
            </span>
            <div className="flex flex-wrap gap-2">
                {ANSWERS.map((answer) => (
                    <Button
                        key={answer}
                        size="sm"
                        variant={current === answer ? 'default' : 'outline'}
                        onClick={() =>
                            router.post(
                                respond.url({ meeting: meeting.id }),
                                { response: answer, following },
                                KEEP,
                            )
                        }
                    >
                        {t(`meetings.answers.${answer}`)}
                    </Button>
                ))}
            </div>
            {meeting.series_id && (
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                        checked={following}
                        onCheckedChange={(v) => setFollowing(v === true)}
                    />
                    {t('meetings.answerFollowing')}
                </label>
            )}
        </div>
    );
}

function TimeSuggestion({ meeting }: { meeting: MeetingDetail }) {
    const { t } = useTranslation();
    const suggestion = meeting.me?.time_suggestion ?? null;
    const form = useForm({
        task_id: meeting.tasks[0] ? String(meeting.tasks[0].id) : '',
        minutes: suggestion ?? 0,
    });

    if (!suggestion) {
        return null;
    }

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            task_id: Number(data.task_id),
            minutes: data.minutes,
        }));
        form.post(logTime.url({ meeting: meeting.id }), KEEP);
    };

    return (
        <form
            onSubmit={submit}
            className="flex flex-wrap items-end gap-3 rounded-2xl border border-primary/30 bg-primary/5 px-4 py-3"
        >
            <div className="flex basis-full items-center gap-2 text-sm font-medium">
                <Timer className="size-4" />
                {t('meetings.logTimeHint', { count: suggestion })}
            </div>
            {meeting.tasks.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('meetings.noTasksToLog')}
                </p>
            ) : (
                <>
                    <div className="grid min-w-48 flex-1 gap-1">
                        <Label htmlFor="meeting-time-task">
                            {t('meetings.fields.task')}
                        </Label>
                        <NativeSelect
                            id="meeting-time-task"
                            value={form.data.task_id}
                            onChange={(e) =>
                                form.setData('task_id', e.target.value)
                            }
                        >
                            {meeting.tasks.map((task) => (
                                <option key={task.id} value={task.id}>
                                    {task.ref} · {task.title}
                                </option>
                            ))}
                        </NativeSelect>
                        <InputError message={form.errors.task_id} />
                    </div>
                    <div className="grid w-28 gap-1">
                        <Label htmlFor="meeting-time-minutes">
                            {t('meetings.fields.minutes')}
                        </Label>
                        <Input
                            id="meeting-time-minutes"
                            type="number"
                            min={1}
                            max={720}
                            value={form.data.minutes}
                            onChange={(e) =>
                                form.setData('minutes', Number(e.target.value))
                            }
                        />
                    </div>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />}
                        {t('meetings.logTime')}
                    </Button>
                </>
            )}
            <Button
                type="button"
                variant="ghost"
                onClick={() =>
                    router.delete(
                        dismissTime.url({ meeting: meeting.id }),
                        KEEP,
                    )
                }
            >
                {t('meetings.notNow')}
            </Button>
        </form>
    );
}

function Agenda({
    meeting,
    canEdit,
}: {
    meeting: MeetingDetail;
    canEdit: boolean;
}) {
    const { t } = useTranslation();
    const [draft, setDraft] = useState<
        { title: string; duration_minutes: string }[] | null
    >(null);

    const start = () =>
        setDraft(
            meeting.agenda.length
                ? meeting.agenda.map((i) => ({
                      title: i.title,
                      duration_minutes: i.duration_minutes
                          ? String(i.duration_minutes)
                          : '',
                  }))
                : [{ title: '', duration_minutes: '' }],
        );

    const save = () => {
        if (!draft) {
            return;
        }

        router.put(
            updateAgenda.url({ meeting: meeting.id }),
            {
                items: draft
                    .filter((i) => i.title.trim())
                    .map((i) => ({
                        title: i.title.trim(),
                        duration_minutes: i.duration_minutes
                            ? Number(i.duration_minutes)
                            : null,
                    })),
            },
            { ...KEEP, onSuccess: () => setDraft(null) },
        );
    };

    return (
        <Section
            title={t('meetings.fields.agenda')}
            action={
                canEdit &&
                !draft && (
                    <Button variant="ghost" size="sm" onClick={start}>
                        <Pencil />
                        {t('meetings.editAgenda')}
                    </Button>
                )
            }
        >
            {draft ? (
                <div className="space-y-2">
                    {draft.map((item, i) => (
                        <div key={i} className="flex items-center gap-2">
                            <Input
                                dir="auto"
                                maxLength={200}
                                aria-label={t('meetings.fields.agendaItem')}
                                value={item.title}
                                onChange={(e) =>
                                    setDraft(
                                        draft.map((row, j) =>
                                            j === i
                                                ? {
                                                      ...row,
                                                      title: e.target.value,
                                                  }
                                                : row,
                                        ),
                                    )
                                }
                            />
                            <Input
                                type="number"
                                min={1}
                                max={600}
                                className="w-24"
                                placeholder={t('meetings.minShort')}
                                aria-label={t('meetings.fields.minutes')}
                                value={item.duration_minutes}
                                onChange={(e) =>
                                    setDraft(
                                        draft.map((row, j) =>
                                            j === i
                                                ? {
                                                      ...row,
                                                      duration_minutes:
                                                          e.target.value,
                                                  }
                                                : row,
                                        ),
                                    )
                                }
                            />
                            <Button
                                variant="ghost"
                                size="icon"
                                aria-label={t('common.remove')}
                                onClick={() =>
                                    setDraft(draft.filter((_, j) => j !== i))
                                }
                            >
                                <Trash2 />
                            </Button>
                        </div>
                    ))}
                    <div className="flex flex-wrap justify-between gap-2">
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() =>
                                setDraft([
                                    ...draft,
                                    { title: '', duration_minutes: '' },
                                ])
                            }
                        >
                            <Plus />
                            {t('meetings.addItem')}
                        </Button>
                        <div className="flex gap-2">
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => setDraft(null)}
                            >
                                {t('common.cancel')}
                            </Button>
                            <Button size="sm" onClick={save}>
                                {t('common.save')}
                            </Button>
                        </div>
                    </div>
                </div>
            ) : meeting.agenda.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('meetings.noAgenda')}
                </p>
            ) : (
                <ol className="list-decimal space-y-1 ps-5 text-sm">
                    {meeting.agenda.map((item) => (
                        <li key={item.id} dir="auto">
                            {item.title}
                            {item.duration_minutes && (
                                <span className="ms-2 text-xs text-muted-foreground">
                                    {t('meetings.minutesCount', {
                                        count: item.duration_minutes,
                                    })}
                                </span>
                            )}
                        </li>
                    ))}
                </ol>
            )}
        </Section>
    );
}

function Minutes({
    meeting,
    people,
    canEdit,
}: {
    meeting: MeetingDetail;
    people: MeetingPerson[];
    canEdit: boolean;
}) {
    const { t } = useTranslation();
    const closed = !!meeting.minutes_closed_at;
    const form = useForm({
        minutes: meeting.minutes ?? '',
        decisions: meeting.decisions ?? '',
    });
    const editable = canEdit && !closed;

    const save = (event: FormEvent) => {
        event.preventDefault();
        form.put(updateMinutes.url({ meeting: meeting.id }), KEEP);
    };

    const close = () => {
        if (window.confirm(t('meetings.closeMinutesConfirm'))) {
            router.post(closeMinutes.url({ meeting: meeting.id }), {}, KEEP);
        }
    };

    if (!editable) {
        return (
            <Section
                title={t('meetings.minutes')}
                action={
                    closed && (
                        <span className="text-xs text-muted-foreground">
                            {t('meetings.minutesSentBadge')}
                        </span>
                    )
                }
            >
                {meeting.minutes || meeting.decisions ? (
                    <div className="space-y-3 text-sm">
                        {meeting.minutes && (
                            <p className="whitespace-pre-line" dir="auto">
                                {meeting.minutes}
                            </p>
                        )}
                        {meeting.decisions && (
                            <div>
                                <h3 className="font-medium">
                                    {t('meetings.decisions')}
                                </h3>
                                <p className="whitespace-pre-line" dir="auto">
                                    {meeting.decisions}
                                </p>
                            </div>
                        )}
                    </div>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        {t('meetings.noMinutes')}
                    </p>
                )}
            </Section>
        );
    }

    return (
        <Section
            title={t('meetings.minutes')}
            action={<SummarizeButton meeting={meeting} />}
        >
            <SummaryDraft
                meeting={meeting}
                people={people}
                dirty={form.isDirty}
            />
            <form onSubmit={save} className="space-y-3">
                <Textarea
                    dir="auto"
                    aria-label={t('meetings.minutes')}
                    placeholder={t('meetings.minutesPlaceholder')}
                    className="min-h-28"
                    value={form.data.minutes}
                    onChange={(e) => form.setData('minutes', e.target.value)}
                />
                <div className="grid gap-1">
                    <Label htmlFor="meeting-decisions">
                        {t('meetings.decisions')}
                    </Label>
                    <Textarea
                        id="meeting-decisions"
                        dir="auto"
                        value={form.data.decisions}
                        onChange={(e) =>
                            form.setData('decisions', e.target.value)
                        }
                    />
                </div>
                <InputError message={form.errors.minutes} />
                <div className="flex flex-wrap justify-end gap-2">
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={form.processing || !form.isDirty}
                    >
                        {t('common.save')}
                    </Button>
                    <Button
                        type="button"
                        onClick={close}
                        disabled={form.isDirty}
                    >
                        <Send />
                        {t('meetings.closeMinutes')}
                    </Button>
                </div>
            </form>
        </Section>
    );
}

function ActionItems({
    meeting,
    people,
    canEdit,
}: {
    meeting: MeetingDetail;
    people: MeetingPerson[];
    canEdit: boolean;
}) {
    const { t } = useTranslation();
    const form = useForm({ title: '', assignee_id: '', due_on: '' });
    const attendees = people.filter((p) =>
        meeting.attendees.some((a) => a.person?.id === p.id),
    );
    const errors = form.errors as Record<string, string | undefined>;

    const add = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            title: data.title,
            assignee_id: data.assignee_id ? Number(data.assignee_id) : null,
            due_on: data.due_on || null,
        }));
        form.post(storeItem.url({ meeting: meeting.id }), {
            ...KEEP,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <Section title={t('meetings.actionItems')}>
            {meeting.action_items.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('meetings.noActionItems')}
                </p>
            ) : (
                <ul className="divide-y text-sm">
                    {meeting.action_items.map((item) => (
                        <li
                            key={item.id}
                            className="flex flex-wrap items-center gap-2 py-2"
                        >
                            <span className="min-w-0 flex-1" dir="auto">
                                {item.title}
                            </span>
                            {item.assignee && (
                                <span className="flex items-center gap-1 text-xs text-muted-foreground">
                                    <PersonAvatar
                                        person={item.assignee}
                                        className="size-5"
                                    />
                                    {item.assignee.name}
                                </span>
                            )}
                            {item.due_on && (
                                <span className="text-xs text-muted-foreground tabular-nums">
                                    {item.due_on}
                                </span>
                            )}
                            {item.task ? (
                                <span className="rounded-full bg-muted px-2 py-0.5 text-xs">
                                    {item.task.ref}
                                </span>
                            ) : (
                                canEdit && (
                                    <>
                                        {meeting.project && (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    router.post(
                                                        convert.url({
                                                            meeting: meeting.id,
                                                            actionItem: item.id,
                                                        }),
                                                        {},
                                                        KEEP,
                                                    )
                                                }
                                            >
                                                <ListTodo />
                                                {t('meetings.makeTask')}
                                            </Button>
                                        )}
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label={t('common.remove')}
                                            onClick={() =>
                                                router.delete(
                                                    destroyItem.url({
                                                        meeting: meeting.id,
                                                        actionItem: item.id,
                                                    }),
                                                    KEEP,
                                                )
                                            }
                                        >
                                            <Trash2 />
                                        </Button>
                                    </>
                                )
                            )}
                        </li>
                    ))}
                </ul>
            )}
            <InputError message={errors.action_item} />
            {canEdit && (
                <form
                    onSubmit={add}
                    className="flex flex-wrap items-start gap-2"
                >
                    <div className="min-w-48 flex-1">
                        <Input
                            dir="auto"
                            required
                            maxLength={200}
                            placeholder={t('meetings.newActionItem')}
                            aria-label={t('meetings.newActionItem')}
                            value={form.data.title}
                            onChange={(e) =>
                                form.setData('title', e.target.value)
                            }
                        />
                        <InputError message={form.errors.title} />
                    </div>
                    <div>
                        <NativeSelect
                            className="w-40"
                            aria-label={t('meetings.fields.assignee')}
                            value={form.data.assignee_id}
                            onChange={(e) =>
                                form.setData('assignee_id', e.target.value)
                            }
                        >
                            <option value="">{t('meetings.noAssignee')}</option>
                            {attendees.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name}
                                </option>
                            ))}
                        </NativeSelect>
                        <InputError message={form.errors.assignee_id} />
                    </div>
                    <Input
                        type="date"
                        className="w-40"
                        aria-label={t('meetings.fields.dueOn')}
                        value={form.data.due_on}
                        onChange={(e) => form.setData('due_on', e.target.value)}
                    />
                    <Button type="submit" disabled={form.processing}>
                        <Plus />
                        {t('meetings.addItem')}
                    </Button>
                </form>
            )}
        </Section>
    );
}

function Attendees({
    meeting,
    canEdit,
    started,
    timezone,
}: {
    meeting: MeetingDetail;
    canEdit: boolean;
    started: boolean;
    timezone: string;
}) {
    const { t } = useTranslation();
    const [marks, setMarks] = useState<Record<number, boolean> | null>(null);
    const me = meeting.me;
    const marking = canEdit && started;

    const saveMarks = () => {
        if (!marks) {
            return;
        }

        router.put(
            updateAttendance.url({ meeting: meeting.id }),
            {
                attendees: Object.entries(marks).map(([id, attended]) => ({
                    id: Number(id),
                    attended,
                })),
            },
            { ...KEEP, onSuccess: () => setMarks(null) },
        );
    };

    return (
        <Section
            title={t('meetings.fields.attendees')}
            action={
                marks && (
                    <Button size="sm" onClick={saveMarks}>
                        {t('meetings.saveAttendance')}
                    </Button>
                )
            }
        >
            {marking && (
                <p className="text-xs text-muted-foreground">
                    {t('meetings.attendanceHint')}
                </p>
            )}
            <ul className="space-y-2 text-sm">
                {meeting.attendees.map((a) => {
                    const attended = marks?.[a.id] ?? a.attended ?? false;

                    return (
                        <li key={a.id} className="flex items-center gap-2">
                            {marking && (
                                <Checkbox
                                    aria-label={t('meetings.attended')}
                                    checked={attended}
                                    onCheckedChange={(v) =>
                                        setMarks({
                                            ...marks,
                                            [a.id]: v === true,
                                        })
                                    }
                                />
                            )}
                            {a.person ? (
                                <PersonAvatar
                                    person={a.person}
                                    className="size-6"
                                />
                            ) : null}
                            <span className="min-w-0 flex-1 truncate">
                                {a.person?.name ?? a.email}
                                {a.is_organizer && (
                                    <span className="ms-1 text-xs text-muted-foreground">
                                        {t('meetings.organizer')}
                                    </span>
                                )}
                            </span>
                            {!marking && a.attended && (
                                <Check
                                    className="size-4 text-emerald-600"
                                    aria-label={t('meetings.attended')}
                                />
                            )}
                            {a.attended !== null && a.attendance_source && (
                                <span className="text-xs text-muted-foreground">
                                    {t(
                                        `meetings.attendanceSources.${a.attendance_source}`,
                                    )}
                                </span>
                            )}
                            <span
                                className={cn(
                                    'rounded-full px-2 py-0.5 text-xs',
                                    a.response === 'accepted' &&
                                        'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
                                    a.response === 'declined' &&
                                        'bg-destructive/10 text-destructive',
                                    (a.response === 'pending' ||
                                        a.response === 'tentative') &&
                                        'bg-muted text-muted-foreground',
                                )}
                            >
                                {t(`meetings.responses.${a.response}`)}
                            </span>
                        </li>
                    );
                })}
            </ul>
            {me &&
                started &&
                !meeting.is_organizer &&
                me.attended !== true &&
                meeting.status !== 'cancelled' && (
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            router.post(
                                confirmAttendance.url({ meeting: meeting.id }),
                                {},
                                KEEP,
                            )
                        }
                    >
                        <Check />
                        {t('meetings.iAttended')}
                    </Button>
                )}
            {meeting.online.reads_attendance && (
                <OnlineAttendanceList meeting={meeting} timezone={timezone} />
            )}
        </Section>
    );
}

/**
 * Who the online service's attendance report found (T-503): everyone who
 * joined, with their time there, including people who aren't members.
 */
function OnlineAttendanceList({
    meeting,
    timezone,
}: {
    meeting: MeetingDetail;
    timezone: string;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [syncing, setSyncing] = useState(false);
    const online = meeting.online;
    const service = t(`meetings.providers.${meeting.provider}`);

    return (
        <div className="space-y-2 border-t pt-3">
            <div className="flex items-center justify-between gap-2">
                <h3 className="text-xs font-semibold text-muted-foreground">
                    {t('meetings.online.attendanceTitle', { service })}
                </h3>
                {online.can_sync && (
                    <Button
                        size="sm"
                        variant="ghost"
                        disabled={syncing}
                        onClick={() => {
                            setSyncing(true);
                            router.post(
                                syncAttendance.url({ meeting: meeting.id }),
                                {},
                                { ...KEEP, onFinish: () => setSyncing(false) },
                            );
                        }}
                    >
                        {syncing ? <Spinner /> : <RefreshCw />}
                        {t('meetings.online.syncNow')}
                    </Button>
                )}
            </div>
            {online.attendance.length === 0 ? (
                <p className="text-xs text-muted-foreground">
                    {online.attendance_synced_at
                        ? t('meetings.online.nobodyJoined', { service })
                        : t('meetings.online.notReadYet')}
                </p>
            ) : (
                <ul className="space-y-1.5 text-sm">
                    {online.attendance.map((row) => (
                        <li
                            key={`${row.email ?? row.name}`}
                            className="flex items-center gap-2"
                        >
                            {row.person && (
                                <PersonAvatar
                                    person={row.person}
                                    className="size-5"
                                />
                            )}
                            <span className="min-w-0 flex-1 truncate">
                                {row.name}
                                {!row.matched && (
                                    <span className="ms-1 text-xs text-muted-foreground">
                                        {t('meetings.online.notMember')}
                                    </span>
                                )}
                            </span>
                            <span
                                className="text-xs text-muted-foreground tabular-nums"
                                dir="ltr"
                            >
                                {formatDuration(row.seconds)}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            {online.attendance_synced_at && (
                <p className="text-xs text-muted-foreground">
                    {t('meetings.online.syncedAt', {
                        when: formatWhen(
                            online.attendance_synced_at,
                            timezone,
                            locale,
                        ),
                    })}
                </p>
            )}
        </div>
    );
}

function Files({ meeting }: { meeting: MeetingDetail }) {
    const { t } = useTranslation();
    const input = useRef<HTMLInputElement>(null);
    const form = useForm<{ files: File[] }>({ files: [] });
    const errors = form.errors as Record<string, string | undefined>;
    const error = Object.entries(errors).find(([key]) =>
        key.startsWith('files'),
    )?.[1];

    const send = (files: File[]) => {
        form.transform(() => ({ files }));
        form.post(storeFiles.url({ meeting: meeting.id }), {
            ...KEEP,
            forceFormData: true,
            onFinish: () => {
                if (input.current) {
                    input.current.value = '';
                }
            },
        });
    };

    return (
        <Section
            title={t('meetings.files')}
            action={
                meeting.status !== 'cancelled' && (
                    <>
                        <input
                            ref={input}
                            type="file"
                            multiple
                            hidden
                            onChange={(e) =>
                                send(Array.from(e.target.files ?? []))
                            }
                        />
                        <Button
                            variant="ghost"
                            size="sm"
                            disabled={form.processing}
                            onClick={() => input.current?.click()}
                        >
                            {form.processing ? <Spinner /> : <Upload />}
                            {t('files.upload')}
                        </Button>
                    </>
                )
            }
        >
            <InputError message={error} />
            {meeting.files.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('meetings.noFiles')}
                </p>
            ) : (
                <ul className="space-y-1 text-sm">
                    {meeting.files.map((file) => (
                        <li key={file.id} className="flex items-center gap-2">
                            <ItemIcon item={file} className="size-4" />
                            <span
                                className="min-w-0 flex-1 truncate"
                                dir="auto"
                            >
                                {file.name}
                            </span>
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {formatBytes(file.size)}
                            </span>
                            {file.can.download && (
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    asChild
                                    aria-label={t('files.download')}
                                >
                                    <a href={download.url({ file: file.id })}>
                                        <Download />
                                    </a>
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {meeting.folder_id && (
                <Link
                    href={filesIndex.url(undefined, {
                        query: { folder: meeting.folder_id },
                    })}
                    className="text-xs text-primary hover:underline"
                >
                    {t('meetings.openInFiles')}
                </Link>
            )}
        </Section>
    );
}

MeetingPage.layout = {
    breadcrumbs: [
        { title: 'nav.dashboard', href: companyDashboard() },
        { title: 'nav.meetings', href: index() },
    ],
};
