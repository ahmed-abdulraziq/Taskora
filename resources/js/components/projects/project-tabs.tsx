import { Link, router, usePage } from '@inertiajs/react';
import { Download, FolderOpen, Settings, Users } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    AddScheduleButton,
    useAddSchedule,
} from '@/components/calendar/add-schedule';
import { MilestoneDialog } from '@/components/calendar/milestone-dialog';
import { MilestonesPanel } from '@/components/calendar/milestones-panel';
import { Timeline } from '@/components/calendar/timeline';
import { ActivityList } from '@/components/collaboration/activity-list';
import { CommentThread } from '@/components/collaboration/comment-thread';
import { ItemIcon } from '@/components/files/file-icon';
import { useShortDate } from '@/components/files/use-short-date';
import { PersonAvatar } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';
import { useTaskDrawer } from '@/hooks/use-task-drawer';
import { formatBytes } from '@/lib/files';
import { index as files } from '@/routes/files';
import { download } from '@/routes/files/items';
import {
    activity as activityTab,
    settings,
    timeline as timelineTab,
} from '@/routes/projects';
import { store as storeComment } from '@/routes/projects/comments';
import type {
    ActivityPage,
    CalendarMilestone,
    ColorName,
    CommentItem,
    FileItem,
    MeetingFormOptions,
    Milestone,
    Person,
    ProjectRole,
    TeamSummary,
    TimelineData,
} from '@/types';

/** The most files the Files tab lists; the library has the rest. */
const FILES_LIMIT = 300;

/**
 * The Files tab (T-405): the project's files and its tasks' attachments
 * in one list, newest first.
 */
