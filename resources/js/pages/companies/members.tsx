import { Form, Head, router, usePage } from '@inertiajs/react';
import { Crown, LogOut, Trash2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import InvitationController from '@/actions/App/Http/Controllers/Companies/InvitationController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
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
import { dashboard } from '@/routes';
import { destroy as revokeInvitation } from '@/routes/invitations';
import { destroy, transfer, update } from '@/routes/members';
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
    status: 'active' | 'deactivated';
    job_title: string | null;
    department: { id: number; name: string } | null;
    manager_id: number | null;
};

type PendingInvitation = {
    id: number;
    email: string;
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
};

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
                    <span className="text-sm text-muted-foreground">
                        {t('members.seats', seats)}
                    </span>
                </div>

                <InputError message={actionError} />

                {can.invite && (
                    <section className="rounded-2xl border p-4">
                        <Heading
                            variant="small"
                            title={t('members.inviteTitle')}
                            description={t('members.inviteDescription')}
                        />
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
                            {members.map((member) => {
                                const self = member.id === me?.id;
                                const editable =
                                    can.manage &&
                                    !self &&
                                    outranks(member.role);

                                return (
                                    <tr key={member.id} className="border-t">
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
                                                    value={member.role}
                                                    onChange={(e) =>
                                                        patch(member, {
                                                            role: e.target
                                                                .value,
                                                        })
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
                                    <span className="flex-1 truncate" dir="ltr">
                                        {invitation.email}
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
        </>
    );
}

Members.layout = {
    breadcrumbs: [{ title: 'nav.members', href: dashboard() }],
};
