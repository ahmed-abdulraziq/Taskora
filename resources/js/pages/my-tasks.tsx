import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { TaskRow, TaskTableHead } from '@/components/projects/project-list';
import { TaskDrawer } from '@/components/projects/task-drawer';
import { cn } from '@/lib/utils';
import { dashboard as companyDashboard } from '@/routes/company';
import { index } from '@/routes/my-tasks';
import type { Task, TaskDrawerData } from '@/types';

type Group = 'overdue' | 'today' | 'upcoming' | 'done';

type Props = {
    groups: Record<Group, Task[]>;
    drawer: TaskDrawerData | null;
};

const ORDER: Group[] = ['overdue', 'today', 'upcoming', 'done'];

/**
 * Every task assigned to the signed-in user, across their projects (T-116):
 * overdue first, then today, upcoming and recently done.
 */
export default function MyTasks({ groups, drawer }: Props) {
    const { t } = useTranslation();
    const total = ORDER.reduce(
        (sum, key) => sum + (key === 'done' ? 0 : groups[key].length),
        0,
    );

    return (
        <>
            <Head title={t('myTasks.title')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold">
                        {t('myTasks.title')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t('myTasks.description', { count: total })}
                    </p>
                </div>

                {ORDER.map((key) => {
                    const tasks = groups[key];

                    if (key === 'done' && tasks.length === 0) {
                        return null;
                    }

                    return (
                        <section key={key} className="space-y-2">
                            <h2
                                className={cn(
                                    'flex items-center gap-2 text-sm font-semibold',
                                    key === 'overdue' &&
                                        tasks.length > 0 &&
                                        'text-destructive',
                                )}
                            >
                                {t(`myTasks.groups.${key}`)}
                                <span className="rounded-full bg-muted px-2 text-xs font-medium text-muted-foreground tabular-nums">
                                    {tasks.length}
                                </span>
                            </h2>
                            {tasks.length === 0 ? (
                                <p className="rounded-2xl border border-dashed px-4 py-3 text-sm text-muted-foreground">
                                    {t(`myTasks.empty.${key}`)}
                                </p>
                            ) : (
                                <div className="overflow-hidden rounded-2xl border">
                                    <table className="w-full table-fixed">
                                        <TaskTableHead
                                            first={t('projects.columns.name')}
                                            timer
                                        />
                                        <tbody>
                                            {tasks.map((task) => (
                                                <TaskRow
                                                    key={task.id}
                                                    task={task}
                                                    canEdit
                                                    showProject
                                                    showTimer
                                                />
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </section>
                    );
                })}
            </div>
            <TaskDrawer data={drawer} />
        </>
    );
}

MyTasks.layout = {
    breadcrumbs: [
        { title: 'nav.dashboard', href: companyDashboard() },
        { title: 'nav.myTasks', href: index() },
    ],
};
