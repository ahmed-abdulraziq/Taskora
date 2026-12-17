import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { NewProjectDialog } from '@/components/projects/new-project-dialog';
import { StatsCards } from '@/components/dashboard/stats-cards';
import { ProjectList } from '@/components/projects/project-list';
import { TaskDrawer } from '@/components/projects/task-drawer';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import type {
    DashboardStats,
    Project,
    Task,
    TaskDrawerData,
    TeamSummary,
} from '@/types';

type Props = {
    projects: Project[];
    tasks: Task[];
    stats: DashboardStats;
    teams: TeamSummary[];
    canCreate: boolean;
    drawer: TaskDrawerData | null;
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
    drawer,
}: Props) {
    const { t } = useTranslation();
    const { auth } = usePage().props;
    const [creating, setCreating] = useState(false);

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

                <StatsCards stats={stats} projects={projects} />

                <ProjectList
                    projects={projects}
                    tasks={tasks}
                    emptyAction={newButton}
                />
            </div>

            <NewProjectDialog
                open={creating}
                onOpenChange={setCreating}
                teams={teams}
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
