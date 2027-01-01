import { router, usePage } from '@inertiajs/react';
import {
    CornerUpLeft,
    History,
    Link2,
    MessageSquare,
    Plus,
    Timer,
    Trash2,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { ActivityList } from '@/components/collaboration/activity-list';
import { CommentThread } from '@/components/collaboration/comment-thread';
import { TaskAttachments } from '@/components/files/task-attachments';
import { TaskGitHubLinks } from '@/components/github/task-github-links';
import { NativeSelect } from '@/components/native-select';
import {
    BlockedBadge,
    RepeatMark,
    ColorDot,
    DueDate,
    StatusBadge,
    TypeIcon,
} from '@/components/projects/bits';
import { LabelPicker, PeoplePicker } from '@/components/projects/pickers';
import { TaskRepeatField } from '@/components/projects/task-repeat-field';
import { EstimateBar } from '@/components/time/estimate-bar';
import { LogTimeDialog, localToday } from '@/components/time/log-time-dialog';
import { TimerButton } from '@/components/time/timer-button';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Textarea } from '@/components/ui/textarea';
import { useLocale } from '@/hooks/use-locale';
import { useTaskDrawer } from '@/hooks/use-task-drawer';
import { cn } from '@/lib/utils';
import { complete, destroy, store as storeTask, update } from '@/routes/tasks';
import { store as storeComment } from '@/routes/tasks/comments';
import dependencyRoutes from '@/routes/tasks/dependencies';
import type { Task, TaskDrawerData, TaskField, TaskFieldValue } from '@/types';

const TYPES = ['feature', 'bug', 'chore', 'spike'] as const;
const PRIORITIES = ['low', 'medium', 'high', 'urgent'] as const;

function Field({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid grid-cols-[7rem_1fr] items-center gap-2 text-sm">
            <span className="text-muted-foreground">{label}</span>
            <div className="min-w-0">{children}</div>
        </div>
    );
}

/**
 * A text input that saves when it loses focus or on Enter, and only if the
 * value changed.
 */
function InlineInput({
    value,
    onSave,
    disabled,
    type = 'text',
    className,
    label,
}: {
    value: string;
    onSave: (value: string) => void;
    disabled?: boolean;
    type?: string;
    className?: string;
    label: string;
}) {
    const [draft, setDraft] = useState(value);

    useEffect(() => setDraft(value), [value]);

    const commit = () => {
        if (draft !== value) {
            onSave(draft);
        }
    };

    return (
        <Input
            type={type}
            value={draft}
            disabled={disabled}
            aria-label={label}
            className={className}
            onChange={(e) => setDraft(e.target.value)}
            onBlur={commit}
            onKeyDown={(e) => {
                if (e.key === 'Enter') {
                    e.currentTarget.blur();
                }

                if (e.key === 'Escape') {
                    setDraft(value);
                }
            }}
        />
    );
}

/** One of the project's own fields, saved on its own like the others. */
function CustomField({
    field,
    value,
    disabled,
    onSave,
}: {
    field: TaskField;
    value: TaskFieldValue | undefined;
    disabled: boolean;
    onSave: (value: TaskFieldValue | null) => void;
}) {
    if (field.kind === 'check') {
        return (
            <Checkbox
                checked={value === true}
                disabled={disabled}
                aria-label={field.name}
                onCheckedChange={(v) => onSave(v === true)}
            />
        );
    }

    if (field.kind === 'choice') {
        const current = String(value ?? '');
        // One taken off the field since stays until it's changed.
        const options =
            current === '' || field.options.includes(current)
                ? field.options
                : [...field.options, current];

        return (
            <NativeSelect
                value={current}
                disabled={disabled}
                aria-label={field.name}
                onChange={(e) => onSave(e.target.value || null)}
            >
                <option value="">—</option>
                {options.map((option) => (
                    <option key={option} value={option}>
                        {option}
                    </option>
                ))}
            </NativeSelect>
        );
    }

    return (
        <InlineInput
            type={field.kind}
            value={String(value ?? '')}
            disabled={disabled}
            label={field.name}
            className={field.kind === 'number' ? 'w-28' : undefined}
            onSave={(v) => onSave(v === '' ? null : v)}
        />
    );
}

