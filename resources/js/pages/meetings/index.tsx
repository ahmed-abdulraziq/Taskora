import { Head, Link, router } from '@inertiajs/react';
import { MapPin, Plus, Repeat, Settings2, Video } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { MeetingFormDialog } from '@/components/meetings/meeting-form-dialog';
import { NativeSelect } from '@/components/native-select';
import { ColorDot } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useLocale } from '@/hooks/use-locale';
import { formatWhen, localDay } from '@/lib/meetings';
import { cn } from '@/lib/utils';
import { dashboard as companyDashboard } from '@/routes/company';
import { index, settings, show, summaries } from '@/routes/meetings';
import type {
    MeetingPerson,
    MeetingProjectOption,
    MeetingProvider,
    MeetingSummary,
} from '@/types';

type Props = {
    view: 'upcoming' | 'past';
    meetings: MeetingSummary[];
    projectFilter: number | null;
    canOrganize: boolean;
    canManage: boolean;
    /** Null when the server can't write summaries. */
    summaries: boolean | null;
    providers: MeetingProvider[];
    defaultProvider: MeetingProvider;
    timezone: string;
    projects: MeetingProjectOption[];
    people: MeetingPerson[];
};

const TABS = ['upcoming', 'past'] as const;

function go(view: string, project: number | null) {
    router.get(
        index.url(undefined, {
            query: {
                ...(view === 'past' ? { view } : {}),
                ...(project ? { project } : {}),
            },
        }),
        {},
        { preserveScroll: true },
    );
}

/**
 * The user's meetings (T-310): upcoming or past, grouped by day, with a
 * button to schedule one. Owners and Admins also pick the company's
 * default place for meetings.
 */
