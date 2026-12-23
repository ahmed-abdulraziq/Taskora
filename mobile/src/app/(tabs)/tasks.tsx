import { useRouter } from 'expo-router';
import { FolderKanban, Plus } from 'lucide-react-native';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { StyleSheet, View } from 'react-native';
import type { MyTasks, Project } from '@/api/types';
import { TaskRows } from '@/features/tasks';
import { useFormat } from '@/lib/format';
import { usePolling } from '@/lib/live';
import { useApi } from '@/lib/query';
import {
    Button,
    Dot,
    Empty,
    Page,
    Progress,
    Row,
    Rows,
    Section,
    Segments,
    Text,
} from '@/ui/kit';

const GROUPS = ['overdue', 'today', 'upcoming', 'done'] as const;

export default function Tasks() {
    const { t } = useTranslation();
    const router = useRouter();
    const [tab, setTab] = useState<'mine' | 'projects'>('mine');

    return (
        <View style={{ flex: 1 }}>
            {tab === 'mine' ? (
                <Mine tabs={<Tabs value={tab} onChange={setTab} />} />
            ) : (
                <Projects tabs={<Tabs value={tab} onChange={setTab} />} />
            )}
            <Button
                icon={Plus}
                label={t('tasks.new')}
                style={styles.add}
                onPress={() => router.push('/task/new')}
            />
        </View>
    );
}

function Tabs(props: {
    value: 'mine' | 'projects';
    onChange: (tab: 'mine' | 'projects') => void;
}) {
    const { t } = useTranslation();

    return (
        <Segments
            {...props}
            options={[
                { value: 'mine', label: t('nav.myTasks') },
                { value: 'projects', label: t('nav.projects') },
            ]}
        />
    );
}

function Mine({ tabs }: { tabs: React.ReactNode }) {
    const { t } = useTranslation();
    const format = useFormat();
    const query = useApi<{ data: MyTasks }>('my-tasks', {
        every: usePolling(),
    });

    return (
        <Page of={query} contentStyle={styles.page}>
            {tabs}
            {GROUPS.map((group) => {
                const tasks = query.data?.data[group] ?? [];

                // An empty group is only worth a line for what is ahead.
                if (tasks.length === 0 && group !== 'upcoming') {
                    return null;
                }

                return (
                    <Section
                        key={group}
                        title={`${t(`myTasks.groups.${group}`)} · ${format.number(tasks.length)}`}
                    >
                        {tasks.length > 0 ? (
                            <TaskRows tasks={tasks} />
                        ) : (
                            <Text size="small" color="muted">
                                {t(`myTasks.empty.${group}`)}
                            </Text>
                        )}
                    </Section>
                );
            })}
        </Page>
    );
}

function Projects({ tabs }: { tabs: React.ReactNode }) {
    const { t } = useTranslation();
    const router = useRouter();
    const format = useFormat();
    const query = useApi<{ data: Project[] }>('projects');
    const projects = query.data?.data ?? [];

    return (
        <Page of={query} contentStyle={styles.page}>
            {tabs}
            {projects.length === 0 ? (
                <Empty icon={FolderKanban} text={t('nav.noProjects')} />
            ) : (
                <Rows>
                    {projects.map((project, i) => (
                        <Row
                            key={project.id}
                            first={i === 0}
                            lead={<Dot color={project.color} size={12} />}
                            title={project.name}
                            chevron
                            onPress={() =>
                                router.push(`/project/${project.key}`)
                            }
                            detail={
                                <View style={{ gap: 6 }}>
                                    <Text size="small" color="muted">
                                        {t(
                                            `projects.statuses.${project.status}`,
                                        )}
                                        {' · '}
                                        {t('mobile.openTasks', {
                                            count: project.open_tasks_count,
                                        })}
                                        {' · '}
                                        {format.percent(project.progress)}
                                    </Text>
                                    <Progress
                                        percent={project.progress}
                                        color={project.color}
                                    />
                                </View>
                            }
                        />
                    ))}
                </Rows>
            )}
        </Page>
    );
}

const styles = StyleSheet.create({
    page: { paddingBottom: 96 },
    add: {
        position: 'absolute',
        bottom: 16,
        end: 16,
        borderRadius: 24,
        boxShadow: '0 4px 12px rgba(0,0,0,0.18)',
    },
});
