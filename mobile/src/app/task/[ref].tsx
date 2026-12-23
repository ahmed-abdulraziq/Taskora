import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { Clock, Pencil, Plus } from 'lucide-react-native';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { View } from 'react-native';
import { formatDuration } from '@web/lib/duration';
import { TASK_PRIORITIES } from '@web/lib/task-options';
import { api } from '@/api/client';
import type { Comment, Project, Task, TaskDetail } from '@/api/types';
import { Comments, useSendComment } from '@/features/comments';
import { Composer } from '@/features/composer';
import { LogTime } from '@/features/log-time';
import {
    DoneButton,
    PRIORITY_COLORS,
    TASK_TOUCHES,
    TaskRows,
} from '@/features/tasks';
import { TimerButton } from '@/features/timer';
import { useFormat } from '@/lib/format';
import { useProjectUpdates, usePolling } from '@/lib/live';
import { useAction, useApi } from '@/lib/query';
import { DateField } from '@/ui/date-field';
import {
    Avatar,
    Badge,
    Button,
    Card,
    Dot,
    Field,
    IconButton,
    Page,
    Picker,
    Row,
    Rows,
    Section,
    Sheet,
    Text,
} from '@/ui/kit';

type Editing = 'status' | 'priority' | 'assignees' | 'due' | 'text' | null;

