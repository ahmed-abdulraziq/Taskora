import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { AvatarStack, PersonAvatar } from '@/components/projects/bits';
import { MultiPicker } from '@/components/projects/pickers';
import { Button } from '@/components/ui/button';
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
import { Textarea } from '@/components/ui/textarea';
import { defaultStart, toLocalInput } from '@/lib/meetings';
import { store, update } from '@/routes/meetings';
import type {
    MeetingDetail,
    MeetingPerson,
    MeetingProjectOption,
    MeetingProvider,
    Recurrence,
} from '@/types';

const LINK_HINT = 'https://';

const DURATIONS = [15, 30, 45, 60, 90, 120, 180];

type FormData = {
    title: string;
    description: string;
    project_id: string;
    starts_at: string;
    duration_minutes: number;
    provider: MeetingProvider;
    location: string;
    join_url: string;
    attendee_ids: number[];
    guest_emails: string;
    agenda: string;
    frequency: '' | Recurrence;
    until: string;
    scope: 'one' | 'following';
};

function lines(text: string): string[] {
    return text
        .split(/[\n,]/)
        .map((line) => line.trim())
        .filter(Boolean);
}

/**
 * Scheduling a meeting (T-310, T-313) or changing one. A new meeting can
 * belong to a project, have an agenda and repeat; changing a repeating
 * meeting asks whether to change only this one or the ones after it too.
 */
