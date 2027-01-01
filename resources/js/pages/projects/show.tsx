import { Head, Link, router } from '@inertiajs/react';
import {
    Archive,
    CalendarRange,
    FolderOpen,
    ListTodo,
    GanttChart,
    Github,
    History,
    KanbanSquare,
    List,
    Plus,
    Settings,
    Users,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ProjectGitHubTab } from '@/components/github/project-github-tab';
import { SheetImportButton } from '@/components/imports/sheet-import';
import { NativeSelect } from '@/components/native-select';
import {
    AvatarStack,
    DueDate,
    ProgressBar,
    ProjectIcon,
} from '@/components/projects/bits';
import { BudgetBar } from '@/components/projects/project-budget';
import { NewTaskDialog } from '@/components/projects/new-task-dialog';
import {
    ProjectActivityTab,
    ProjectFilesTab,
    ProjectMembersTab,
    ProjectTimelineTab,
} from '@/components/projects/project-tabs';
import {
    SortableTaskRows,
    TaskTableHead,
} from '@/components/projects/project-list';
import { TaskBoard } from '@/components/projects/task-board';
import { ProjectBacklogTab } from '@/components/sprints/backlog-tab';
import { TaskDrawer } from '@/components/projects/task-drawer';
import { Button } from '@/components/ui/button';
import { useProjectChanges } from '@/hooks/use-live-updates';
import { useLocale } from '@/hooks/use-locale';
import { formatDay } from '@/lib/calendar';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import {
    activity as activityTab,
    backlog as backlogTab,
    board,
    timeline as timelineTab,
    files as filesTab,
    github as githubTab,
    index,
    members as membersTab,
    settings,
    show,
} from '@/routes/projects';
import type {
    ActivityPage,
    BoardSprint,
    CommentItem,
    FileItem,
    MeetingFormOptions,
    Milestone,
    Project,
    ProjectBudget,
    RepositoryFeed,
    SprintPlan,
    SprintReport,
    Task,
    TaskDrawerData,
    TimelineData,
} from '@/types';
import { TASK_TYPES } from '@/lib/task-options';

type View =
    | 'list'
    | 'board'
    | 'backlog'
    | 'timeline'
    | 'files'
    | 'members'
    | 'activity'
    | 'github';

const SHORT_DATE: Intl.DateTimeFormatOptions = {
    day: 'numeric',
    month: 'short',
};

type Props = {
    project: Project &
        Required<Pick<Project, 'statuses' | 'labels' | 'members'>>;
    tasks: Task[];
    view: View;
    can: {
        edit: boolean;
        /** Milestones, sprints and imports: not for a freelancer. */
        plan: boolean;
        manage: boolean;
        delete: boolean;
        comment: boolean;
        postInternal: boolean;
    };
    budget: ProjectBudget | null;
    drawer: TaskDrawerData | null;
    files: { folder_id: number; files: FileItem[] } | null;
    discussion: CommentItem[] | null;
    activity: ActivityPage | null;
    showGithub: boolean;
    github: RepositoryFeed | null;
    timeline: TimelineData | null;
    milestones: Milestone[] | null;
    meetingForm: MeetingFormOptions | null;
    sprint: BoardSprint | null;
    plan: SprintPlan | null;
    report: SprintReport | null;
};

/** What each tab shows that others' changes can make stale. */
const LIVE_PROPS: Record<View, string[]> = {
    list: ['tasks', 'project'],
    board: ['tasks', 'sprint', 'project'],
    backlog: ['plan', 'report', 'project'],
    timeline: ['timeline', 'milestones', 'project'],
    files: ['files', 'project'],
    members: ['project'],
    activity: ['discussion', 'activity', 'project'],
    github: ['github', 'project'],
};

