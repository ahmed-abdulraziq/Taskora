import { Head, Link, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Timeline } from '@/components/calendar/timeline';
import { NewProjectDialog } from '@/components/projects/new-project-dialog';
import { GettingStarted } from '@/components/dashboard/getting-started';
import { StatsCards } from '@/components/dashboard/stats-cards';
import { ProjectList } from '@/components/projects/project-list';
import { TaskDrawer } from '@/components/projects/task-drawer';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useKept } from '@/hooks/use-kept';
import { useTaskDrawer } from '@/hooks/use-task-drawer';
import { dashboard } from '@/routes';
import { index as calendar } from '@/routes/calendar';
import { dashboard as companyDashboard } from '@/routes/company';
import type {
    DashboardStats,
    GettingStartedData,
    Project,
    ProjectTemplate,
    Task,
    TaskDrawerData,
    TeamSummary,
    TimelineData,
} from '@/types';

type Props = {
    projects: Project[];
    /** Deferred: arrives right after the page (T-208). */
    tasks?: Task[];
    stats: DashboardStats;
    teams: TeamSummary[];
    canCreate: boolean;
    templates: ProjectTemplate[];
    /** Until the steps are done or hidden, for Owners and Admins. */
    gettingStarted: GettingStartedData | null;
    drawer: TaskDrawerData | null;
    timeline: TimelineData;
};

/**
 * The company dashboard: the Overall tasks, Project track and Project
 * progress cards, then the project list.
 */
export default function Dashboard({
    projects,
    tasks,
    stats,
    teams,
    canCreate,
    templates,
    gettingStarted,
    drawer,
    timeline,
}: Props) {
    const { t } = useTranslation();
    const { auth } = usePage().props;
    const [creating, setCreating] = useState(false);
    const taskDrawer = useTaskDrawer();
    const listTasks = useKept(tasks);

    const newButton = canCreate && (
        <Button onClick={() => setCreating(true)}>
            <Plus className="size-4" />
            {t('projects.new')}
        </Button>
    );

    return (
        <>
            <Head title={t('dashboard.title')} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <div className="me-auto space-y-1">
                        <h1 className="text-2xl font-semibold">
                            {t('dashboard.greeting', { name: auth.user.name })}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {t('dashboard.intro')}
                        </p>
                    </div>
                    {newButton}
                </div>

                {gettingStarted && (
                    <GettingStarted
                        data={gettingStarted}
                        onNewProject={() => setCreating(true)}
                    />
                )}

                <StatsCards stats={stats} projects={projects} />

                <Timeline
                    data={timeline}
                    title={t('calendar.timeline.title')}
                    subtitle={t('calendar.timeline.mine')}
                    showProject
                    onNavigate={(mode, date) =>
                        mode === 'week'
                            ? router.visit(
                                  calendar.url(
                                      {},
                                      { query: { view: 'week', date } },
                                  ),
                              )
                            : router.get(
                                  companyDashboard.url(
                                      {},
                                      {
                                          query:
                                              date === timeline.today
                                                  ? {}
                                                  : { timeline_date: date },
                                      },
                                  ),
                                  {},
                                  {
                                      only: ['timeline'],
                                      preserveState: true,
                                      preserveScroll: true,
                                  },
                              )
                    }
                    onOpenTask={taskDrawer.open}
                    actions={
                        <Button variant="outline" size="sm" asChild>
                            <Link href={calendar()}>{t('nav.calendar')}</Link>
                        </Button>
                    }
                />

                {listTasks || projects.length === 0 ? (
                    <ProjectList
                        projects={projects}
                        tasks={listTasks ?? []}
                        emptyAction={newButton}
                    />
                ) : (
                    <section
                        className="grid gap-3 rounded-2xl border bg-card p-4"
                        aria-busy="true"
                        aria-label={t('projects.listTitle')}
                    >
                        <Skeleton className="h-6 w-40" />
                        {projects.slice(0, 4).map((project) => (
                            <Skeleton key={project.id} className="h-10" />
                        ))}
                    </section>
                )}
            </div>

            <NewProjectDialog
                open={creating}
                onOpenChange={setCreating}
                teams={teams}
                templates={templates}
            />
            <TaskDrawer data={drawer} />
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'nav.dashboard',
            href: dashboard(),
        },
    ],
};
