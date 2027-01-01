import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Archive, Trash2, Undo2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { ProjectRepositories } from '@/components/github/project-repositories';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { ColorDot, LabelChip, PersonAvatar } from '@/components/projects/bits';
import {
    ColorPicker,
    ProjectFields,
    toPayload,
} from '@/components/projects/project-fields';
import { BudgetForm } from '@/components/projects/project-budget';
import { TaskFieldsEditor } from '@/components/projects/task-fields';
import { ProjectTemplates } from '@/components/projects/project-templates';
import type { ProjectFormData } from '@/components/projects/project-fields';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { dashboard } from '@/routes';
import { index as clientsIndex } from '@/routes/clients';
import { archive, destroy, index, restore, update } from '@/routes/projects';
import channelRoutes from '@/routes/projects/channel';
import labelRoutes from '@/routes/projects/labels';
import memberRoutes from '@/routes/projects/members';
import statusRoutes from '@/routes/projects/statuses';
import type {
    ColorName,
    CompanyRole,
    Project,
    ProjectBudget,
    ProjectRepository,
    ProjectRole,
    ProjectTemplate,
    StatusCategory,
    TaskStatus,
    TeamSummary,
} from '@/types';
import { COLOR_NAMES } from '@/lib/colors';

type Props = {
    project: Project & Required<Pick<Project, 'members' | 'teams' | 'labels'>>;
    statuses: TaskStatus[];
    companyMembers: {
        id: number;
        name: string;
        avatar_url: string | null;
        company_role: CompanyRole;
    }[];
    teams: TeamSummary[];
    clients: { id: number; name: string }[];
    canManageClients: boolean;
    githubConnected: boolean;
    repositories: ProjectRepository[];
    canLinkRepositories: boolean;
    channel: TeamsChannel | null;
    /** Null for whoever can't make projects. */
    templates: (ProjectTemplate & { can_delete: boolean })[] | null;
    canDelete: boolean;
    budget: ProjectBudget | null;
    budgetKinds: ProjectBudget['kind'][];
    /** There's one in money the user doesn't see. */
    budgetHidden: boolean;
    currency: string | null;
};

/** The project's Teams channel (T-506); its address stays on the server. */
type TeamsChannel = {
    host: string;
    events: ChannelEvent[];
    failures: number;
    last_error: string | null;
    last_sent_at: string | null;
    disabled_at: string | null;
};

type ChannelEvent = 'created' | 'completed' | 'due_soon';

const CHANNEL_EVENTS: ChannelEvent[] = ['created', 'completed', 'due_soon'];

const ROLES: ProjectRole[] = ['lead', 'member', 'viewer'];
const CATEGORIES: StatusCategory[] = ['todo', 'in_progress', 'review', 'done'];

function Section({
    title,
    description,
    children,
}: {
    title: string;
    description?: string;
    children: ReactNode;
}) {
    return (
        <section className="grid gap-4 rounded-2xl border p-5">
            <Heading variant="small" title={title} description={description} />
            {children}
        </section>
    );
}