export default function ProjectShow({
    project,
    tasks,
    view,
    can,
    budget,
    drawer,
    files,
    discussion,
    activity,
    showGithub,
    github,
    timeline,
    milestones,
    meetingForm,
    sprint,
    plan,
    report,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [newTaskStatus, setNewTaskStatus] = useState<number | null>(null);
    const [creating, setCreating] = useState(false);
    const [assignee, setAssignee] = useState('');
    const [label, setLabel] = useState('');
    const [type, setType] = useState('');

    // The choice picked for each of the project's own fields.
    const [picked, setPicked] = useState<Record<string, string>>({});
    const choices = (project.task_fields ?? []).filter(
        (field) => field.kind === 'choice',
    );

    const filtered =
        assignee !== '' ||
        label !== '' ||
        type !== '' ||
        Object.values(picked).some((value) => value !== '');
    const shown = useMemo(
        () =>
            tasks.filter(
                (task) =>
                    (assignee === '' ||
                        (task.assignees ?? []).some(
                            (a) => String(a.id) === assignee,
                        )) &&
                    (label === '' ||
                        (task.labels ?? []).some(
                            (l) => String(l.id) === label,
                        )) &&
                    (type === '' || task.type === type) &&
                    Object.entries(picked).every(
                        ([id, value]) =>
                            value === '' || task.fields[id] === value,
                    ),
            ),
        [tasks, assignee, label, type, picked],
    );

    // Others' changes show up without a reload (T-404): the tab's data,
    // and the open task when it is the one that changed.
    useProjectChanges(project.id, (change) => {
        const openTask = drawer && !drawer.missing ? drawer.task.id : null;
        const only = [...LIVE_PROPS[view]];

        if (openTask !== null && change.task_ids.includes(openTask)) {
            only.push('drawer');
        }

        router.reload({ only });
    });

    const tasksView = view === 'list' || view === 'board';

    const openNewTask = (statusId: number | null) => {
        setNewTaskStatus(statusId);
        setCreating(true);
    };

    const views = [
        {
            key: 'list',
            icon: List,
            href: show({ project: project.key }),
        },
        {
            key: 'board',
            icon: KanbanSquare,
            href: board({ project: project.key }),
        },
        {
            key: 'backlog',
            icon: ListTodo,
            href: backlogTab({ project: project.key }),
        },
        {
            key: 'timeline',
            icon: GanttChart,
            href: timelineTab({ project: project.key }),
        },
        {
            key: 'files',
            icon: FolderOpen,
            href: filesTab({ project: project.key }),
        },
        {
            key: 'members',
            icon: Users,
            href: membersTab({ project: project.key }),
        },
        {
            key: 'activity',
            icon: History,
            href: activityTab({ project: project.key }),
        },
        ...(showGithub
            ? [
                  {
                      key: 'github',
                      icon: Github,
                      href: githubTab({ project: project.key }),
                  },
              ]
            : []),
    ];

    return (
        <>
            <Head title={project.name} />
            <div className="flex min-w-0 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-start gap-4">
                    <ProjectIcon
                        icon={project.icon}
                        color={project.color}
                        className="size-11 rounded-xl [&>svg]:size-5"
                    />
                    <div className="me-auto min-w-0">
                        <h1 className="flex items-center gap-2 text-2xl font-semibold">
                            <span className="truncate">{project.name}</span>
                            <span className="rounded bg-muted px-1.5 py-0.5 text-xs font-medium text-muted-foreground">
                                {project.key}
                            </span>
                        </h1>
                        {project.description && (
                            <p className="text-sm text-muted-foreground">
                                {project.description}
                            </p>
                        )}
                        <div className="mt-2 flex flex-wrap items-center gap-4 text-sm">
                            <ProgressBar
                                value={project.progress}
                                color={project.color}
                                className="w-48"
                            />
                            {budget && (
                                <BudgetBar budget={budget} className="w-56" />
                            )}
                            {project.due_on && (
                                <span className="flex items-center gap-1 text-muted-foreground">
                                    {t('projects.fields.dueOn')}
                                    <DueDate date={project.due_on} />
                                </span>
                            )}
                            <AvatarStack people={project.members} max={5} />
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {can.manage && (
                            <Button variant="outline" asChild>
                                <Link href={settings({ project: project.key })}>
                                    <Settings className="size-4" />
                                    {t('projects.settings')}
                                </Link>
                            </Button>
                        )}
                        {can.plan && (
                            <SheetImportButton
                                target="tasks"
                                project={project.key}
                            />
                        )}
                        {can.edit && (
                            <Button onClick={() => openNewTask(null)}>
                                <Plus className="size-4" />
                                {t('tasks.new')}
                            </Button>
                        )}
                    </div>
                </div>

                {project.archived && (
                    <p className="flex items-center gap-2 rounded-lg bg-amber-500/10 px-3 py-2 text-sm text-amber-800 dark:text-amber-300">
                        <Archive className="size-4" />
                        {t('projects.archivedNotice')}
                    </p>
                )}

                <div className="flex flex-wrap items-center gap-2 border-b pb-2">
                    <nav className="me-auto flex flex-wrap gap-1 text-sm">
                        {views.map((tab) => (
                            <Link
                                key={tab.key}
                                href={tab.href}
                                preserveScroll
                                className={cn(
                                    'flex items-center gap-1.5 rounded-md px-3 py-1.5',
                                    view === tab.key
                                        ? 'bg-muted font-medium'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <tab.icon className="size-4" />
                                {t(`projects.views.${tab.key}`)}
                            </Link>
                        ))}
                    </nav>
                    {tasksView && (
                        <>
                            <NativeSelect
                                value={assignee}
                                onChange={(e) => setAssignee(e.target.value)}
                                aria-label={t('tasks.fields.assignees')}
                                className="w-auto"
                            >
                                <option value="">
                                    {t('tasks.filters.anyone')}
                                </option>
                                {project.members.map((m) => (
                                    <option key={m.id} value={m.id}>
                                        {m.name}
                                    </option>
                                ))}
                            </NativeSelect>
                            {project.labels.length > 0 && (
                                <NativeSelect
                                    value={label}
                                    onChange={(e) => setLabel(e.target.value)}
                                    aria-label={t('tasks.fields.labels')}
                                    className="w-auto"
                                >
                                    <option value="">
                                        {t('tasks.filters.anyLabel')}
                                    </option>
                                    {project.labels.map((l) => (
                                        <option key={l.id} value={l.id}>
                                            {l.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            )}
                            <NativeSelect
                                value={type}
                                onChange={(e) => setType(e.target.value)}
                                aria-label={t('tasks.fields.type')}
                                className="w-auto"
                            >
                                <option value="">
                                    {t('tasks.filters.anyType')}
                                </option>
                                {TASK_TYPES.map((ty) => (
                                    <option key={ty} value={ty}>
                                        {t(`tasks.types.${ty}`)}
                                    </option>
                                ))}
                            </NativeSelect>
                            {choices.map((field) => (
                                <NativeSelect
                                    key={field.id}
                                    value={picked[field.id] ?? ''}
                                    onChange={(e) =>
                                        setPicked({
                                            ...picked,
                                            [field.id]: e.target.value,
                                        })
                                    }
                                    aria-label={field.name}
                                    className="w-auto"
                                >
                                    <option value="">
                                        {t('projects.taskFields.any', {
                                            name: field.name,
                                        })}
                                    </option>
                                    {field.options.map((option) => (
                                        <option key={option} value={option}>
                                            {option}
                                        </option>
                                    ))}
                                </NativeSelect>
                            ))}
                        </>
                    )}
                </div>

                {view === 'files' && files && <ProjectFilesTab data={files} />}

                {view === 'members' && (
                    <ProjectMembersTab
                        projectKey={project.key}
                        members={project.members}
                        teams={project.teams ?? []}
                        canManage={can.manage}
                    />
                )}

                {view === 'timeline' && timeline && (
                    <ProjectTimelineTab
                        project={project}
                        timeline={timeline}
                        milestones={milestones ?? []}
                        meetingForm={meetingForm}
                        canEdit={can.plan}
                    />
                )}

                {view === 'backlog' && plan && (
                    <ProjectBacklogTab
                        projectKey={project.key}
                        plan={plan}
                        report={report}
                        canEdit={can.plan}
                        canManage={can.manage}
                    />
                )}

                {view === 'activity' && activity && (
                    <ProjectActivityTab
                        projectKey={project.key}
                        archived={project.archived}
                        canComment={can.comment}
                        canPostInternal={can.postInternal}
                        people={project.members}
                        discussion={discussion ?? []}
                        activity={activity}
                    />
                )}

                {view === 'github' && github && (
                    <ProjectGitHubTab
                        projectKey={project.key}
                        feed={github}
                        canManage={can.manage}
                    />
                )}

                {view === 'board' ? (
                    <>
                        {sprint && (
                            <div className="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border bg-card px-4 py-2.5 text-sm">
                                <span className="font-medium" dir="auto">
                                    {sprint.name}
                                </span>
                                <span className="flex items-center gap-1 text-xs text-muted-foreground">
                                    <CalendarRange className="size-3.5" />
                                    {t('sprints.dates', {
                                        from: formatDay(
                                            sprint.starts_on,
                                            locale,
                                            SHORT_DATE,
                                        ),
                                        to: formatDay(
                                            sprint.ends_on,
                                            locale,
                                            SHORT_DATE,
                                        ),
                                    })}
                                </span>
                                {sprint.days_left !== null && (
                                    <span
                                        className={cn(
                                            'text-xs',
                                            sprint.is_overdue
                                                ? 'font-medium text-red-600 dark:text-red-400'
                                                : 'text-muted-foreground',
                                        )}
                                    >
                                        {sprint.is_overdue
                                            ? t('sprints.overdue', {
                                                  count: 1 - sprint.days_left,
                                              })
                                            : t('sprints.daysLeft', {
                                                  count: sprint.days_left,
                                              })}
                                    </span>
                                )}
                                <div
                                    className="ms-auto flex rounded-md border p-0.5 text-xs"
                                    role="group"
                                    aria-label={t('sprints.boardShows')}
                                >
                                    <Link
                                        href={board({ project: project.key })}
                                        preserveScroll
                                        className={cn(
                                            'rounded px-2 py-1',
                                            sprint.only
                                                ? 'bg-muted font-medium'
                                                : 'text-muted-foreground',
                                        )}
                                    >
                                        {t('sprints.thisSprint')}
                                    </Link>
                                    <Link
                                        href={board(
                                            { project: project.key },
                                            { query: { sprint: 'all' } },
                                        )}
                                        preserveScroll
                                        className={cn(
                                            'rounded px-2 py-1',
                                            !sprint.only
                                                ? 'bg-muted font-medium'
                                                : 'text-muted-foreground',
                                        )}
                                    >
                                        {t('sprints.allTasks')}
                                    </Link>
                                </div>
                            </div>
                        )}
                        {filtered && can.edit && (
                            <p className="text-xs text-muted-foreground">
                                {t('tasks.dragOffWhileFiltered')}
                            </p>
                        )}
                        <TaskBoard
                            statuses={project.statuses}
                            tasks={shown}
                            canEdit={can.edit}
                            filtered={filtered}
                            sprintId={sprint?.only ? sprint.id : null}
                            onAdd={openNewTask}
                        />
                    </>
                ) : view === 'list' ? (
                    <div className="overflow-x-auto rounded-2xl border bg-card">
                        <table className="w-full table-fixed text-sm">
                            <colgroup>
                                <col className="w-14" />
                                <col />
                                <col className="hidden w-24 sm:table-column" />
                                <col className="hidden w-28 md:table-column" />
                                <col className="w-36" />
                                <col className="hidden w-28 lg:table-column" />
                            </colgroup>
                            <TaskTableHead first={t('tasks.fields.title')} />
                            <tbody>
                                <SortableTaskRows
                                    projectKey={project.key}
                                    tasks={shown}
                                    canEdit={can.edit}
                                    sortable={!filtered}
                                    fields={project.task_fields}
                                />
                            </tbody>
                        </table>
                        {shown.length === 0 && (
                            <p className="p-6 text-center text-sm text-muted-foreground">
                                {filtered
                                    ? t('projects.noMatches')
                                    : t('projects.noTasks')}
                            </p>
                        )}
                    </div>
                ) : null}
            </div>

            <NewTaskDialog
                open={creating}
                onOpenChange={setCreating}
                projects={[project]}
                statuses={project.statuses}
                statusId={newTaskStatus ?? project.statuses[0]?.id}
                sprintId={view === 'board' && sprint?.only ? sprint.id : null}
            />
            <TaskDrawer data={drawer} />
        </>
    );
}

ProjectShow.layout = {
    breadcrumbs: [
        { title: 'nav.dashboard', href: dashboard() },
        { title: 'nav.projects', href: index() },
    ],
};
