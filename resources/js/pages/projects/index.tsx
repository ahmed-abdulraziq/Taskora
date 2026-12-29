import { Head, Link } from '@inertiajs/react';
import { Archive, Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { DueDate, ProgressBar, ProjectIcon } from '@/components/projects/bits';
import { NewProjectDialog } from '@/components/projects/new-project-dialog';
import { ProjectList } from '@/components/projects/project-list';
import { TaskDrawer } from '@/components/projects/task-drawer';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index, show } from '@/routes/projects';
import type {
    Project,
    ProjectTemplate,
    Task,
    TaskDrawerData,
    TeamSummary,
} from '@/types';

type Props = {
    projects: Project[];
    tasks: Task[];
    archived: boolean;
    archivedCount: number;
    teams: TeamSummary[];
    canCreate: boolean;
    templates: ProjectTemplate[];
    drawer: TaskDrawerData | null;
};

export default function Projects({
    projects,
    tasks,
    archived,
    archivedCount,
    teams,
    canCreate,
    templates,
    drawer,
}: Props) {
    const { t } = useTranslation();
    const [creating, setCreating] = useState(false);

    const newButton = canCreate && (
        <Button onClick={() => setCreating(true)}>
            <Plus className="size-4" />
            {t('projects.new')}
        </Button>
    );

    const tabs = [
        { key: 'active', href: index(), on: !archived },
        {
            key: 'archived',
            href: index(undefined, { query: { archived: 1 } }),
            on: archived,
        },
    ];

    return (
        <>
            <Head title={t('projects.title')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <div className="me-auto">
                        <h1 className="text-2xl font-semibold">
                            {t('projects.title')}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {t('projects.description')}
                        </p>
                    </div>
                    {newButton}
                </div>

                <nav className="flex gap-1 border-b text-sm">
                    {tabs.map((tab) => (
                        <Link
                            key={tab.key}
                            href={tab.href}
                            className={cn(
                                '-mb-px border-b-2 px-3 py-2',
                                tab.on
                                    ? 'border-primary font-medium'
                                    : 'border-transparent text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {t(`projects.tabs.${tab.key}`)}
                            {tab.key === 'archived' && archivedCount > 0 && (
                                <span className="ms-1 text-xs text-muted-foreground">
                                    {archivedCount}
                                </span>
                            )}
                        </Link>
                    ))}
                </nav>

                {archived ? (
                    projects.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('projects.archiveEmpty')}
                        </p>
                    ) : (
                        <ul className="divide-y rounded-2xl border">
                            {projects.map((project) => (
                                <li key={project.id}>
                                    <Link
                                        href={show({ project: project.key })}
                                        className="flex items-center gap-3 px-4 py-3 text-sm hover:bg-muted/40"
                                    >
                                        <Archive className="size-4 text-muted-foreground" />
                                        <ProjectIcon
                                            icon={project.icon}
                                            color={project.color}
                                        />
                                        <span className="flex-1 font-medium">
                                            {project.name}
                                        </span>
                                        <DueDate date={project.due_on} />
                                        <ProgressBar
                                            value={project.progress}
                                            color={project.color}
                                            className="w-40"
                                        />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )
                ) : (
                    <ProjectList
                        projects={projects}
                        tasks={tasks}
                        emptyAction={newButton}
                    />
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

Projects.layout = {
    breadcrumbs: [
        { title: 'nav.dashboard', href: dashboard() },
        { title: 'nav.projects', href: index() },
    ],
};