export default function Meetings(props: Props) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { view, meetings, projectFilter, timezone } = props;
    const [creating, setCreating] = useState(false);

    const days = new Map<string, MeetingSummary[]>();

    for (const meeting of meetings) {
        const day = localDay(meeting.starts_at, timezone);
        days.set(day, [...(days.get(day) ?? []), meeting]);
    }

    const dayLabel = (iso: string) =>
        new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', {
            timeZone: timezone,
            weekday: 'long',
            day: 'numeric',
            month: 'long',
        }).format(new Date(iso));

    return (
        <>
            <Head title={t('meetings.title')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            {t('meetings.title')}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {t('meetings.description')}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        {props.canManage && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        aria-label={t('meetings.defaultPlace')}
                                    >
                                        <Settings2 />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuLabel>
                                        {t('meetings.defaultPlace')}
                                    </DropdownMenuLabel>
                                    <DropdownMenuRadioGroup
                                        value={props.defaultProvider}
                                        onValueChange={(provider) =>
                                            router.post(
                                                settings.url(),
                                                { provider },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {props.providers.map((provider) => (
                                            <DropdownMenuRadioItem
                                                key={provider}
                                                value={provider}
                                            >
                                                {t(
                                                    `meetings.providers.${provider}`,
                                                )}
                                            </DropdownMenuRadioItem>
                                        ))}
                                    </DropdownMenuRadioGroup>
                                    {props.summaries !== null && (
                                        <>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuCheckboxItem
                                                checked={props.summaries}
                                                onCheckedChange={(on) => {
                                                    if (
                                                        !on ||
                                                        window.confirm(
                                                            t(
                                                                'meetings.summary.off',
                                                            ),
                                                        )
                                                    ) {
                                                        router.post(
                                                            summaries.url(),
                                                            { on },
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        );
                                                    }
                                                }}
                                            >
                                                {t('meetings.summary.setting')}
                                            </DropdownMenuCheckboxItem>
                                        </>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                        {props.canOrganize && (
                            <Button onClick={() => setCreating(true)}>
                                <Plus />
                                {t('meetings.new')}
                            </Button>
                        )}
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <div className="inline-flex rounded-lg border p-0.5">
                        {TABS.map((tab) => (
                            <button
                                key={tab}
                                type="button"
                                onClick={() => go(tab, projectFilter)}
                                className={cn(
                                    'rounded-md px-3 py-1 text-sm',
                                    view === tab
                                        ? 'bg-muted font-medium'
                                        : 'text-muted-foreground',
                                )}
                            >
                                {t(`meetings.tabs.${tab}`)}
                            </button>
                        ))}
                    </div>
                    {props.projects.length > 0 && (
                        <NativeSelect
                            className="w-auto"
                            aria-label={t('meetings.fields.project')}
                            value={projectFilter ?? ''}
                            onChange={(e) =>
                                go(
                                    view,
                                    e.target.value
                                        ? Number(e.target.value)
                                        : null,
                                )
                            }
                        >
                            <option value="">
                                {t('meetings.allProjects')}
                            </option>
                            {props.projects.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name}
                                </option>
                            ))}
                        </NativeSelect>
                    )}
                </div>

                {meetings.length === 0 ? (
                    <p className="rounded-2xl border border-dashed px-4 py-8 text-center text-sm text-muted-foreground">
                        {t(`meetings.empty.${view}`)}
                    </p>
                ) : (
                    [...days.entries()].map(([day, rows]) => (
                        <section key={day} className="space-y-2">
                            <h2 className="text-sm font-semibold">
                                {dayLabel(rows[0].starts_at)}
                            </h2>
                            <ul className="divide-y overflow-hidden rounded-2xl border">
                                {rows.map((meeting) => (
                                    <MeetingRow
                                        key={meeting.id}
                                        meeting={meeting}
                                        timezone={timezone}
                                    />
                                ))}
                            </ul>
                        </section>
                    ))
                )}
            </div>

            <MeetingFormDialog
                open={creating}
                onOpenChange={setCreating}
                people={props.people}
                projects={props.projects}
                providers={props.providers}
                defaultProvider={props.defaultProvider}
                timezone={timezone}
                projectId={projectFilter}
            />
        </>
    );
}

function MeetingRow({
    meeting,
    timezone,
}: {
    meeting: MeetingSummary;
    timezone: string;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const cancelled = meeting.status === 'cancelled';
    const PlaceIcon = meeting.provider === 'in_person' ? MapPin : Video;

    return (
        <li>
            <Link
                href={show.url({ meeting: meeting.id })}
                className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 hover:bg-muted/50"
            >
                <span className="w-28 shrink-0 text-sm tabular-nums">
                    {formatWhen(meeting.starts_at, timezone, locale, false)}
                    {' – '}
                    {formatWhen(meeting.ends_at, timezone, locale, false)}
                </span>
                <span className="flex min-w-0 flex-1 items-center gap-2">
                    {meeting.project && (
                        <ColorDot color={meeting.project.color} />
                    )}
                    <span
                        className={cn(
                            'truncate font-medium',
                            cancelled && 'text-muted-foreground line-through',
                        )}
                        dir="auto"
                    >
                        {meeting.title}
                    </span>
                    {meeting.recurring && (
                        <Repeat
                            className="size-3.5 shrink-0 text-muted-foreground"
                            aria-label={t('meetings.recurring')}
                        />
                    )}
                </span>
                <span className="flex items-center gap-1 text-xs text-muted-foreground">
                    <PlaceIcon className="size-3.5" />
                    {meeting.location ||
                        t(`meetings.providers.${meeting.provider}`)}
                </span>
                <span className="text-xs text-muted-foreground tabular-nums">
                    {t('meetings.acceptedOf', {
                        accepted: meeting.accepted_count,
                        count: meeting.attendee_count,
                    })}
                </span>
                {cancelled ? (
                    <span className="rounded-full bg-destructive/10 px-2 py-0.5 text-xs text-destructive">
                        {t('meetings.cancelledBadge')}
                    </span>
                ) : (
                    meeting.my_response &&
                    !meeting.is_organizer && (
                        <span
                            className={cn(
                                'rounded-full px-2 py-0.5 text-xs',
                                meeting.my_response === 'pending'
                                    ? 'bg-amber-500/10 text-amber-700 dark:text-amber-400'
                                    : 'bg-muted text-muted-foreground',
                            )}
                        >
                            {t(`meetings.responses.${meeting.my_response}`)}
                        </span>
                    )
                )}
            </Link>
        </li>
    );
}

Meetings.layout = {
    breadcrumbs: [
        { title: 'nav.dashboard', href: companyDashboard() },
        { title: 'nav.meetings', href: index() },
    ],
};