export default function TaskScreen() {
    const { ref } = useLocalSearchParams<{ ref: string }>();
    const { t } = useTranslation();
    const router = useRouter();
    const format = useFormat();
    const polling = usePolling();
    const [editing, setEditing] = useState<Editing>(null);
    const [logging, setLogging] = useState(false);
    const query = useApi<TaskDetail>(`tasks/${ref}`, { every: polling });
    const task = query.data?.data;
    const can = query.data?.can;
    const commentsPath = `tasks/${task?.id}/comments`;
    const comments = useApi<{ data: Comment[] }>(commentsPath, {
        enabled: Boolean(task),
        every: polling,
    });
    const project = useApi<{ data: Project }>(`projects/${task?.project.key}`, {
        enabled: Boolean(task),
    });
    const subtasks = useApi<{ data: Task[] }>(
        `projects/${task?.project.key}/tasks?parent_id=${task?.id}`,
        { enabled: Boolean(task && task.subtasks_count > 0) },
    );
    const send = useSendComment(commentsPath);
    useProjectUpdates(task?.project_id);

    const update = useAction(
        (body: Record<string, unknown>) =>
            api(`tasks/${task?.id}`, { method: 'PATCH', body }),
        { touches: TASK_TOUCHES },
    );
    const move = useAction(
        (status: number) =>
            api(`tasks/${task?.id}/move`, {
                method: 'POST',
                body: { status_id: status },
            }),
        { touches: TASK_TOUCHES },
    );

    const edit = (what: Editing) =>
        can?.edit ? () => setEditing(what) : undefined;
    const members = project.data?.data.members ?? [];
    const assigned = task?.assignees.map((p) => p.id) ?? [];

    return (
        <>
            <Stack.Screen options={{ title: ref }} />
            <Page
                of={task ? [query, comments] : query}
                footer={
                    can?.comment ? (
                        <Composer
                            placeholder={t('mobile.comment')}
                            people={members}
                            onSend={send}
                        />
                    ) : undefined
                }
            >
                {task && (
                    <>
                        <Card>
                            <View
                                style={{
                                    flexDirection: 'row',
                                    gap: 12,
                                    alignItems: 'flex-start',
                                }}
                            >
                                <View style={{ paddingTop: 2 }}>
                                    <DoneButton
                                        task={task}
                                        disabled={!can?.edit}
                                    />
                                </View>
                                <Text
                                    size="heading"
                                    style={{ flex: 1 }}
                                    selectable
                                >
                                    {task.title}
                                </Text>
                                {can?.edit && (
                                    <IconButton
                                        icon={Pencil}
                                        label={t('collaboration.comments.edit')}
                                        color="muted"
                                        onPress={() => setEditing('text')}
                                    />
                                )}
                            </View>
                            {task.description && (
                                <Text color="muted" selectable>
                                    {task.description}
                                </Text>
                            )}
                            {(task.labels.length > 0 || task.is_blocked) && (
                                <View
                                    style={{
                                        flexDirection: 'row',
                                        flexWrap: 'wrap',
                                        gap: 6,
                                    }}
                                >
                                    {task.is_blocked && (
                                        <Badge
                                            color="red"
                                            label={t('tasks.blocked')}
                                        />
                                    )}
                                    {task.labels.map((label) => (
                                        <Badge
                                            key={label.id}
                                            color={label.color}
                                            label={label.name}
                                        />
                                    ))}
                                </View>
                            )}
                            {can?.log_time && (
                                <View
                                    style={{
                                        flexDirection: 'row',
                                        alignItems: 'center',
                                        gap: 12,
                                    }}
                                >
                                    <TimerButton taskId={task.id} />
                                    <Text
                                        size="small"
                                        color="muted"
                                        style={{ flex: 1 }}
                                    >
                                        {task.estimate_minutes
                                            ? `${t('time.estimate')}: ${formatDuration(task.estimate_minutes * 60)}`
                                            : t('time.timer')}
                                    </Text>
                                    <Button
                                        kind="ghost"
                                        icon={Clock}
                                        label={t('time.addManual')}
                                        onPress={() => setLogging(true)}
                                    />
                                </View>
                            )}
                        </Card>

                        <Rows>
                            <Row
                                first
                                title={t('tasks.fields.project')}
                                chevron
                                end={
                                    <View style={line}>
                                        <Dot color={task.project.color} />
                                        <Text size="small">
                                            {task.project.name}
                                        </Text>
                                    </View>
                                }
                                onPress={() =>
                                    router.push(`/project/${task.project.key}`)
                                }
                            />
                            <Row
                                title={t('tasks.fields.status')}
                                chevron={can?.edit}
                                end={
                                    <Badge
                                        color={task.status.color}
                                        label={task.status.name}
                                    />
                                }
                                onPress={edit('status')}
                            />
                            <Row
                                title={t('tasks.fields.assignees')}
                                chevron={can?.edit}
                                end={
                                    <View style={[line, { gap: 4 }]}>
                                        {task.assignees.length === 0 && (
                                            <Text size="small" color="muted">
                                                {t('common.none')}
                                            </Text>
                                        )}
                                        {task.assignees.length === 1 && (
                                            <Text size="small">
                                                {task.assignees[0]?.name}
                                            </Text>
                                        )}
                                        {task.assignees.slice(0, 4).map((p) => (
                                            <Avatar
                                                key={p.id}
                                                person={p}
                                                size={26}
                                            />
                                        ))}
                                    </View>
                                }
                                onPress={edit('assignees')}
                            />
                            <Row
                                title={t('tasks.fields.priority')}
                                chevron={can?.edit}
                                end={
                                    <Badge
                                        color={PRIORITY_COLORS[task.priority]}
                                        label={t(
                                            `tasks.priorities.${task.priority}`,
                                        )}
                                    />
                                }
                                onPress={edit('priority')}
                            />
                            <Row
                                title={t('tasks.fields.dueOn')}
                                chevron={can?.edit}
                                end={
                                    <Text
                                        size="small"
                                        color={
                                            task.is_overdue
                                                ? 'danger'
                                                : task.due_on
                                                  ? 'text'
                                                  : 'muted'
                                        }
                                    >
                                        {task.due_on
                                            ? format.day(task.due_on)
                                            : t('common.none')}
                                    </Text>
                                }
                                onPress={edit('due')}
                            />
                        </Rows>

                        {(task.subtasks_count > 0 ||
                            (can?.edit && !task.parent_id)) && (
                            <Section
                                title={
                                    task.subtasks_count > 0
                                        ? `${t('tasks.subtasks')} · ${t('tasks.subtasksProgress', { done: task.subtasks_done_count, total: task.subtasks_count })}`
                                        : t('tasks.subtasks')
                                }
                                action={
                                    can?.edit && !task.parent_id ? (
                                        <IconButton
                                            icon={Plus}
                                            label={t('tasks.addSubtask')}
                                            color="primary"
                                            onPress={() =>
                                                router.push({
                                                    pathname: '/task/new',
                                                    params: {
                                                        project:
                                                            task.project.key,
                                                        parent: task.id,
                                                    },
                                                })
                                            }
                                        />
                                    ) : undefined
                                }
                            >
                                {subtasks.data && (
                                    <TaskRows
                                        tasks={subtasks.data.data}
                                        showProject={false}
                                    />
                                )}
                            </Section>
                        )}

                        <Comments
                            comments={comments.data?.data ?? []}
                            path={commentsPath}
                        />

                        <Picker
                            open={editing === 'status'}
                            onClose={() => setEditing(null)}
                            title={t('tasks.fields.status')}
                            value={task.status_id}
                            options={(project.data?.data.statuses ?? []).map(
                                (s) => ({
                                    value: s.id,
                                    label: s.name,
                                    lead: <Dot color={s.color} />,
                                }),
                            )}
                            onPick={(id) => {
                                setEditing(null);
                                move.mutate(id);
                            }}
                        />
                        <Picker
                            open={editing === 'priority'}
                            onClose={() => setEditing(null)}
                            title={t('tasks.fields.priority')}
                            value={task.priority}
                            options={TASK_PRIORITIES.map((p) => ({
                                value: p,
                                label: t(`tasks.priorities.${p}`),
                                lead: <Dot color={PRIORITY_COLORS[p]} />,
                            }))}
                            onPick={(priority) => {
                                setEditing(null);
                                update.mutate({ priority });
                            }}
                        />
                        <Picker
                            open={editing === 'assignees'}
                            onClose={() => setEditing(null)}
                            title={t('tasks.fields.assignees')}
                            value={assigned}
                            options={members.map((p) => ({
                                value: p.id,
                                label: p.name,
                                lead: <Avatar person={p} size={28} />,
                            }))}
                            onPick={(id) =>
                                update.mutate({
                                    assignee_ids: assigned.includes(id)
                                        ? assigned.filter((a) => a !== id)
                                        : [...assigned, id],
                                })
                            }
                        />
                        <Sheet
                            open={editing === 'due'}
                            onClose={() => setEditing(null)}
                            title={t('tasks.fields.dueOn')}
                        >
                            <DateField
                                label={t('tasks.fields.dueOn')}
                                value={task.due_on}
                                clearable
                                onChange={(due_on) => update.mutate({ due_on })}
                            />
                        </Sheet>
                        <Sheet
                            open={editing === 'text'}
                            onClose={() => setEditing(null)}
                            title={task.ref}
                        >
                            <TextForm
                                task={task}
                                busy={update.isPending}
                                onSave={(body) =>
                                    update.mutate(body, {
                                        onSuccess: () => setEditing(null),
                                    })
                                }
                            />
                        </Sheet>
                        <LogTime
                            open={logging}
                            onClose={() => setLogging(false)}
                            task={task}
                        />
                    </>
                )}
            </Page>
        </>
    );
}

const line = { flexDirection: 'row', alignItems: 'center', gap: 6 } as const;

function TextForm({
    task,
    busy,
    onSave,
}: {
    task: Task;
    busy: boolean;
    onSave: (body: { title: string; description: string | null }) => void;
}) {
    const { t } = useTranslation();
    const [title, setTitle] = useState(task.title);
    const [description, setDescription] = useState(task.description ?? '');

    return (
        <>
            <Field
                label={t('tasks.fields.title')}
                value={title}
                onChangeText={setTitle}
                maxLength={255}
            />
            <Field
                label={t('tasks.fields.description')}
                value={description}
                onChangeText={setDescription}
                placeholder={t('tasks.descriptionPlaceholder')}
                multiline
            />
            <Button
                label={t('common.save')}
                busy={busy}
                disabled={title.trim() === ''}
                onPress={() =>
                    onSave({
                        title: title.trim(),
                        description: description.trim() || null,
                    })
                }
            />
        </>
    );
}