function TaskLine({
    task,
    onOpen,
    action,
}: {
    task: Task;
    onOpen: (ref: string) => void;
    action?: ReactNode;
}) {
    return (
        <li className="flex items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-muted/60">
            {action}
            <button
                type="button"
                className="flex min-w-0 flex-1 items-center gap-2 text-start"
                onClick={() => onOpen(task.ref)}
            >
                <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                    {task.ref}
                </span>
                <span
                    className={
                        task.is_done
                            ? 'truncate text-muted-foreground line-through'
                            : 'truncate'
                    }
                >
                    {task.title}
                </span>
            </button>
            <StatusBadge status={task.status} />
        </li>
    );
}

export function TaskDrawer({ data }: { data: TaskDrawerData | null }) {
    const { t } = useTranslation();
    const { direction } = useLocale();
    const drawer = useTaskDrawer();
    const [newSubtask, setNewSubtask] = useState('');
    const open = data !== null;

    // The sheet slides in from the reading end: left in Arabic, right in
    // English.
    const side = direction === 'rtl' ? 'left' : 'right';

    return (
        <Sheet open={open} onOpenChange={(next) => !next && drawer.close()}>
            <SheetContent
                side={side}
                className="w-full gap-0 overflow-y-auto p-0 sm:max-w-xl"
            >
                {data?.missing ? (
                    <SheetHeader className="p-6">
                        <SheetTitle>{t('tasks.notFound')}</SheetTitle>
                        <SheetDescription>
                            {t('tasks.notFoundBody', { ref: data.ref })}
                        </SheetDescription>
                    </SheetHeader>
                ) : data ? (
                    <DrawerBody
                        key={data.task.id}
                        data={data}
                        onOpen={drawer.open}
                        newSubtask={newSubtask}
                        setNewSubtask={setNewSubtask}
                    />
                ) : null}
            </SheetContent>
        </Sheet>
    );
}