export function MeetingFormDialog({
    open,
    onOpenChange,
    meeting,
    people,
    projects = [],
    providers,
    defaultProvider,
    timezone,
    projectId,
    startsAt,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    meeting?: MeetingDetail;
    people: MeetingPerson[];
    projects?: MeetingProjectOption[];
    providers: MeetingProvider[];
    defaultProvider: MeetingProvider;
    timezone: string;
    projectId?: number | null;
    /** A start to begin with ("2026-12-20T10:00"), as from the Calendar. */
    startsAt?: string;
}) {
    const { t } = useTranslation();
    const editing = !!meeting;

    const initial = (): FormData => ({
        title: meeting?.title ?? '',
        description: meeting?.description ?? '',
        project_id: projectId ? String(projectId) : '',
        starts_at: meeting
            ? toLocalInput(meeting.starts_at, timezone)
            : (startsAt ?? defaultStart(timezone)),
        duration_minutes: meeting?.duration_minutes ?? 30,
        provider: meeting?.provider ?? defaultProvider,
        location: meeting?.location ?? '',
        join_url: meeting?.join_url ?? '',
        attendee_ids:
            meeting?.attendees
                .filter((a) => a.person && !a.is_organizer)
                .map((a) => a.person!.id) ?? [],
        guest_emails:
            meeting?.attendees
                .filter((a) => !a.person && a.email)
                .map((a) => a.email)
                .join(', ') ?? '',
        agenda: '',
        frequency: '',
        until: '',
        scope: 'one',
    });

    const form = useForm<FormData>(initial());
    const errors = form.errors as Record<string, string | undefined>;
    const guestError = Object.entries(errors).find(([key]) =>
        key.startsWith('guest_emails'),
    )?.[1];

    useEffect(() => {
        if (open) {
            form.setData(initial());
            form.clearErrors();
        }
        // Only when the dialog opens.
    }, [open]);

    const project = projects.find((p) => String(p.id) === form.data.project_id);
    // People in the chosen project first: they're the usual guests.
    const options = project
        ? [
              ...people.filter((p) => project.member_ids.includes(p.id)),
              ...people.filter((p) => !project.member_ids.includes(p.id)),
          ]
        : people;
    const durations = DURATIONS.includes(form.data.duration_minutes)
        ? DURATIONS
        : [...DURATIONS, form.data.duration_minutes].sort((a, b) => a - b);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            title: data.title,
            description: data.description || null,
            starts_at: data.starts_at,
            duration_minutes: data.duration_minutes,
            provider: data.provider,
            location: data.provider === 'in_person' ? data.location : null,
            join_url: data.provider === 'link' ? data.join_url : null,
            attendee_ids: data.attendee_ids,
            guest_emails: lines(data.guest_emails),
            ...(editing
                ? { scope: data.scope }
                : {
                      project_id: data.project_id
                          ? Number(data.project_id)
                          : null,
                      agenda: data.agenda
                          .split('\n')
                          .map((line) => line.trim())
                          .filter(Boolean),
                      recurrence: data.frequency
                          ? { frequency: data.frequency, until: data.until }
                          : null,
                  }),
        }));

        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        if (meeting) {
            form.patch(update.url({ meeting: meeting.id }), options);
        } else {
            form.post(store.url(), options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>
                        {editing ? t('meetings.edit') : t('meetings.new')}
                    </DialogTitle>
                    <DialogDescription>
                        {t('meetings.timezoneHint', { timezone })}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-1">
                        <Label htmlFor="meeting-title">
                            {t('meetings.fields.title')}
                        </Label>
                        <Input
                            id="meeting-title"
                            required
                            autoFocus
                            maxLength={200}
                            dir="auto"
                            value={form.data.title}
                            onChange={(e) =>
                                form.setData('title', e.target.value)
                            }
                        />
                        <InputError message={form.errors.title} />
                    </div>

                    {!editing && projects.length > 0 && (
                        <div className="grid gap-1">
                            <Label htmlFor="meeting-project">
                                {t('meetings.fields.project')}
                            </Label>
                            <NativeSelect
                                id="meeting-project"
                                value={form.data.project_id}
                                onChange={(e) =>
                                    form.setData('project_id', e.target.value)
                                }
                            >
                                <option value="">
                                    {t('meetings.noProject')}
                                </option>
                                {projects.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={errors.project_id} />
                        </div>
                    )}

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-1">
                            <Label htmlFor="meeting-start">
                                {t('meetings.fields.startsAt')}
                            </Label>
                            <Input
                                id="meeting-start"
                                type="datetime-local"
                                required
                                value={form.data.starts_at}
                                onChange={(e) =>
                                    form.setData('starts_at', e.target.value)
                                }
                            />
                            <InputError message={form.errors.starts_at} />
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="meeting-duration">
                                {t('meetings.fields.duration')}
                            </Label>
                            <NativeSelect
                                id="meeting-duration"
                                value={form.data.duration_minutes}
                                onChange={(e) =>
                                    form.setData(
                                        'duration_minutes',
                                        Number(e.target.value),
                                    )
                                }
                            >
                                {durations.map((minutes) => (
                                    <option key={minutes} value={minutes}>
                                        {t('meetings.minutesCount', {
                                            count: minutes,
                                        })}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError
                                message={form.errors.duration_minutes}
                            />
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-1">
                            <Label htmlFor="meeting-provider">
                                {t('meetings.fields.provider')}
                            </Label>
                            <NativeSelect
                                id="meeting-provider"
                                value={form.data.provider}
                                onChange={(e) =>
                                    form.setData(
                                        'provider',
                                        e.target.value as MeetingProvider,
                                    )
                                }
                            >
                                {providers.map((provider) => (
                                    <option key={provider} value={provider}>
                                        {t(`meetings.providers.${provider}`)}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={form.errors.provider} />
                        </div>
                        {form.data.provider === 'in_person' && (
                            <div className="grid gap-1">
                                <Label htmlFor="meeting-location">
                                    {t('meetings.fields.location')}
                                </Label>
                                <Input
                                    id="meeting-location"
                                    dir="auto"
                                    maxLength={200}
                                    value={form.data.location}
                                    onChange={(e) =>
                                        form.setData('location', e.target.value)
                                    }
                                />
                                <InputError message={form.errors.location} />
                            </div>
                        )}
                        {form.data.provider === 'link' && (
                            <div className="grid gap-1">
                                <Label htmlFor="meeting-link">
                                    {t('meetings.fields.joinUrl')}
                                </Label>
                                <Input
                                    id="meeting-link"
                                    type="url"
                                    dir="ltr"
                                    placeholder={LINK_HINT}
                                    value={form.data.join_url}
                                    onChange={(e) =>
                                        form.setData('join_url', e.target.value)
                                    }
                                />
                                <InputError message={form.errors.join_url} />
                            </div>
                        )}
                        {(form.data.provider === 'teams' ||
                            form.data.provider === 'google_meet') && (
                            <p className="self-end pb-2 text-xs text-muted-foreground">
                                {t('meetings.online.hint', {
                                    service: t(
                                        `meetings.providers.${form.data.provider}`,
                                    ),
                                })}
                            </p>
                        )}
                    </div>

                    <div className="grid gap-1">
                        <Label>{t('meetings.fields.attendees')}</Label>
                        <div className="rounded-md border">
                            <MultiPicker
                                options={options}
                                selected={form.data.attendee_ids}
                                onChange={(ids) =>
                                    form.setData('attendee_ids', ids)
                                }
                                title={
                                    project
                                        ? t('meetings.projectPeopleFirst')
                                        : t('meetings.fields.attendees')
                                }
                                empty={t('meetings.addPeople')}
                                renderOption={(person) => (
                                    <span className="flex items-center gap-2">
                                        <PersonAvatar
                                            person={person}
                                            className="size-5"
                                        />
                                        {person.name}
                                    </span>
                                )}
                                renderValue={(chosen) => (
                                    <span className="flex items-center gap-2">
                                        <AvatarStack people={chosen} max={6} />
                                        <span className="text-sm">
                                            {t('meetings.peopleCount', {
                                                count: chosen.length,
                                            })}
                                        </span>
                                    </span>
                                )}
                            />
                        </div>
                        <InputError message={errors.attendee_ids} />
                    </div>

                    <div className="grid gap-1">
                        <Label htmlFor="meeting-guests">
                            {t('meetings.fields.guests')}
                        </Label>
                        <Input
                            id="meeting-guests"
                            dir="ltr"
                            placeholder={t('meetings.guestsPlaceholder')}
                            value={form.data.guest_emails}
                            onChange={(e) =>
                                form.setData('guest_emails', e.target.value)
                            }
                        />
                        <InputError message={guestError} />
                    </div>

                    <div className="grid gap-1">
                        <Label htmlFor="meeting-description">
                            {t('meetings.fields.description')}
                        </Label>
                        <Textarea
                            id="meeting-description"
                            dir="auto"
                            maxLength={5000}
                            value={form.data.description}
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                        />
                    </div>

                    {!editing && (
                        <>
                            <div className="grid gap-1">
                                <Label htmlFor="meeting-agenda">
                                    {t('meetings.fields.agenda')}
                                </Label>
                                <Textarea
                                    id="meeting-agenda"
                                    dir="auto"
                                    placeholder={t(
                                        'meetings.agendaPlaceholder',
                                    )}
                                    value={form.data.agenda}
                                    onChange={(e) =>
                                        form.setData('agenda', e.target.value)
                                    }
                                />
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-1">
                                    <Label htmlFor="meeting-repeat">
                                        {t('meetings.fields.repeat')}
                                    </Label>
                                    <NativeSelect
                                        id="meeting-repeat"
                                        value={form.data.frequency}
                                        onChange={(e) =>
                                            form.setData(
                                                'frequency',
                                                e.target.value as
                                                    | ''
                                                    | Recurrence,
                                            )
                                        }
                                    >
                                        <option value="">
                                            {t('meetings.repeat.none')}
                                        </option>
                                        <option value="daily">
                                            {t('meetings.repeat.daily')}
                                        </option>
                                        <option value="weekly">
                                            {t('meetings.repeat.weekly')}
                                        </option>
                                        <option value="biweekly">
                                            {t('meetings.repeat.biweekly')}
                                        </option>
                                    </NativeSelect>
                                </div>
                                {form.data.frequency && (
                                    <div className="grid gap-1">
                                        <Label htmlFor="meeting-until">
                                            {t('meetings.fields.until')}
                                        </Label>
                                        <Input
                                            id="meeting-until"
                                            type="date"
                                            required
                                            value={form.data.until}
                                            onChange={(e) =>
                                                form.setData(
                                                    'until',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                )}
                            </div>
                            <InputError message={errors['recurrence.until']} />
                        </>
                    )}

                    {meeting?.series_id && (
                        <div className="grid gap-1">
                            <Label htmlFor="meeting-scope">
                                {t('meetings.fields.scope')}
                            </Label>
                            <NativeSelect
                                id="meeting-scope"
                                value={form.data.scope}
                                onChange={(e) =>
                                    form.setData(
                                        'scope',
                                        e.target.value as 'one' | 'following',
                                    )
                                }
                            >
                                <option value="one">
                                    {t('meetings.scope.one')}
                                </option>
                                <option value="following">
                                    {t('meetings.scope.following')}
                                </option>
                            </NativeSelect>
                        </div>
                    )}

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
                            {editing
                                ? t('common.save')
                                : t('meetings.schedule')}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
