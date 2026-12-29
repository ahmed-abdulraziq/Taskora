import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import {
    Crown,
    FileUp,
    KeyRound,
    LogOut,
    Search,
    Trash2,
    UserCheck,
    UserX,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import InvitationController from '@/actions/App/Http/Controllers/Companies/InvitationController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { DeactivateDialog } from '@/components/members/deactivate-dialog';
import { ImportInvitationsDialog } from '@/components/members/import-invitations-dialog';
import { NativeSelect } from '@/components/native-select';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useCompany } from '@/hooks/use-company';
import { useInitials } from '@/hooks/use-initials';
import { useLocale } from '@/hooks/use-locale';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { destroy as revokeInvitation } from '@/routes/invitations';
import {
    approve as approveJoin,
    reject as rejectJoin,
} from '@/routes/join-requests';
import { destroy, reactivate, transfer, update } from '@/routes/members';
import { index as rolesIndex } from '@/routes/roles';
import type { CompanyRole, Usage } from '@/types';

type Member = {
    id: number;
    user: {
        id: number;
        name: string;
        email: string;
        avatar_url: string | null;
    };
    role: CompanyRole;
    custom_role_id: number | null;
    status: 'active' | 'deactivated';
    job_title: string | null;
    department: { id: number; name: string } | null;
    manager_id: number | null;
};

// A custom role's option value in the role menu (T-509).
const CUSTOM = 'custom:';

/** What to send when the role menu changes: a built-in role, or a custom one. */
function roleChange(value: string): Record<string, string | number | null> {
    return value.startsWith(CUSTOM)
        ? { custom_role_id: Number(value.slice(CUSTOM.length)) }
        : { role: value, custom_role_id: null };
}

type JoinRequestItem = {
    id: number;
    name: string;
    email: string;
    avatar_url: string | null;
    created_at: string | null;
};

type PendingInvitation = {
    id: number;
    email: string;
    name: string | null;
    role: CompanyRole;
    expires_at: string;
};

type Props = {
    members: Member[];
    invitations: PendingInvitation[];
    departments: { id: number; name: string }[];
    assignableRoles: CompanyRole[];
    can: { invite: boolean; manage: boolean; transfer: boolean };
    actorRole: CompanyRole | null;
    seats: Usage;
    openTasks: Record<number, number>;
    joinRequests: JoinRequestItem[];
    customRoles: { id: number; name: string }[];
};

type Filters = {
    query: string;
    role: CompanyRole | '';
    department: string;
    status: 'all' | 'active' | 'deactivated';
};

const ROLES: CompanyRole[] = ['owner', 'admin', 'manager', 'member', 'guest'];
const NO_DEPARTMENT = 'none';

const RANK: Record<CompanyRole, number> = {
    owner: 50,
    admin: 40,
    manager: 30,
    member: 20,
    guest: 10,
};