function DrawerBody({
    data,
    onOpen,
    newSubtask,
    setNewSubtask,
}: {
    data: Exclude<TaskDrawerData, { missing: true }>;
    onOpen: (ref: string) => void;
    newSubtask: string;
    setNewSubtask: (value: string) => void;
}) {
    const { t } = useTranslation();
    const { task, project, canEdit } = data;
    const [blockerId, setBlockerId] = useState('');
    const [logging, setLogging] = useState(false);

    const options = { preserveScroll: true, preserveState: true };
    const save = (fields: Record<string, unknown>) =>
        router.patch(
            update.url({ task: task.id }),
            fields as Record<string, string>,
            options,
        );
    const nullable = (value: string) => (value === '' ? null : value);

    const subtasksDone = data.subtasks.filter((s) => s.is_done).length;
    const allSubtasksDone =
        data.subtasks.length > 0 &&
        subtasksDone === data.subtasks.length &&
        !task.is_done;

    const addSubtask = () => {
        const title = newSubtask.trim();

        if (!title) {
            return;
        }

        router.post(
            storeTask.url({ project: project.key }),
            { title, parent_id: task.id },
            { ...options, onSuccess: () => setNewSubtask('') },
        );
    };

    const remove = () => {
        if (window.confirm(t('tasks.confirmDelete', { ref: task.ref }))) {
            router.delete(destroy.url({ task: task.id }), {
                preserveScroll: true,
                onSuccess: () =>
                    data.parent ? onOpen(data.parent.ref) : undefined,
            });
        }
    };

    return (
        <>
            <SheetHeader className="gap-3 border-b p-6 pe-12">
                <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                    <ColorDot color={project.color} />
                    <span>{project.name}</span>
                    <span aria-hidden="true">/</span>
                    {data.parent && (
                        <>
                            <button
                                type="button"
                                className="inline-flex items-center gap-1 hover:text-foreground"
                                onClick={() => onOpen(data.parent!.ref)}
                            >
                                <CornerUpLeft className="size-3 rtl:-scale-x-100" />
                                {data.parent.ref}
                            </button>
                            <span aria-hidden="true">/</span>
                        </>
                    )}
                    <span className="font-medium text-foreground tabular-nums">
                        {task.ref}
                    </span>
                    <TypeIcon type={task.type} />
                    {task.repeat && <RepeatMark />}
                    {task.is_blocked && <BlockedBadge />}
                </div>
                <SheetTitle className="sr-only">{task.title}</SheetTitle>
                <SheetDescription className="sr-only">
                    {t('tasks.drawerDescription')}
                </SheetDescription>
                <InlineInput
                    value={task.title}
                    disabled={!canEdit}
                    label={t('tasks.fields.title')}
                    className="h-auto border-transparent px-1 text-lg font-semibold shadow-none hover:border-input"
                    onSave={(title) => title.trim() && save({ title })}
                />
            </SheetHeader>

            <div className="grid gap-6 p-6">
                <SaveErrors />
                {allSubtasksDone && (
                    <p className="rounded-lg bg-emerald-500/10 px-3 py-2 text-sm text-emerald-700 dark:text-emerald-300">
                        {t('tasks.allSubtasksDone')}
                    </p>
                )}

                <section className="grid gap-3">
                    <Field label={t('tasks.fields.status')}>
                        <NativeSelect
                            value={task.status_id}
                            disabled={!canEdit}
                            aria-label={t('tasks.fields.status')}
                            onChange={(e) =>
                                save({ status_id: Number(e.target.value) })
                            }
                        >
                            {project.statuses.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label={t('tasks.fields.assignees')}>
                        <PeoplePicker
                            people={project.members}
                            selected={(task.assignees ?? []).map((a) => a.id)}
                            disabled={!canEdit}
                            onChange={(ids) => save({ assignee_ids: ids })}
                        />
                    </Field>
                    <Field label={t('tasks.fields.priority')}>
                        <NativeSelect
                            value={task.priority}
                            disabled={!canEdit}
                            aria-label={t('tasks.fields.priority')}
                            onChange={(e) => save({ priority: e.target.value })}
                        >
                            {PRIORITIES.map((p) => (
                                <option key={p} value={p}>
                                    {t(`tasks.priorities.${p}`)}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label={t('tasks.fields.type')}>
                        <NativeSelect
                            value={task.type}
                            disabled={!canEdit}
                            aria-label={t('tasks.fields.type')}
                            onChange={(e) => save({ type: e.target.value })}
                        >
                            {TYPES.map((type) => (
                                <option key={type} value={type}>
                                    {t(`tasks.types.${type}`)}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label={t('tasks.fields.labels')}>
                        <LabelPicker
                            labels={project.labels}
                            selected={(task.labels ?? []).map((l) => l.id)}
                            disabled={!canEdit}
                            onChange={(ids) => save({ label_ids: ids })}
                        />
                    </Field>
                    <Field label={t('tasks.fields.startsOn')}>
                        <InlineInput
                            type="date"
                            value={task.starts_on ?? ''}
                            disabled={!canEdit}
                            label={t('tasks.fields.startsOn')}
                            onSave={(v) => save({ starts_on: nullable(v) })}
                        />
                    </Field>
                    <Field label={t('tasks.fields.dueOn')}>
                        <div className="flex items-center gap-2">
                            <InlineInput
                                type="date"
                                value={task.due_on ?? ''}
                                disabled={!canEdit}
                                label={t('tasks.fields.dueOn')}
                                onSave={(v) => save({ due_on: nullable(v) })}
                            />
                            {task.is_overdue && (
                                <DueDate date={task.due_on} overdue />
                            )}
                        </div>
                    </Field>
                    {task.parent_id === null && (
                        <Field label={t('tasks.fields.repeat')}>
                            <TaskRepeatField task={task} disabled={!canEdit} />
                        </Field>
                    )}
                    {(project.milestones.length > 0 ||
                        task.milestone_id !== null) && (
                        <Field label={t('tasks.fields.milestone')}>
                            <NativeSelect
                                value={task.milestone_id ?? ''}
                                disabled={!canEdit}
                                aria-label={t('tasks.fields.milestone')}
                                onChange={(e) =>
                                    save({
                                        milestone_id: e.target.value
                                            ? Number(e.target.value)
                                            : null,
                                    })
                                }
                            >
                                <option value="">{t('milestones.none')}</option>
                                {project.milestones.map((m) => (
                                    <option key={m.id} value={m.id}>
                                        {m.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    )}
                    {(project.sprints.length > 0 || task.sprint_id !== null) &&
                        task.parent_id === null && (
                            <Field label={t('tasks.fields.sprint')}>
                                <NativeSelect
                                    value={task.sprint_id ?? ''}
                                    disabled={!canEdit}
                                    aria-label={t('tasks.fields.sprint')}
                                    onChange={(e) =>
                                        save({
                                            sprint_id: e.target.value
                                                ? Number(e.target.value)
                                                : null,
                                        })
                                    }
                                >
                                    <option value="">
                                        {t('sprints.backlog')}
                                    </option>
                                    {project.sprints.map((s) => (
                                        <option
                                            key={s.id}
                                            value={s.id}
                                            disabled={s.status === 'completed'}
                                        >
                                            {s.status === 'active'
                                                ? t('sprints.activeName', {
                                                      name: s.name,
                                                  })
                                                : s.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        )}
                    {project.task_fields.map((field) => (
                        <Field key={field.id} label={field.name}>
                            <CustomField
                                field={field}
                                value={task.fields[field.id]}
                                disabled={!canEdit}
                                onSave={(value) =>
                                    save({ fields: { [field.id]: value } })
                                }
                            />
                        </Field>
                    ))}
                    <Field label={t('tasks.fields.storyPoints')}>
                        <InlineInput
                            type="number"
                            value={task.story_points?.toString() ?? ''}
                            disabled={!canEdit}
                            label={t('tasks.fields.storyPoints')}
                            className="w-28"
                            onSave={(v) => save({ story_points: nullable(v) })}
                        />
                    </Field>
                    <Field label={t('tasks.fields.estimate')}>
                        <div className="flex items-center gap-2">
                            <InlineInput
                                type="number"
                                value={
                                    task.estimate_minutes === null
                                        ? ''
                                        : String(task.estimate_minutes / 60)
                                }
                                disabled={!canEdit}
                                label={t('tasks.fields.estimate')}
                                className="w-28"
                                onSave={(v) =>
                                    save({
                                        estimate_minutes:
                                            v === ''
                                                ? null
                                                : Math.round(Number(v) * 60),
                                    })
                                }
                            />
                            <span className="text-xs text-muted-foreground">
                                {t('tasks.hours')}
                            </span>
                        </div>
                    </Field>
                </section>

                <section className="grid gap-2">
                    <h3 className="text-sm font-medium">
                        {t('tasks.fields.description')}
                    </h3>
                    <DescriptionEditor
                        value={task.description ?? ''}
                        disabled={!canEdit}
                        onSave={(description) =>
                            save({ description: nullable(description) })
                        }
                    />
                </section>

                {task.parent_id === null && (
                    <section className="grid gap-2">
                        <h3 className="flex items-center justify-between text-sm font-medium">
                            {t('tasks.subtasks')}
                            {data.subtasks.length > 0 && (
                                <span className="text-xs text-muted-foreground tabular-nums">
                                    {t('tasks.subtasksProgress', {
                                        done: subtasksDone,
                                        total: data.subtasks.length,
                                    })}
                                </span>
                            )}
                        </h3>
                        <ul className="grid gap-0.5">
                            {data.subtasks.map((sub) => (
                                <TaskLine
                                    key={sub.id}
                                    task={sub}
                                    onOpen={onOpen}
                                    action={
                                        <Checkbox
                                            checked={sub.is_done}
                                            disabled={!canEdit}
                                            aria-label={t('tasks.markDone', {
                                                ref: sub.ref,
                                            })}
                                            onCheckedChange={(checked) =>
                                                router.post(
                                                    complete.url({
                                                        task: sub.id,
                                                    }),
                                                    { done: checked === true },
                                                    options,
                                                )
                                            }
                                        />
                                    }
                                />
                            ))}
                        </ul>
                        {canEdit && (
                            <div className="flex gap-2">
                                <Input
                                    value={newSubtask}
                                    placeholder={t('tasks.newSubtask')}
                                    aria-label={t('tasks.newSubtask')}
                                    onChange={(e) =>
                                        setNewSubtask(e.target.value)
                                    }
                                    onKeyDown={(e) =>
                                        e.key === 'Enter' && addSubtask()
                                    }
                                />
                                <Button
                                    variant="outline"
                                    size="icon"
                                    onClick={addSubtask}
                                >
                                    <Plus className="size-4" />
                                    <span className="sr-only">
                                        {t('tasks.addSubtask')}
                                    </span>
                                </Button>
                            </div>
                        )}
                    </section>
                )}

                <section className="grid gap-2">
                    <h3 className="flex items-center gap-1.5 text-sm font-medium">
                        <Link2 className="size-4" />
                        {t('tasks.blockedBy')}
                    </h3>
                    {data.blockers.length === 0 && (
                        <p className="text-xs text-muted-foreground">
                            {t('tasks.noBlockers')}
                        </p>
                    )}
                    <ul className="grid gap-0.5">
                        {data.blockers.map((blocker) => (
                            <TaskLine
                                key={blocker.id}
                                task={blocker}
                                onOpen={onOpen}
                                action={
                                    canEdit && (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="size-6"
                                            onClick={() =>
                                                router.delete(
                                                    dependencyRoutes.destroy.url(
                                                        {
                                                            task: task.id,
                                                            blocker: blocker.id,
                                                        },
                                                    ),
                                                    options,
                                                )
                                            }
                                        >
                                            <X className="size-3.5" />
                                            <span className="sr-only">
                                                {t('common.remove')}
                                            </span>
                                        </Button>
                                    )
                                }
                            />
                        ))}
                    </ul>
                    {canEdit && data.candidates.length > 0 && (
                        <div className="flex gap-2">
                            <NativeSelect
                                value={blockerId}
                                aria-label={t('tasks.addBlocker')}
                                onChange={(e) => setBlockerId(e.target.value)}
                            >
                                <option value="">
                                    {t('tasks.pickBlocker')}
                                </option>
                                {data.candidates
                                    .filter(
                                        (c) =>
                                            !data.blockers.some(
                                                (b) => b.id === c.id,
                                            ),
                                    )
                                    .map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.ref} · {c.title}
                                        </option>
                                    ))}
                            </NativeSelect>
                            <Button
                                variant="outline"
                                disabled={!blockerId}
                                onClick={() =>
                                    router.post(
                                        dependencyRoutes.store.url({
                                            task: task.id,
                                        }),
                                        { depends_on_id: Number(blockerId) },
                                        {
                                            ...options,
                                            onSuccess: () => setBlockerId(''),
                                        },
                                    )
                                }
                            >
                                {t('tasks.addBlocker')}
                            </Button>
                        </div>
                    )}
                    {data.blocking.length > 0 && (
                        <>
                            <h4 className="mt-2 text-xs font-medium text-muted-foreground">
                                {t('tasks.blocking')}
                            </h4>
                            <ul className="grid gap-0.5">
                                {data.blocking.map((b) => (
                                    <TaskLine
                                        key={b.id}
                                        task={b}
                                        onOpen={onOpen}
                                    />
                                ))}
                            </ul>
                        </>
                    )}
                </section>

                {data.time && (
                    <section className="grid gap-3 rounded-xl border p-4">
                        <h3 className="flex items-center gap-2 text-sm font-semibold">
                            <Timer className="size-4" />
                            {t('time.title')}
                        </h3>
                        <EstimateBar
                            estimateMinutes={task.estimate_minutes}
                            loggedSeconds={data.time.logged_seconds}
                        />
                        {data.time.can_log && (
                            <div className="flex flex-wrap gap-2">
                                <TimerButton taskId={task.id} />
                                <Button
                                    variant="outline"
                                    onClick={() => setLogging(true)}
                                >
                                    <Plus className="size-4" />
                                    {t('time.addManual')}
                                </Button>
                            </div>
                        )}
                        <LogTimeDialog
                            open={logging}
                            onOpenChange={setLogging}
                            taskId={task.id}
                            day={localToday()}
                            defaultBillable={data.time.billable}
                        />
                    </section>
                )}

                <TaskAttachments
                    taskId={task.id}
                    attachments={data.attachments}
                    canEdit={data.canPlan}
                />

                <TaskGitHubLinks links={data.github} />

                <TaskConversation data={data} onOpen={onOpen} />

                {data.canPlan && (
                    <div className="flex justify-end">
                        <Button
                            variant="ghost"
                            className="text-destructive"
                            onClick={remove}
                        >
                            <Trash2 className="size-4" />
                            {t('tasks.delete')}
                        </Button>
                    </div>
                )}
            </div>
        </>
    );
}

function DescriptionEditor({
    value,
    disabled,
    onSave,
}: {
    value: string;
    disabled: boolean;
    onSave: (value: string) => void;
}) {
    const { t } = useTranslation();
    const [draft, setDraft] = useState(value);

    useEffect(() => setDraft(value), [value]);

    return (
        <Textarea
            value={draft}
            dir="auto"
            rows={5}
            disabled={disabled}
            placeholder={t('tasks.descriptionPlaceholder')}
            aria-label={t('tasks.fields.description')}
            onChange={(e) => setDraft(e.target.value)}
            onBlur={() => draft !== value && onSave(draft)}
        />
    );
}

/**
 * Validation errors from the last save (a dependency loop, a status from
 * another project...), shown at the top of the drawer.
 */
function SaveErrors() {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const messages = Object.values(errors ?? {});

    if (messages.length === 0) {
        return null;
    }

    return (
        <div
            role="alert"
            className="rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-300"
        >
            {messages.map((message) => (
                <p key={message}>{message}</p>
            ))}
        </div>
    );
}

/**
 * The task's comments and its history, side by side as two tabs (T-401,
 * T-402).
 */
function TaskConversation({
    data,
    onOpen,
}: {
    data: Exclude<TaskDrawerData, { missing: true }>;
    onOpen: (ref: string) => void;
}) {
    const { t } = useTranslation();
    const [tab, setTab] = useState<'comments' | 'activity'>('comments');
    const tabs = [
        {
            key: 'comments' as const,
            icon: MessageSquare,
            label: t('collaboration.comments.title'),
            count: data.comments.length,
        },
        {
            key: 'activity' as const,
            icon: History,
            label: t('collaboration.activity.title'),
            count: null,
        },
    ];

    return (
        <section className="grid gap-3 rounded-xl border p-4">
            <div className="flex gap-1 border-b pb-2 text-sm" role="tablist">
                {tabs.map((item) => (
                    <button
                        key={item.key}
                        type="button"
                        role="tab"
                        aria-selected={tab === item.key}
                        onClick={() => setTab(item.key)}
                        className={cn(
                            'flex items-center gap-1.5 rounded-md px-2.5 py-1',
                            tab === item.key
                                ? 'bg-muted font-medium'
                                : 'text-muted-foreground hover:text-foreground',
                        )}
                    >
                        <item.icon className="size-4" />
                        {item.label}
                        {item.count !== null && item.count > 0 && (
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {item.count}
                            </span>
                        )}
                    </button>
                ))}
            </div>
            {tab === 'comments' ? (
                <CommentThread
                    comments={data.comments}
                    people={data.project.members}
                    postUrl={
                        data.canComment
                            ? storeComment.url({ task: data.task.id })
                            : null
                    }
                    allowFiles={data.canPlan}
                    allowInternal={data.canPostInternal}
                    closedNotice={t('collaboration.comments.closed')}
                />
            ) : (
                <ActivityList items={data.activity} onOpenTask={onOpen} />
            )}
        </section>
    );
}
