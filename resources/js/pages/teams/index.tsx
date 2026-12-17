import { Head, Link, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import {
    AvatarStack,
    ColorDot,
    PersonAvatar,
} from '@/components/projects/bits';
import { PeoplePicker } from '@/components/projects/pickers';
import { ColorPicker } from '@/components/projects/project-fields';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import { dashboard as companyDashboard } from '@/routes/company';
import { show as showProject } from '@/routes/projects';
import { destroy, index, store, update } from '@/routes/teams';
import type { ColorName, Person } from '@/types';

type Team = {
    id: number;
    name: string;
    description: string | null;
    color: ColorName;
    lead_user_id: number | null;
    members: Person[];
    projects: { id: number; key: string; name: string; color: ColorName }[];
};

type Member = Person & {
    job_title: string | null;
    department: string | null;
    open: number;
    overdue: number;
};

type Props = {
    teams: Team[];
    members: Member[];
    canManage: boolean;
};

type TeamForm = {
    name: string;
    description: string;
    color: ColorName;
    lead_user_id: string;
    member_ids: number[];
};

/**
 * Teams (T-117): who works together, on which projects, and how many open
 * and overdue tasks each person carries.
 */
export default function Teams({ teams, members, canManage }: Props) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState<Team | 'new' | null>(null);
    const busiest = Math.max(1, ...members.map((m) => m.open));

    return (
        <>
            <Head title={t('teams.title')} />
            <div className="flex flex-col gap-8 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <div className="me-auto">
                        <h1 className="text-2xl font-semibold">
                            {t('teams.title')}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {t('teams.description')}
                        </p>
                    </div>
                    {canManage && (
                        <Button onClick={() => setEditing('new')}>
                            <Plus className="size-4" />
                            {t('teams.new')}
                        </Button>
                    )}
                </div>

                {teams.length === 0 ? (
                    <p className="rounded-2xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                        {t('teams.empty')}
                    </p>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {teams.map((team) => {
                            const lead = team.members.find(
                                (m) => m.id === team.lead_user_id,
                            );

                            return (
                                <article
                                    key={team.id}
                                    className="flex flex-col gap-3 rounded-2xl border bg-card p-4"
                                >
                                    <div className="flex items-start gap-2">
                                        <ColorDot
                                            color={team.color}
                                            className="mt-1.5"
                                        />
                                        <div className="min-w-0 flex-1">
                                            <h2 className="truncate font-semibold">
                                                {team.name}
                                            </h2>
                                            {team.description && (
                                                <p className="text-sm text-muted-foreground">
                                                    {team.description}
                                                </p>
                                            )}
                                        </div>
                                        {canManage && (
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                className="size-8"
                                                aria-label={t('teams.edit')}
                                                onClick={() => setEditing(team)}
                                            >
                                                <Pencil className="size-4" />
                                            </Button>
                                        )}
                                    </div>
                                    <div className="flex items-center gap-2 text-sm">
                                        <AvatarStack
                                            people={team.members}
                                            max={6}
                                        />
                                        <span className="text-muted-foreground">
                                            {t('teams.memberCount', {
                                                count: team.members.length,
                                            })}
                                        </span>
                                    </div>
                                    {lead && (
                                        <p className="flex items-center gap-2 text-sm">
                                            <span className="text-muted-foreground">
                                                {t('teams.lead')}
                                            </span>
                                            <PersonAvatar
                                                person={lead}
                                                className="size-5"
                                            />
                                            {lead.name}
                                        </p>
                                    )}
                                    {team.projects.length > 0 && (
                                        <div className="flex flex-wrap gap-1.5">
                                            {team.projects.map((project) => (
                                                <Link
                                                    key={project.id}
                                                    href={showProject({
                                                        project: project.key,
                                                    })}
                                                    className="flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs hover:bg-muted"
                                                >
                                                    <ColorDot
                                                        color={project.color}
                                                    />
                                                    {project.name}
                                                </Link>
                                            ))}
                                        </div>
                                    )}
                                </article>
                            );
                        })}
                    </div>
                )}

                <section className="space-y-3">
                    <div>
                        <h2 className="text-lg font-semibold">
                            {t('teams.workload')}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {t('teams.workloadHelp')}
                        </p>
                    </div>
                    <div className="overflow-x-auto rounded-2xl border">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b text-xs text-muted-foreground">
                                    <th className="px-4 py-2 text-start font-medium">
                                        {t('teams.columns.member')}
                                    </th>
                                    <th className="hidden px-4 py-2 text-start font-medium md:table-cell">
                                        {t('teams.columns.department')}
                                    </th>
                                    <th className="px-4 py-2 text-start font-medium">
                                        {t('teams.columns.open')}
                                    </th>
                                    <th className="px-4 py-2 text-start font-medium">
                                        {t('teams.columns.overdue')}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {members.map((member) => (
                                    <tr
                                        key={member.id}
                                        className="border-b last:border-0"
                                    >
                                        <td className="px-4 py-2">
                                            <div className="flex items-center gap-2">
                                                <PersonAvatar person={member} />
                                                <div className="min-w-0">
                                                    <p className="truncate font-medium">
                                                        {member.name}
                                                    </p>
                                                    {member.job_title && (
                                                        <p className="truncate text-xs text-muted-foreground">
                                                            {member.job_title}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        </td>
                                        <td className="hidden px-4 py-2 text-muted-foreground md:table-cell">
                                            {member.department}
                                        </td>
                                        <td className="px-4 py-2">
                                            <div className="flex items-center gap-2">
                                                <span className="w-6 tabular-nums">
                                                    {member.open}
                                                </span>
                                                <div className="h-1.5 w-24 overflow-hidden rounded-full bg-muted">
                                                    <div
                                                        className="h-full rounded-full bg-primary"
                                                        style={{
                                                            width: `${(member.open / busiest) * 100}%`,
                                                        }}
                                                    />
                                                </div>
                                            </div>
                                        </td>
                                        <td
                                            className={cn(
                                                'px-4 py-2 tabular-nums',
                                                member.overdue > 0 &&
                                                    'font-medium text-destructive',
                                            )}
                                        >
                                            {member.overdue}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            {canManage && (
                <TeamDialog
                    team={editing}
                    people={members}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function TeamDialog({
    team,
    people,
    onClose,
}: {
    team: Team | 'new' | null;
    people: Person[];
    onClose: () => void;
}) {
    const { t } = useTranslation();

    return (
        <Dialog
            open={team !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {team === 'new' ? t('teams.new') : team?.name}
                    </DialogTitle>
                    <DialogDescription>{t('teams.formHelp')}</DialogDescription>
                </DialogHeader>
                {team !== null && (
                    <TeamFormBody
                        key={team === 'new' ? 'new' : team.id}
                        team={team === 'new' ? null : team}
                        people={people}
                        onDone={onClose}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function TeamFormBody({
    team,
    people,
    onDone,
}: {
    team: Team | null;
    people: Person[];
    onDone: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm<TeamForm>({
        name: team?.name ?? '',
        description: team?.description ?? '',
        color: team?.color ?? 'blue',
        lead_user_id: team?.lead_user_id ? String(team.lead_user_id) : '',
        member_ids: team?.members.map((m) => m.id) ?? [],
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            description: data.description || null,
            lead_user_id: data.lead_user_id ? Number(data.lead_user_id) : null,
        }));

        const options = { preserveScroll: true, onSuccess: onDone };

        if (team) {
            form.patch(update.url({ team: team.id }), options);
        } else {
            form.post(store.url(), options);
        }
    };

    const remove = () => {
        if (
            team &&
            window.confirm(t('teams.confirmDelete', { name: team.name }))
        ) {
            router.delete(destroy.url({ team: team.id }), {
                preserveScroll: true,
                onSuccess: onDone,
            });
        }
    };

    return (
        <form onSubmit={submit} className="grid gap-4">
            <div className="grid gap-2">
                <Label htmlFor="team-name">{t('teams.fields.name')}</Label>
                <Input
                    id="team-name"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    required
                    maxLength={60}
                />
                <InputError message={form.errors.name} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="team-description">
                    {t('teams.fields.description')}
                </Label>
                <Textarea
                    id="team-description"
                    value={form.data.description}
                    onChange={(e) =>
                        form.setData('description', e.target.value)
                    }
                    maxLength={255}
                    rows={2}
                />
                <InputError message={form.errors.description} />
            </div>
            <div className="grid gap-2">
                <Label>{t('teams.fields.color')}</Label>
                <ColorPicker
                    name="team-color"
                    value={form.data.color}
                    onChange={(color) => form.setData('color', color)}
                />
            </div>
            <div className="grid gap-2">
                <Label>{t('teams.fields.members')}</Label>
                <PeoplePicker
                    people={people}
                    selected={form.data.member_ids}
                    onChange={(ids) => form.setData('member_ids', ids)}
                />
                <InputError message={form.errors.member_ids} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="team-lead">{t('teams.fields.lead')}</Label>
                <NativeSelect
                    id="team-lead"
                    value={form.data.lead_user_id}
                    onChange={(e) =>
                        form.setData('lead_user_id', e.target.value)
                    }
                >
                    <option value="">{t('teams.noLead')}</option>
                    {people
                        .filter((p) => form.data.member_ids.includes(p.id))
                        .map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.name}
                            </option>
                        ))}
                </NativeSelect>
                <InputError message={form.errors.lead_user_id} />
            </div>
            <div className="flex items-center gap-2">
                {team && (
                    <Button
                        type="button"
                        variant="ghost"
                        className="me-auto text-destructive"
                        onClick={remove}
                    >
                        <Trash2 className="size-4" />
                        {t('teams.delete')}
                    </Button>
                )}
                <Button
                    type="submit"
                    disabled={form.processing}
                    className={cn(!team && 'ms-auto')}
                >
                    {form.processing && <Spinner />}
                    {t('teams.save')}
                </Button>
            </div>
        </form>
    );
}

Teams.layout = {
    breadcrumbs: [
        { title: 'nav.dashboard', href: companyDashboard() },
        { title: 'nav.teams', href: index() },
    ],
};