export default function ProjectSettings({
    project,
    statuses,
    companyMembers,
    teams,
    clients,
    canManageClients,
    githubConnected,
    repositories,
    canLinkRepositories,
    channel,
    templates,
    canDelete,
    budget,
    budgetKinds,
    budgetHidden,
    currency,
}: Props) {
    const { t } = useTranslation();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const key = { project: project.key };
    const options = { preserveScroll: true };

    const details = useForm<ProjectFormData>({
        name: project.name,
        key: project.key,
        description: project.description ?? '',
        icon: project.icon,
        color: project.color,
        status: project.status,
        starts_on: project.starts_on ?? '',
        due_on: project.due_on ?? '',
        team_ids: project.teams.map((team) => team.id),
    });

    const saveDetails = (event: FormEvent) => {
        event.preventDefault();
        details.transform(toPayload);
        details.patch(update.url(key), {
            ...options,
            // The key may have changed, and with it the URL.
            onSuccess: () =>
                details.data.key !== project.key &&
                router.visit(
                    window.location.pathname.replace(
                        `/projects/${project.key}/`,
                        `/projects/${details.data.key}/`,
                    ),
                ),
        });
    };

    // Who the project is for and whether its time is billed (T-508).
    const billing = useForm({
        client_id: project.client_id ? String(project.client_id) : '',
        billable: project.billable,
    });

    const saveBilling = (event: FormEvent) => {
        event.preventDefault();
        billing.transform((data) => ({
            client_id: data.client_id === '' ? null : Number(data.client_id),
            billable: data.billable,
        }));
        billing.patch(update.url(key), options);
    };

    // Where a task goes when its pull request is merged (T-505).
    const github = useForm({
        github_merge_status_id: project.github_merge_status_id
            ? String(project.github_merge_status_id)
            : '',
    });

    const saveGitHub = (event: FormEvent) => {
        event.preventDefault();
        github.transform((data) => ({
            github_merge_status_id:
                data.github_merge_status_id === ''
                    ? null
                    : Number(data.github_merge_status_id),
        }));
        github.patch(update.url(key), options);
    };

    const [newMember, setNewMember] = useState({ user_id: '', role: 'member' });
    const outsiders = companyMembers.filter(
        (m) => !project.members.some((pm) => pm.id === m.id),
    );

    const [newStatus, setNewStatus] = useState<{
        name: string;
        color: ColorName;
        category: StatusCategory;
    }>({ name: '', color: 'gray', category: 'in_progress' });
    const [newLabel, setNewLabel] = useState<{
        name: string;
        color: ColorName;
    }>({ name: '', color: 'blue' });

    const moveStatus = (index: number, by: number) => {
        const ids = statuses.map((s) => s.id);
        const [moved] = ids.splice(index, 1);
        ids.splice(index + by, 0, moved);
        router.post(statusRoutes.reorder.url(key), { ids }, options);
    };

    const deleteStatus = (status: TaskStatus) => {
        let moveTo: number | null = null;

        if ((status.tasks_count ?? 0) > 0) {
            const target =
                statuses.find(
                    (s) => s.id !== status.id && s.category === status.category,
                ) ?? statuses.find((s) => s.id !== status.id);

            if (
                !target ||
                !window.confirm(
                    t('projects.confirmDeleteStatusMove', {
                        name: status.name,
                        count: status.tasks_count,
                        target: target.name,
                    }),
                )
            ) {
                return;
            }

            moveTo = target.id;
        } else if (
            !window.confirm(
                t('projects.confirmDeleteStatus', { name: status.name }),
            )
        ) {
            return;
        }

        router.delete(statusRoutes.destroy.url({ ...key, status: status.id }), {
            ...options,
            data: { move_to: moveTo },
        });
    };

    return (
        <>
            <Head title={t('projects.settingsTitle', { name: project.name })} />
            <div className="mx-auto grid w-full max-w-3xl gap-6 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">
                    {t('projects.settingsTitle', { name: project.name })}
                </h1>

                <Section title={t('projects.sections.details')}>
                    <form onSubmit={saveDetails} className="grid gap-4">
                        <ProjectFields
                            idPrefix="project"
                            data={details.data}
                            setData={details.setData}
                            errors={details.errors}
                            teams={teams}
                            keyTouched
                        />
                        <div>
                            <Button type="submit" disabled={details.processing}>
                                {details.processing && <Spinner />}
                                {t('common.save')}
                            </Button>
                        </div>
                    </form>
                </Section>

                <Section
                    title={t('projects.sections.billing')}
                    description={t('projects.billingHelp')}
                >
                    <form onSubmit={saveBilling} className="grid gap-4">
                        <div className="grid gap-2 sm:max-w-sm">
                            <Label htmlFor="project-client">
                                {t('projects.fields.client')}
                            </Label>
                            <NativeSelect
                                id="project-client"
                                value={billing.data.client_id}
                                onChange={(e) =>
                                    billing.setData('client_id', e.target.value)
                                }
                            >
                                <option value="">
                                    {t('projects.noClient')}
                                </option>
                                {clients.map((client) => (
                                    <option key={client.id} value={client.id}>
                                        {client.name}
                                    </option>
                                ))}
                            </NativeSelect>
                            {clients.length === 0 && (
                                <p className="text-xs text-muted-foreground">
                                    {canManageClients ? (
                                        <Link
                                            href={clientsIndex()}
                                            className="underline"
                                        >
                                            {t('projects.addClientsFirst')}
                                        </Link>
                                    ) : (
                                        t('projects.noClientsYet')
                                    )}
                                </p>
                            )}
                            <InputError message={billing.errors.client_id} />
                        </div>
                        <label className="flex items-start gap-3 text-sm">
                            <Checkbox
                                checked={billing.data.billable}
                                onCheckedChange={(v) =>
                                    billing.setData('billable', v === true)
                                }
                                className="mt-0.5"
                            />
                            <span className="space-y-0.5">
                                <span className="block font-medium">
                                    {t('projects.fields.billable')}
                                </span>
                                <span className="block text-muted-foreground">
                                    {t('projects.billableHint')}
                                </span>
                            </span>
                        </label>
                        <div>
                            <Button type="submit" disabled={billing.processing}>
                                {billing.processing && <Spinner />}
                                {t('common.save')}
                            </Button>
                        </div>
                    </form>
                </Section>

                <Section
                    title={t('projects.budget.title')}
                    description={t(
                        budgetHidden
                            ? 'projects.budget.hidden'
                            : 'projects.budget.help',
                    )}
                >
                    {!budgetHidden && (
                        <BudgetForm
                            projectKey={project.key}
                            budget={budget}
                            kinds={budgetKinds}
                            currency={currency}
                        />
                    )}
                </Section>

                <Section
                    title={t('github.settings.title')}
                    description={t('github.repositories.help')}
                >
                    <ProjectRepositories
                        projectKey={project.key}
                        repositories={repositories}
                        connected={githubConnected}
                        canLink={canLinkRepositories}
                    />
                    {(githubConnected || project.github_merge_status_id) && (
                        <>
                            <p className="border-t pt-4 text-sm text-muted-foreground">
                                {t('github.settings.help')}
                            </p>
                            <form
                                onSubmit={saveGitHub}
                                className="flex flex-wrap items-end gap-3"
                            >
                                <div className="grid gap-2 sm:w-72">
                                    <Label htmlFor="github-merge-status">
                                        {t('github.settings.mergeStatus')}
                                    </Label>
                                    <NativeSelect
                                        id="github-merge-status"
                                        value={
                                            github.data.github_merge_status_id
                                        }
                                        onChange={(e) =>
                                            github.setData(
                                                'github_merge_status_id',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        <option value="">
                                            {t('github.settings.dontMove')}
                                        </option>
                                        {statuses.map((status) => (
                                            <option
                                                key={status.id}
                                                value={status.id}
                                            >
                                                {status.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    <InputError
                                        message={
                                            github.errors.github_merge_status_id
                                        }
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    disabled={github.processing}
                                >
                                    {github.processing && <Spinner />}
                                    {t('common.save')}
                                </Button>
                            </form>
                        </>
                    )}
                </Section>

                <ChannelSection projectKey={project.key} channel={channel} />

                <Section
                    title={t('projects.sections.members')}
                    description={t('projects.membersHelp')}
                >
                    <ul className="divide-y rounded-xl border">
                        {project.members.map((member) => (
                            <li
                                key={member.id}
                                className="flex items-center gap-3 px-3 py-2 text-sm"
                            >
                                <PersonAvatar
                                    person={member}
                                    className="size-7"
                                />
                                <span className="flex-1">{member.name}</span>
                                <NativeSelect
                                    value={member.role}
                                    aria-label={t('projects.fields.role')}
                                    className="w-32"
                                    onChange={(e) =>
                                        router.patch(
                                            memberRoutes.update.url({
                                                ...key,
                                                user: member.id,
                                            }),
                                            { role: e.target.value },
                                            options,
                                        )
                                    }
                                >
                                    {ROLES.map((role) => (
                                        <option key={role} value={role}>
                                            {t(`projects.roles.${role}`)}
                                        </option>
                                    ))}
                                </NativeSelect>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="text-destructive"
                                    onClick={() =>
                                        router.delete(
                                            memberRoutes.destroy.url({
                                                ...key,
                                                user: member.id,
                                            }),
                                            options,
                                        )
                                    }
                                >
                                    <Trash2 className="size-4" />
                                    <span className="sr-only">
                                        {t('common.remove')}
                                    </span>
                                </Button>
                            </li>
                        ))}
                    </ul>
                    <InputError message={errors.role ?? errors.user_id} />
                    {outsiders.length > 0 && (
                        <div className="flex flex-wrap items-end gap-2">
                            <div className="grid flex-1 gap-1">
                                <Label htmlFor="add-member">
                                    {t('projects.addMember')}
                                </Label>
                                <NativeSelect
                                    id="add-member"
                                    value={newMember.user_id}
                                    onChange={(e) =>
                                        setNewMember({
                                            ...newMember,
                                            user_id: e.target.value,
                                        })
                                    }
                                >
                                    <option value="">
                                        {t('projects.pickMember')}
                                    </option>
                                    {outsiders.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.name} ·{' '}
                                            {t(`roles.${m.company_role}`)}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <NativeSelect
                                value={newMember.role}
                                aria-label={t('projects.fields.role')}
                                className="w-32"
                                onChange={(e) =>
                                    setNewMember({
                                        ...newMember,
                                        role: e.target.value,
                                    })
                                }
                            >
                                {ROLES.map((role) => (
                                    <option key={role} value={role}>
                                        {t(`projects.roles.${role}`)}
                                    </option>
                                ))}
                            </NativeSelect>
                            <Button
                                disabled={!newMember.user_id}
                                onClick={() =>
                                    router.post(
                                        memberRoutes.store.url(key),
                                        newMember,
                                        {
                                            ...options,
                                            onSuccess: () =>
                                                setNewMember({
                                                    user_id: '',
                                                    role: 'member',
                                                }),
                                        },
                                    )
                                }
                            >
                                {t('projects.add')}
                            </Button>
                        </div>
                    )}
                </Section>

                <Section
                    title={t('projects.sections.statuses')}
                    description={t('projects.statusesHelp')}
                >
                    <ul className="divide-y rounded-xl border">
                        {statuses.map((status, i) => (
                            <StatusRow
                                key={status.id}
                                status={status}
                                projectKey={project.key}
                                first={i === 0}
                                last={i === statuses.length - 1}
                                onMove={(by) => moveStatus(i, by)}
                                onDelete={() => deleteStatus(status)}
                            />
                        ))}
                    </ul>
                    <InputError
                        message={
                            errors.category ?? errors.status ?? errors.move_to
                        }
                    />
                    <form
                        className="flex flex-wrap items-end gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(
                                statusRoutes.store.url(key),
                                newStatus,
                                {
                                    ...options,
                                    onSuccess: () =>
                                        setNewStatus({
                                            ...newStatus,
                                            name: '',
                                        }),
                                },
                            );
                        }}
                    >
                        <div className="grid flex-1 gap-1">
                            <Label htmlFor="new-status">
                                {t('projects.addStatus')}
                            </Label>
                            <Input
                                id="new-status"
                                required
                                maxLength={50}
                                value={newStatus.name}
                                onChange={(e) =>
                                    setNewStatus({
                                        ...newStatus,
                                        name: e.target.value,
                                    })
                                }
                            />
                        </div>
                        <NativeSelect
                            value={newStatus.category}
                            aria-label={t('projects.fields.category')}
                            className="w-40"
                            onChange={(e) =>
                                setNewStatus({
                                    ...newStatus,
                                    category: e.target.value as StatusCategory,
                                })
                            }
                        >
                            {CATEGORIES.map((c) => (
                                <option key={c} value={c}>
                                    {t(`projects.categories.${c}`)}
                                </option>
                            ))}
                        </NativeSelect>
                        <NativeSelect
                            value={newStatus.color}
                            aria-label={t('projects.fields.color')}
                            className="w-32"
                            onChange={(e) =>
                                setNewStatus({
                                    ...newStatus,
                                    color: e.target.value as ColorName,
                                })
                            }
                        >
                            <ColorOptions />
                        </NativeSelect>
                        <Button type="submit">{t('projects.add')}</Button>
                    </form>
                </Section>

                <Section title={t('projects.sections.labels')}>
                    {project.labels.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('projects.noLabels')}
                        </p>
                    ) : (
                        <ul className="flex flex-wrap gap-2">
                            {project.labels.map((label) => (
                                <li
                                    key={label.id}
                                    className="flex items-center gap-1"
                                >
                                    <LabelChip label={label} />
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="size-6"
                                        onClick={() =>
                                            router.delete(
                                                labelRoutes.destroy.url({
                                                    ...key,
                                                    label: label.id,
                                                }),
                                                options,
                                            )
                                        }
                                    >
                                        <Trash2 className="size-3.5" />
                                        <span className="sr-only">
                                            {t('common.remove')}
                                        </span>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                    <form
                        className="grid gap-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(labelRoutes.store.url(key), newLabel, {
                                ...options,
                                onSuccess: () =>
                                    setNewLabel({ ...newLabel, name: '' }),
                            });
                        }}
                    >
                        <div className="flex flex-wrap items-end gap-2">
                            <div className="grid flex-1 gap-1">
                                <Label htmlFor="new-label">
                                    {t('projects.addLabel')}
                                </Label>
                                <Input
                                    id="new-label"
                                    required
                                    maxLength={40}
                                    value={newLabel.name}
                                    onChange={(e) =>
                                        setNewLabel({
                                            ...newLabel,
                                            name: e.target.value,
                                        })
                                    }
                                />
                            </div>
                            <Button type="submit">{t('projects.add')}</Button>
                        </div>
                        <ColorPicker
                            name="label-color"
                            value={newLabel.color}
                            onChange={(color) =>
                                setNewLabel({ ...newLabel, color })
                            }
                        />
                        <InputError message={errors.name} />
                    </form>
                </Section>

                <Section
                    title={t('projects.taskFields.title')}
                    description={t('projects.taskFields.help')}
                >
                    <TaskFieldsEditor
                        projectKey={project.key}
                        fields={project.task_fields ?? []}
                    />
                </Section>

                {templates && (
                    <Section
                        title={t('projects.templates.title')}
                        description={t('projects.templates.help')}
                    >
                        <ProjectTemplates
                            project={project}
                            templates={templates}
                        />
                    </Section>
                )}

                <Section title={t('projects.sections.danger')}>
                    <div className="flex flex-wrap gap-2">
                        {project.archived ? (
                            <Button
                                variant="outline"
                                onClick={() => router.delete(restore.url(key))}
                            >
                                <Undo2 className="size-4" />
                                {t('projects.restore')}
                            </Button>
                        ) : (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    window.confirm(
                                        t('projects.confirmArchive', {
                                            name: project.name,
                                        }),
                                    ) && router.post(archive.url(key))
                                }
                            >
                                <Archive className="size-4" />
                                {t('projects.archive')}
                            </Button>
                        )}
                        {canDelete && (
                            <Button
                                variant="destructive"
                                onClick={() =>
                                    window.confirm(
                                        t('projects.confirmDelete', {
                                            name: project.name,
                                        }),
                                    ) && router.delete(destroy.url(key))
                                }
                            >
                                <Trash2 className="size-4" />
                                {t('projects.delete')}
                            </Button>
                        )}
                    </div>
                    <InputError message={errors.name} />
                </Section>
            </div>
        </>
    );
}

function ColorOptions() {
    const { t } = useTranslation();

    return (
        <>
            {COLOR_NAMES.map((color) => (
                <option key={color} value={color}>
                    {t(`colors.${color}`)}
                </option>
            ))}
        </>
    );
}

function StatusRow({
    status,
    projectKey,
    first,
    last,
    onMove,
    onDelete,
}: {
    status: TaskStatus;
    projectKey: string;
    first: boolean;
    last: boolean;
    onMove: (by: number) => void;
    onDelete: () => void;
}) {
    const { t } = useTranslation();
    const [name, setName] = useState(status.name);

    const save = (changes: Partial<TaskStatus>) =>
        router.patch(
            statusRoutes.update.url({ project: projectKey, status: status.id }),
            {
                name: status.name,
                color: status.color,
                category: status.category,
                ...changes,
            },
            { preserveScroll: true },
        );

    return (
        <li className="flex flex-wrap items-center gap-2 px-3 py-2 text-sm">
            <ColorDot color={status.color} className="size-3" />
            <Input
                value={name}
                aria-label={t('projects.fields.statusName')}
                maxLength={50}
                className="h-8 min-w-32 flex-1"
                onChange={(e) => setName(e.target.value)}
                onBlur={() =>
                    name.trim() && name !== status.name && save({ name })
                }
            />
            <NativeSelect
                value={status.category}
                aria-label={t('projects.fields.category')}
                className="h-8 w-36"
                onChange={(e) =>
                    save({ category: e.target.value as StatusCategory })
                }
            >
                {CATEGORIES.map((c) => (
                    <option key={c} value={c}>
                        {t(`projects.categories.${c}`)}
                    </option>
                ))}
            </NativeSelect>
            <NativeSelect
                value={status.color}
                aria-label={t('projects.fields.color')}
                className="h-8 w-28"
                onChange={(e) => save({ color: e.target.value as ColorName })}
            >
                <ColorOptions />
            </NativeSelect>
            <span className="w-16 text-xs text-muted-foreground">
                {t('projects.taskCount', { count: status.tasks_count ?? 0 })}
            </span>
            <Button
                variant="ghost"
                size="icon"
                className="size-7"
                disabled={first}
                onClick={() => onMove(-1)}
            >
                <ArrowUp className="size-4" />
                <span className="sr-only">{t('projects.moveUp')}</span>
            </Button>
            <Button
                variant="ghost"
                size="icon"
                className="size-7"
                disabled={last}
                onClick={() => onMove(1)}
            >
                <ArrowDown className="size-4" />
                <span className="sr-only">{t('projects.moveDown')}</span>
            </Button>
            <Button
                variant="ghost"
                size="icon"
                className="size-7 text-destructive"
                onClick={onDelete}
            >
                <Trash2 className="size-4" />
                <span className="sr-only">{t('common.remove')}</span>
            </Button>
        </li>
    );
}

ProjectSettings.layout = {
    breadcrumbs: [
        { title: 'nav.dashboard', href: dashboard() },
        { title: 'nav.projects', href: index() },
    ],
};

/**
 * Project settings → Teams channel (T-506): a Workflows webhook address,
 * what the channel hears about, a test message, and the state after
 * failed messages.
 */
function ChannelSection({
    projectKey,
    channel,
}: {
    projectKey: string;
    channel: TeamsChannel | null;
}) {
    const { t } = useTranslation();
    const key = { project: projectKey };
    const form = useForm<{ webhook_url: string; events: ChannelEvent[] }>({
        webhook_url: '',
        events: channel?.events ?? CHANNEL_EVENTS,
    });

    const save = (event: FormEvent) => {
        event.preventDefault();
        form.put(channelRoutes.update.url(key), {
            preserveScroll: true,
            onSuccess: () => form.setData('webhook_url', ''),
        });
    };

    const toggle = (name: ChannelEvent, on: boolean) =>
        form.setData(
            'events',
            on
                ? CHANNEL_EVENTS.filter(
                      (e) => e === name || form.data.events.includes(e),
                  )
                : form.data.events.filter((e) => e !== name),
        );

    return (
        <Section
            title={t('projects.channel.title')}
            description={t('projects.channel.help')}
        >
            {channel && (
                <div
                    className={
                        channel.disabled_at
                            ? 'grid gap-1 rounded-xl border border-destructive/40 bg-destructive/5 p-3 text-sm'
                            : 'grid gap-1 rounded-xl border p-3 text-sm'
                    }
                >
                    <p className="font-medium">
                        {channel.disabled_at
                            ? t('projects.channel.off')
                            : t('projects.channel.on', { host: channel.host })}
                    </p>
                    {channel.last_error && (
                        <p className="text-muted-foreground">
                            {t('projects.channel.lastError', {
                                error: channel.last_error,
                                n: channel.failures,
                            })}
                        </p>
                    )}
                    <div className="flex flex-wrap gap-2 pt-1">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                router.post(
                                    channelRoutes.test.url(key),
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {t('projects.channel.test')}
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() =>
                                window.confirm(
                                    t('projects.channel.confirmRemove'),
                                ) &&
                                router.delete(channelRoutes.destroy.url(key), {
                                    preserveScroll: true,
                                })
                            }
                        >
                            {t('projects.channel.remove')}
                        </Button>
                    </div>
                </div>
            )}

            <form onSubmit={save} className="grid gap-4">
                <div className="grid gap-2">
                    <Label htmlFor="channel-url">
                        {channel
                            ? t('projects.channel.replaceAddress')
                            : t('projects.channel.address')}
                    </Label>
                    <Input
                        id="channel-url"
                        type="url"
                        dir="ltr"
                        autoComplete="off"
                        value={form.data.webhook_url}
                        onChange={(e) =>
                            form.setData('webhook_url', e.target.value)
                        }
                        placeholder={t('projects.channel.placeholder')}
                        required={!channel}
                    />
                    <p className="text-xs text-muted-foreground">
                        {t('projects.channel.how')}
                    </p>
                    <InputError message={form.errors.webhook_url} />
                </div>

                <fieldset className="grid gap-2">
                    <legend className="mb-1 text-sm font-medium">
                        {t('projects.channel.events')}
                    </legend>
                    {CHANNEL_EVENTS.map((name) => (
                        <label
                            key={name}
                            className="flex items-center gap-2 text-sm"
                        >
                            <Checkbox
                                checked={form.data.events.includes(name)}
                                onCheckedChange={(on) =>
                                    toggle(name, on === true)
                                }
                            />
                            {t(`projects.channel.event.${name}`)}
                        </label>
                    ))}
                </fieldset>

                <Button
                    type="submit"
                    className="justify-self-start"
                    disabled={form.processing}
                >
                    {form.processing && <Spinner />}
                    {channel?.disabled_at
                        ? t('projects.channel.turnOn')
                        : t('common.save')}
                </Button>
            </form>
        </Section>
    );
}