export default function Members({
    members,
    invitations,
    departments,
    assignableRoles,
    can,
    actorRole,
    seats,
    openTasks,
    joinRequests,
    customRoles,
}: Props) {
    const { t } = useTranslation();
    const { company } = useCompany();
    const { locale } = useLocale();
    const getInitials = useInitials();
    const { auth, errors } = usePage<{ errors: Record<string, string> }>()
        .props;
    const me = members.find((m) => m.user.id === auth.user.id);
    const actionError =
        errors.member ??
        errors.role ??
        errors.department_id ??
        errors.manager_id;
    const outranks = (role: CompanyRole) =>
        actorRole !== null && RANK[actorRole] > RANK[role];
    // The search box links here with someone's email.
    const { url } = usePage();
    const [filters, setFilters] = useState<Filters>({
        query: new URLSearchParams(url.split('?')[1]).get('q') ?? '',
        role: '',
        department: '',
        status: 'all',
    });
    const [deactivating, setDeactivating] = useState<Member | null>(null);
    const [importing, setImporting] = useState(false);
    const filter = (patch: Partial<Filters>) =>
        setFilters((current) => ({ ...current, ...patch }));

    // Search by name, email or job title; filter by role, department and status.
    const shown = useMemo(() => {
        const query = filters.query.trim().toLocaleLowerCase();

        return members.filter(
            (m) =>
                (query === '' ||
                    [m.user.name, m.user.email, m.job_title ?? ''].some((v) =>
                        v.toLocaleLowerCase().includes(query),
                    )) &&
                (filters.role === '' || m.role === filters.role) &&
                (filters.department === '' ||
                    (filters.department === NO_DEPARTMENT
                        ? m.department === null
                        : String(m.department?.id) === filters.department)) &&
                (filters.status === 'all' || m.status === filters.status),
        );
    }, [members, filters]);
    const heirs = members
        .filter(
            (m) =>
                m.status === 'active' &&
                m.role !== 'guest' &&
                m.id !== deactivating?.id,
        )
        .map((m) => ({ id: m.user.id, name: m.user.name }));

    const patch = (
        member: Member,
        data: Record<string, string | number | null>,
    ) =>
        router.patch(update.url({ member: member.id }), data, {
            preserveScroll: true,
        });

    const remove = (member: Member, self: boolean) => {
        const message = self
            ? t('members.confirmLeave')
            : t('members.confirmRemove', { name: member.user.name });

        if (window.confirm(message)) {
            router.delete(destroy.url({ member: member.id }), {
                preserveScroll: true,
                onSuccess: () => (self ? router.visit(dashboard()) : undefined),
            });
        }
    };

    const makeOwner = (member: Member) => {
        if (
            window.confirm(
                t('members.confirmTransfer', { name: member.user.name }),
            )
        ) {
            router.post(
                transfer.url({ member: member.id }),
                {},
                { preserveScroll: true },
            );
        }
    };

    return (
        <>
            <Head title={t('members.title')} />

            <div className="flex flex-col gap-8 p-4 md:p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <Heading
                        title={t('members.title')}
                        description={t('members.description', {
                            company: company?.name,
                        })}
                    />
                    <div className="flex items-center gap-3">
                        <span className="text-sm text-muted-foreground">
                            {t('members.seats', seats)}
                        </span>
                        {can.manage && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={rolesIndex()}>
                                    <KeyRound />
                                    {t('members.rolesLink')}
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <InputError message={actionError} />

                {can.invite && (
                    <section className="rounded-2xl border p-4">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <Heading
                                variant="small"
                                title={t('members.inviteTitle')}
                                description={t('members.inviteDescription')}
                            />
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => setImporting(true)}
                            >
                                <FileUp />
                                {t('members.import.open')}
                            </Button>
                        </div>
                        <Form
                            {...InvitationController.store.form()}
                            resetOnSuccess={['email', 'job_title']}
                            options={{ preserveScroll: true }}
                            className="mt-4 grid items-start gap-3 md:grid-cols-[2fr_1fr_1fr_auto]"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-1">
                                        <Label
                                            htmlFor="invite-email"
                                            className="sr-only"
                                        >
                                            {t('members.email')}
                                        </Label>
                                        <Input
                                            id="invite-email"
                                            name="email"
                                            type="email"
                                            dir="ltr"
                                            required
                                            placeholder={t(
                                                'common.emailPlaceholder',
                                            )}
                                        />
                                        <InputError message={errors.email} />
                                    </div>
                                    <div className="grid gap-1">
                                        <Label
                                            htmlFor="invite-role"
                                            className="sr-only"
                                        >
                                            {t('members.role')}
                                        </Label>
                                        <NativeSelect
                                            id="invite-role"
                                            name="role"
                                            defaultValue={
                                                assignableRoles.includes(
                                                    'member',
                                                )
                                                    ? 'member'
                                                    : assignableRoles[0]
                                            }
                                        >
                                            {assignableRoles.map((role) => (
                                                <option key={role} value={role}>
                                                    {t(`roles.${role}`)}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                        <InputError message={errors.role} />
                                    </div>
                                    <div className="grid gap-1">
                                        <Label
                                            htmlFor="invite-department"
                                            className="sr-only"
                                        >
                                            {t('members.department')}
                                        </Label>
                                        <NativeSelect
                                            id="invite-department"
                                            name="department_id"
                                            defaultValue=""
                                        >
                                            <option value="">
                                                {t('members.noDepartment')}
                                            </option>
                                            {departments.map((d) => (
                                                <option key={d.id} value={d.id}>
                                                    {d.name}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </div>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        data-test="invite-button"
                                    >
                                        {processing && <Spinner />}
                                        {t('members.sendInvite')}
                                    </Button>
                                </>
                            )}
                        </Form>
                    </section>
                )}

                <div className="flex flex-wrap items-center gap-2">
                    <div className="relative min-w-56 flex-1">
                        <Search className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            type="search"
                            value={filters.query}
                            onChange={(e) => filter({ query: e.target.value })}
                            placeholder={t('members.filters.search')}
                            aria-label={t('members.filters.search')}
                            className="ps-9"
                        />
                    </div>
                    <NativeSelect
                        aria-label={t('members.role')}
                        className="w-36"
                        value={filters.role}
                        onChange={(e) =>
                            filter({ role: e.target.value as Filters['role'] })
                        }
                    >
                        <option value="">
                            {t('members.filters.allRoles')}
                        </option>
                        {ROLES.map((role) => (
                            <option key={role} value={role}>
                                {t(`roles.${role}`)}
                            </option>
                        ))}
                    </NativeSelect>
                    <NativeSelect
                        aria-label={t('members.department')}
                        className="w-44"
                        value={filters.department}
                        onChange={(e) => filter({ department: e.target.value })}
                    >
                        <option value="">
                            {t('members.filters.allDepartments')}
                        </option>
                        <option value={NO_DEPARTMENT}>
                            {t('members.noDepartment')}
                        </option>
                        {departments.map((d) => (
                            <option key={d.id} value={d.id}>
                                {d.name}
                            </option>
                        ))}
                    </NativeSelect>
                    <NativeSelect
                        aria-label={t('members.filters.status')}
                        className="w-36"
                        value={filters.status}
                        onChange={(e) =>
                            filter({
                                status: e.target.value as Filters['status'],
                            })
                        }
                    >
                        <option value="all">
                            {t('members.filters.allStatuses')}
                        </option>
                        <option value="active">
                            {t('members.status.active')}
                        </option>
                        <option value="deactivated">
                            {t('members.status.deactivated')}
                        </option>
                    </NativeSelect>
                    <span className="text-sm text-muted-foreground">
                        {t('members.filters.count', {
                            shown: shown.length,
                            total: members.length,
                        })}
                    </span>
                </div>

                <section className="overflow-x-auto rounded-2xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-xs text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2 text-start font-medium">
                                    {t('members.name')}
                                </th>
                                <th className="px-4 py-2 text-start font-medium">
                                    {t('members.role')}
                                </th>
                                <th className="px-4 py-2 text-start font-medium">
                                    {t('members.department')}
                                </th>
                                <th className="px-4 py-2 text-end font-medium">
                                    <span className="sr-only">
                                        {t('members.actions')}
                                    </span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {shown.map((member) => {
                                const self = member.id === me?.id;
                                const editable =
                                    can.manage &&
                                    !self &&
                                    outranks(member.role);
                                const off = member.status === 'deactivated';

                                return (
                                    <tr
                                        key={member.id}
                                        className={cn(
                                            'border-t',
                                            off && 'bg-muted/30',
                                        )}
                                    >
                                        <td className="px-4 py-3">
                                            <div className="flex items-center gap-3">
                                                <Avatar className="size-8">
                                                    <AvatarImage
                                                        src={
                                                            member.user
                                                                .avatar_url ??
                                                            undefined
                                                        }
                                                        alt=""
                                                    />
                                                    <AvatarFallback>
                                                        {getInitials(
                                                            member.user.name,
                                                        )}
                                                    </AvatarFallback>
                                                </Avatar>
                                                <div className="grid leading-tight">
                                                    <span className="font-medium">
                                                        {member.user.name}
                                                        {self && (
                                                            <Badge
                                                                variant="secondary"
                                                                className="ms-2"
                                                            >
                                                                {t(
                                                                    'members.you',
                                                                )}
                                                            </Badge>
                                                        )}
                                                        {off && (
                                                            <Badge
                                                                variant="outline"
                                                                className="ms-2 text-muted-foreground"
                                                            >
                                                                {t(
                                                                    'members.status.deactivated',
                                                                )}
                                                            </Badge>
                                                        )}
                                                    </span>
                                                    <span
                                                        className="text-xs text-muted-foreground"
                                                        dir="ltr"
                                                    >
                                                        {member.user.email}
                                                    </span>
                                                </div>
                                            </div>
                                        </td>
                                        <td className="px-4 py-3">
                                            {editable ? (
                                                <NativeSelect
                                                    aria-label={t(
                                                        'members.role',
                                                    )}
                                                    className="w-36"
                                                    value={
                                                        member.custom_role_id
                                                            ? `${CUSTOM}${member.custom_role_id}`
                                                            : member.role
                                                    }
                                                    onChange={(e) =>
                                                        patch(
                                                            member,
                                                            roleChange(
                                                                e.target.value,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    {[
                                                        member.role,
                                                        ...assignableRoles.filter(
                                                            (r) =>
                                                                r !==
                                                                member.role,
                                                        ),
                                                    ].map((role) => (
                                                        <option
                                                            key={role}
                                                            value={role}
                                                        >
                                                            {t(`roles.${role}`)}
                                                        </option>
                                                    ))}
                                                    {customRoles.length > 0 &&
                                                        assignableRoles.includes(
                                                            'member',
                                                        ) && (
                                                            <optgroup
                                                                label={t(
                                                                    'members.customRoles',
                                                                )}
                                                            >
                                                                {customRoles.map(
                                                                    (
                                                                        custom,
                                                                    ) => (
                                                                        <option
                                                                            key={
                                                                                custom.id
                                                                            }
                                                                            value={`${CUSTOM}${custom.id}`}
                                                                        >
                                                                            {
                                                                                custom.name
                                                                            }
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </optgroup>
                                                        )}
                                                </NativeSelect>
                                            ) : (
                                                <Badge
                                                    variant={
                                                        member.role === 'owner'
                                                            ? 'default'
                                                            : 'outline'
                                                    }
                                                >
                                                    {t(`roles.${member.role}`)}
                                                </Badge>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            {can.manage &&
                                            (editable || self) ? (
                                                <NativeSelect
                                                    aria-label={t(
                                                        'members.department',
                                                    )}
                                                    className="w-44"
                                                    value={
                                                        member.department?.id ??
                                                        ''
                                                    }
                                                    onChange={(e) =>
                                                        patch(member, {
                                                            department_id: e
                                                                .target.value
                                                                ? Number(
                                                                      e.target
                                                                          .value,
                                                                  )
                                                                : null,
                                                        })
                                                    }
                                                >
                                                    <option value="">
                                                        {t(
                                                            'members.noDepartment',
                                                        )}
                                                    </option>
                                                    {departments.map((d) => (
                                                        <option
                                                            key={d.id}
                                                            value={d.id}
                                                        >
                                                            {d.name}
                                                        </option>
                                                    ))}
                                                </NativeSelect>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    {member.department?.name ??
                                                        t('common.none')}
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex justify-end gap-1">
                                                {editable &&
                                                    (off ? (
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                router.post(
                                                                    reactivate.url(
                                                                        {
                                                                            member: member.id,
                                                                        },
                                                                    ),
                                                                    {},
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            <UserCheck className="size-4" />
                                                            <span className="sr-only md:not-sr-only">
                                                                {t(
                                                                    'members.reactivate',
                                                                )}
                                                            </span>
                                                        </Button>
                                                    ) : (
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                setDeactivating(
                                                                    member,
                                                                )
                                                            }
                                                        >
                                                            <UserX className="size-4" />
                                                            <span className="sr-only md:not-sr-only">
                                                                {t(
                                                                    'members.deactivate.open',
                                                                )}
                                                            </span>
                                                        </Button>
                                                    ))}
                                                {can.transfer &&
                                                    !self &&
                                                    member.role !== 'guest' && (
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                makeOwner(
                                                                    member,
                                                                )
                                                            }
                                                        >
                                                            <Crown className="size-4" />
                                                            <span className="sr-only md:not-sr-only">
                                                                {t(
                                                                    'members.makeOwner',
                                                                )}
                                                            </span>
                                                        </Button>
                                                    )}
                                                {(editable ||
                                                    (self &&
                                                        member.role !==
                                                            'owner')) && (
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        className="text-destructive"
                                                        onClick={() =>
                                                            remove(member, self)
                                                        }
                                                    >
                                                        {self ? (
                                                            <LogOut className="size-4" />
                                                        ) : (
                                                            <Trash2 className="size-4" />
                                                        )}
                                                        <span className="sr-only md:not-sr-only">
                                                            {self
                                                                ? t(
                                                                      'members.leave',
                                                                  )
                                                                : t(
                                                                      'members.remove',
                                                                  )}
                                                        </span>
                                                    </Button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </section>

                {joinRequests.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="text-sm font-medium">
                            {t('members.joinRequests.title')}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {t('members.joinRequests.description')}
                        </p>
                        <ul className="divide-y rounded-2xl border">
                            {joinRequests.map((request) => (
                                <li
                                    key={request.id}
                                    className="flex flex-wrap items-center gap-3 px-4 py-3 text-sm"
                                >
                                    <Avatar className="size-8">
                                        <AvatarImage
                                            src={
                                                request.avatar_url ?? undefined
                                            }
                                            alt=""
                                        />
                                        <AvatarFallback>
                                            {getInitials(request.name)}
                                        </AvatarFallback>
                                    </Avatar>
                                    <span className="grid min-w-0 flex-1">
                                        <span className="truncate font-medium">
                                            {request.name}
                                        </span>
                                        <span className="truncate text-muted-foreground">
                                            <bdi>{request.email}</bdi>
                                        </span>
                                    </span>
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            router.post(
                                                approveJoin.url({
                                                    joinRequest: request.id,
                                                }),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <UserCheck />
                                        {t('members.joinRequests.approve')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() =>
                                            router.post(
                                                rejectJoin.url({
                                                    joinRequest: request.id,
                                                }),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {t('members.joinRequests.reject')}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                        <InputError message={errors.join_request} />
                    </section>
                )}

                {invitations.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="text-sm font-medium">
                            {t('members.pending')}
                        </h2>
                        <ul className="divide-y rounded-2xl border">
                            {invitations.map((invitation) => (
                                <li
                                    key={invitation.id}
                                    className="flex items-center gap-3 px-4 py-3 text-sm"
                                >
                                    <span className="grid flex-1">
                                        {invitation.name && (
                                            <span className="truncate font-medium">
                                                {invitation.name}
                                            </span>
                                        )}
                                        <span className="truncate" dir="ltr">
                                            {invitation.email}
                                        </span>
                                    </span>
                                    <Badge variant="outline">
                                        {t(`roles.${invitation.role}`)}
                                    </Badge>
                                    <span className="hidden text-xs text-muted-foreground md:inline">
                                        {t('members.expires', {
                                            date: new Date(
                                                invitation.expires_at,
                                            ).toLocaleDateString(locale),
                                        })}
                                    </span>
                                    {assignableRoles.includes(
                                        invitation.role,
                                    ) && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                router.delete(
                                                    revokeInvitation.url({
                                                        invitation:
                                                            invitation.id,
                                                    }),
                                                    {
                                                        preserveScroll: true,
                                                    },
                                                )
                                            }
                                        >
                                            {t('members.revoke')}
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>

            <DeactivateDialog
                member={deactivating}
                openTasks={
                    deactivating ? (openTasks[deactivating.user.id] ?? 0) : 0
                }
                heirs={heirs}
                onClose={() => setDeactivating(null)}
            />
            <ImportInvitationsDialog
                open={importing}
                onOpenChange={setImporting}
            />
        </>
    );
}

Members.layout = {
    breadcrumbs: [{ title: 'nav.members', href: dashboard() }],
};
