import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { TASK_PRIORITIES } from '@web/lib/task-options';
import { api, ApiError } from '@/api/client';
import type { Project, Priority, Task } from '@/api/types';
import { PRIORITY_COLORS, TASK_TOUCHES } from '@/features/tasks';
import { useAction, useApi, useErrorText } from '@/lib/query';
import { useSession } from '@/lib/session';
import { DateField } from '@/ui/date-field';
import {
    Avatar,
    Button,
    Dot,
    Field,
    Page,
    Picker,
    Select,
    Text,
} from '@/ui/kit';

/** Quick add: a title and a project are enough. */
export default function NewTask() {
    const params = useLocalSearchParams<{
        project?: string;
        parent?: string;
    }>();
    const { t } = useTranslation();
    const router = useRouter();
    const { user } = useSession();
    const errorText = useErrorText();
    const projects = useApi<{ data: Project[] }>('projects');
    const [picked, setPicked] = useState(params.project ?? null);
    const key = picked ?? projects.data?.data[0]?.key;
    const project = useApi<{ data: Project }>(`projects/${key}`, {
        enabled: Boolean(key),
    });
    const [title, setTitle] = useState('');
    const [description, setDescription] = useState('');
    const [priority, setPriority] = useState<Priority>('medium');
    const [due, setDue] = useState<string | null>(null);
    const [assignees, setAssignees] = useState<number[] | null>(null);
    const [open, setOpen] = useState<
        'project' | 'priority' | 'assignees' | null
    >(null);
    const members = project.data?.data.members ?? [];
    // Someone adding a task on the phone usually means it for themselves.
    const people =
        assignees ?? members.filter((p) => p.id === user?.id).map((p) => p.id);
    const current = projects.data?.data.find((p) => p.key === key);

    const create = useAction(
        () =>
            api<{ data: Task }>(`projects/${key}/tasks`, {
                method: 'POST',
                body: {
                    title: title.trim(),
                    description: description.trim() || null,
                    priority,
                    due_on: due,
                    assignee_ids: people,
                    ...(params.parent
                        ? { parent_id: Number(params.parent) }
                        : {}),
                },
            }),
        {
            touches: TASK_TOUCHES,
            silent: true,
            onDone: ({ data }) => {
                router.back();
                router.push(`/task/${data.ref}`);
            },
        },
    );
    const error = create.error instanceof ApiError ? create.error : null;

    return (
        <Page of={projects} contentStyle={{ gap: 16 }}>
            {projects.data?.data.length === 0 && (
                <Text color="muted">{t('nav.noProjects')}</Text>
            )}
            <Field
                label={t('tasks.fields.title')}
                value={title}
                onChangeText={setTitle}
                maxLength={255}
                autoFocus
                error={error?.field('title')}
            />
            {!params.parent && (
                <Select
                    label={t('tasks.fields.project')}
                    value={current?.name ?? t('common.none')}
                    lead={current && <Dot color={current.color} />}
                    onPress={() => setOpen('project')}
                />
            )}
            <Select
                label={t('tasks.fields.assignees')}
                value={
                    members
                        .filter((p) => people.includes(p.id))
                        .map((p) => p.name)
                        .join('، ') || t('common.none')
                }
                onPress={() => setOpen('assignees')}
                error={error?.field('assignee_ids')}
            />
            <Select
                label={t('tasks.fields.priority')}
                value={t(`tasks.priorities.${priority}`)}
                lead={<Dot color={PRIORITY_COLORS[priority]} />}
                onPress={() => setOpen('priority')}
            />
            <DateField
                label={t('tasks.fields.dueOn')}
                value={due}
                onChange={setDue}
                clearable
                error={error?.field('due_on')}
            />
            <Field
                label={t('tasks.fields.description')}
                value={description}
                onChangeText={setDescription}
                placeholder={t('tasks.descriptionPlaceholder')}
                multiline
                error={error?.field('description')}
            />
            {create.error && error?.status !== 422 && (
                <Text size="small" color="danger">
                    {errorText(create.error)}
                </Text>
            )}
            <Button
                label={t('tasks.create')}
                busy={create.isPending}
                disabled={title.trim() === '' || !key}
                onPress={() => create.mutate()}
            />

            <Picker
                open={open === 'project'}
                onClose={() => setOpen(null)}
                title={t('tasks.fields.project')}
                value={key}
                options={(projects.data?.data ?? []).map((p) => ({
                    value: p.key,
                    label: p.name,
                    lead: <Dot color={p.color} />,
                }))}
                onPick={(next) => {
                    setPicked(next);
                    setAssignees(null);
                    setOpen(null);
                }}
            />
            <Picker
                open={open === 'priority'}
                onClose={() => setOpen(null)}
                title={t('tasks.fields.priority')}
                value={priority}
                options={TASK_PRIORITIES.map((p) => ({
                    value: p,
                    label: t(`tasks.priorities.${p}`),
                    lead: <Dot color={PRIORITY_COLORS[p]} />,
                }))}
                onPick={(next) => {
                    setPriority(next);
                    setOpen(null);
                }}
            />
            <Picker
                open={open === 'assignees'}
                onClose={() => setOpen(null)}
                title={t('tasks.fields.assignees')}
                value={people}
                options={members.map((p) => ({
                    value: p.id,
                    label: p.name,
                    lead: <Avatar person={p} size={28} />,
                }))}
                onPick={(id) =>
                    setAssignees(
                        people.includes(id)
                            ? people.filter((p) => p !== id)
                            : [...people, id],
                    )
                }
            />
        </Page>
    );
}
