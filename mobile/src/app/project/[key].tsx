import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { ListTodo, Plus } from 'lucide-react-native';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { View } from 'react-native';
import type { Comment, Project, Task } from '@/api/types';
import { Comments, useSendComment } from '@/features/comments';
import { Composer } from '@/features/composer';
import { TaskRows } from '@/features/tasks';
import { useFormat } from '@/lib/format';
import { usePolling, useProjectUpdates } from '@/lib/live';
import { useApi, useApiPages } from '@/lib/query';
import { useSession } from '@/lib/session';
import {
    Button,
    Card,
    Empty,
    IconButton,
    Page,
    Progress,
    Section,
    Segments,
    Text,
} from '@/ui/kit';

type TaskPage = { data: Task[]; meta: { next_cursor: string | null } };

export default function ProjectScreen() {
    const { key } = useLocalSearchParams<{ key: string }>();
    const { t } = useTranslation();
    const router = useRouter();
    const format = useFormat();
    const polling = usePolling();
    const { user } = useSession();
    const [tab, setTab] = useState<'tasks' | 'comments'>('tasks');
    const query = useApi<{ data: Project }>(`projects/${key}`);
    const tasks = useApiPages<TaskPage>(
        `projects/${key}/tasks`,
        (page) =>
            page.meta.next_cursor ? `cursor=${page.meta.next_cursor}` : null,
        { every: polling },
    );
    const commentsPath = `projects/${key}/comments`;
    const comments = useApi<{ data: Comment[] }>(commentsPath, {
        enabled: tab === 'comments',
        every: polling,
    });
    const send = useSendComment(commentsPath);
    const project = query.data?.data;
    useProjectUpdates(project?.id);

    const mine = project?.members?.find((p) => p.id === user?.id);
    const canAdd = project && !project.archived && mine?.role !== 'viewer';
    const all = tasks.data?.pages.flatMap((page) => page.data) ?? [];

    return (
        <>
            <Stack.Screen
                options={{
                    title: project?.name ?? key,
                    headerRight: () =>
                        canAdd ? (
                            <IconButton
                                icon={Plus}
                                label={t('tasks.new')}
                                color="primary"
                                onPress={() =>
                                    router.push({
                                        pathname: '/task/new',
                                        params: { project: key },
                                    })
                                }
                            />
                        ) : null,
                }}
            />
            <Page
                of={tab === 'tasks' ? [query, tasks] : [query, tasks, comments]}
                footer={
                    tab === 'comments' && project && !project.archived ? (
                        <Composer
                            placeholder={t('mobile.comment')}
                            people={project.members ?? []}
                            onSend={send}
                        />
                    ) : undefined
                }
            >
                {project && (
                    <Card>
                        {project.description && (
                            <Text size="small" color="muted">
                                {project.description}
                            </Text>
                        )}
                        <View
                            style={{
                                flexDirection: 'row',
                                justifyContent: 'space-between',
                            }}
                        >
                            <Text size="small" weight="medium">
                                {t('projects.progress')}:{' '}
                                {format.percent(project.progress)}
                            </Text>
                            {project.due_on && (
                                <Text size="small" color="muted">
                                    {t('tasks.fields.dueOn')}:{' '}
                                    {format.day(project.due_on)}
                                </Text>
                            )}
                        </View>
                        <Progress
                            percent={project.progress}
                            color={project.color}
                        />
                    </Card>
                )}
                <Segments
                    value={tab}
                    onChange={setTab}
                    options={[
                        { value: 'tasks', label: t('mobile.tabs.tasks') },
                        {
                            value: 'comments',
                            label: t('collaboration.comments.discussion'),
                        },
                    ]}
                />
                {tab === 'comments' && (
                    <Comments
                        comments={comments.data?.data ?? []}
                        path={commentsPath}
                    />
                )}
                {tab === 'tasks' && all.length === 0 && (
                    <Empty icon={ListTodo} text={t('projects.noTasks')} />
                )}
                {tab === 'tasks' &&
                    project?.statuses?.map((status) => {
                        const here = all.filter(
                            (task) => task.status_id === status.id,
                        );

                        return here.length > 0 ? (
                            <Section
                                key={status.id}
                                title={`${status.name} · ${format.number(here.length)}`}
                            >
                                <TaskRows
                                    tasks={here}
                                    showProject={false}
                                    showStatus={false}
                                />
                            </Section>
                        ) : null;
                    })}
                {tab === 'tasks' && tasks.hasNextPage && (
                    <Button
                        kind="outline"
                        label={t('mobile.more')}
                        busy={tasks.isFetchingNextPage}
                        onPress={() => void tasks.fetchNextPage()}
                    />
                )}
            </Page>
        </>
    );
}