export function ProjectFilesTab({
    data,
}: {
    data: { folder_id: number; files: FileItem[] };
}) {
    const { t } = useTranslation();
    const shortDate = useShortDate();
    const drawer = useTaskDrawer();

    return (
        <div className="grid gap-3">
            <div className="flex items-center gap-2">
                <p className="me-auto text-sm text-muted-foreground">
                    {data.files.length >= FILES_LIMIT &&
                        t('projects.filesLimit', { count: FILES_LIMIT })}
                </p>
                <Button variant="outline" size="sm" asChild>
                    <Link
                        href={files.url(undefined, {
                            query: { folder: data.folder_id },
                        })}
                    >
                        <FolderOpen className="size-4" />
                        {t('projects.openLibrary')}
                    </Link>
                </Button>
            </div>

            {data.files.length === 0 ? (
                <p className="rounded-xl border border-dashed px-4 py-10 text-center text-sm text-muted-foreground">
                    {t('projects.filesEmpty')}
                </p>
            ) : (
                <ul className="divide-y rounded-2xl border bg-card">
                    {data.files.map((file) => (
                        <li
                            key={file.id}
                            className="flex items-center gap-3 px-3 py-2"
                        >
                            <ItemIcon item={file} />
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-sm" dir="auto">
                                    {file.name}
                                </p>
                                <p className="flex flex-wrap gap-x-1.5 text-xs text-muted-foreground">
                                    {file.task ? (
                                        <button
                                            type="button"
                                            className="font-medium text-primary hover:underline"
                                            onClick={() =>
                                                drawer.open(file.task!.ref)
                                            }
                                        >
                                            {file.task.ref}
                                        </button>
                                    ) : (
                                        file.location && (
                                            <span dir="auto">
                                                {file.location}
                                            </span>
                                        )
                                    )}
                                    <span>· {formatBytes(file.size)}</span>
                                    {file.uploaded_by && (
                                        <span>· {file.uploaded_by.name}</span>
                                    )}
                                    {file.updated_at && (
                                        <span>
                                            · {shortDate(file.updated_at)}
                                        </span>
                                    )}
                                </p>
                            </div>
                            {file.can.download && (
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="size-8"
                                    asChild
                                >
                                    <a
                                        href={download.url({ file: file.id })}
                                        aria-label={t('files.download')}
                                        title={t('files.download')}
                                    >
                                        <Download className="size-4" />
                                    </a>
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

/**
 * The Members tab (T-405): who works on the project and in what role,
 * and the teams it belongs to.
 */
export function ProjectMembersTab({
    projectKey,
    members,
    teams,
    canManage,
}: {
    projectKey: string;
    members: (Person & { role: ProjectRole })[];
    teams: TeamSummary[];
    canManage: boolean;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();

    return (
        <div className="grid max-w-2xl gap-3">
            <div className="flex items-center gap-2">
                <p className="me-auto flex items-center gap-1.5 text-sm text-muted-foreground">
                    <Users className="size-4" />
                    {t('teams.memberCount', { count: members.length })}
                </p>
                {canManage && (
                    <Button variant="outline" size="sm" asChild>
                        <Link href={settings({ project: projectKey })}>
                            <Settings className="size-4" />
                            {t('projects.manageMembers')}
                        </Link>
                    </Button>
                )}
            </div>

            {members.length === 0 ? (
                <p className="rounded-xl border border-dashed px-4 py-10 text-center text-sm text-muted-foreground">
                    {t('projects.membersEmpty')}
                </p>
            ) : (
                <ul className="divide-y rounded-2xl border bg-card">
                    {members.map((member) => (
                        <li
                            key={member.id}
                            className="flex items-center gap-3 px-3 py-2.5"
                        >
                            <PersonAvatar person={member} className="size-8" />
                            <span
                                className="min-w-0 flex-1 truncate text-sm font-medium"
                                dir="auto"
                            >
                                {member.name}
                            </span>
                            <span className="rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground">
                                {t(`projects.roles.${member.role}`)}
                            </span>
                        </li>
                    ))}
                </ul>
            )}

            {teams.length > 0 && (
                <p className="text-sm text-muted-foreground">
                    {t('projects.teamsLine', {
                        teams: new Intl.ListFormat(locale, {
                            type: 'conjunction',
                        }).format(teams.map((team) => team.name)),
                    })}
                </p>
            )}
        </div>
    );
}

/**
 * The Activity tab (T-402, T-405): the project's discussion beside the
 * log of everything that changed, newest first.
 */
export function ProjectActivityTab({
    projectKey,
    archived,
    canComment,
    canPostInternal,
    people,
    discussion,
    activity,
}: {
    projectKey: string;
    archived: boolean;
    canComment: boolean;
    canPostInternal: boolean;
    people: Person[];
    discussion: CommentItem[];
    activity: ActivityPage;
}) {
    const { t } = useTranslation();
    const drawer = useTaskDrawer();
    const { url } = usePage();
    const older = url.includes('before=');

    return (
        <div className="grid items-start gap-6 lg:grid-cols-2">
            <section className="grid gap-3 rounded-2xl border bg-card p-4">
                <div>
                    <h2 className="font-semibold">
                        {t('collaboration.comments.discussion')}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {t('collaboration.comments.discussionHelp')}
                    </p>
                </div>
                <CommentThread
                    comments={discussion}
                    people={people}
                    postUrl={
                        canComment
                            ? storeComment.url({ project: projectKey })
                            : null
                    }
                    allowFiles
                    allowInternal={canPostInternal}
                    closedNotice={
                        archived ? t('collaboration.comments.closed') : null
                    }
                />
            </section>

            <section className="grid gap-3 rounded-2xl border bg-card p-4">
                <h2 className="font-semibold">
                    {t('collaboration.activity.title')}
                </h2>
                <ActivityList
                    items={activity.items}
                    onOpenTask={(ref) => drawer.open(ref)}
                />
                <div className="flex gap-2">
                    {older && (
                        <Button variant="ghost" size="sm" asChild>
                            <Link
                                href={activityTab({ project: projectKey })}
                                preserveScroll
                            >
                                {t('collaboration.activity.newest')}
                            </Link>
                        </Button>
                    )}
                    {activity.next && (
                        <Button variant="outline" size="sm" asChild>
                            <Link
                                href={activityTab(
                                    { project: projectKey },
                                    { query: { before: activity.next } },
                                )}
                                preserveScroll
                            >
                                {t('collaboration.activity.older')}
                            </Link>
                        </Button>
                    )}
                </div>
            </section>
        </div>
    );
}

/**
 * The Timeline tab (T-302, T-304): the project's week or day, its
 * milestones with their progress, and Add Schedule for the project.
 */
export function ProjectTimelineTab({
    project,
    timeline,
    milestones,
    meetingForm,
    canEdit,
}: {
    project: { id: number; key: string; name: string; color: ColorName };
    timeline: TimelineData;
    milestones: Milestone[];
    meetingForm: MeetingFormOptions | null;
    canEdit: boolean;
}) {
    const { t } = useTranslation();
    const drawer = useTaskDrawer();
    const [milestone, setMilestone] = useState<CalendarMilestone | null>(null);
    const schedule = useAddSchedule({
        projects: canEdit ? [project] : [],
        meetingForm,
        projectId: project.id,
        defaultDate: timeline.date,
    });

    const navigate = (mode: TimelineData['mode'], date: string) =>
        router.get(
            timelineTab.url(
                { project: project.key },
                {
                    query: {
                        ...(mode === 'week' ? {} : { mode }),
                        ...(date === timeline.today ? {} : { date }),
                    },
                },
            ),
            {},
            {
                only: ['timeline', 'milestones'],
                preserveState: true,
                preserveScroll: true,
            },
        );

    return (
        <div className="grid gap-4">
            <Timeline
                data={timeline}
                title={t('calendar.timeline.title')}
                subtitle={t('calendar.timeline.subtitle')}
                onNavigate={navigate}
                onOpenTask={drawer.open}
                onOpenMilestone={(m) => m.can_edit && setMilestone(m)}
                onAdd={
                    schedule.kinds.length > 0
                        ? (date) => schedule.start(date)
                        : undefined
                }
                actions={
                    <AddScheduleButton
                        kinds={schedule.kinds}
                        onPick={(kind) => schedule.start(timeline.date, kind)}
                    />
                }
            />
            <MilestonesPanel
                project={project}
                milestones={milestones}
                canEdit={canEdit}
                date={timeline.date}
            />
            {schedule.element}
            <MilestoneDialog
                open={milestone !== null}
                onOpenChange={(open) => !open && setMilestone(null)}
                projects={[project]}
                milestone={milestone}
            />
        </div>
    );
}
