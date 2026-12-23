import { Head, router, useForm } from '@inertiajs/react';
import { Check, Minus, Pencil, Plus, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { permissionKey } from '@/lib/permissions';
import { destroy, index, store, update } from '@/routes/roles';
import type { CompanyRole } from '@/types';

type Permission = { value: string; grantable: boolean };

type CustomRole = {
    id: number;
    name: string;
    description: string | null;
    permissions: string[];
    members: number;
};

type Props = {
    permissions: Permission[];
    builtIn: { value: CompanyRole; permissions: string[] }[];
    roles: CustomRole[];
};

const KEEP = { preserveScroll: true } as const;

/**
 * Roles and permissions (T-509): the table of what every role may do,
 * and the company's own roles, each adding permissions to a Member.
 */
export default function Roles({ permissions, builtIn, roles }: Props) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState<CustomRole | null>(null);
    const [open, setOpen] = useState(false);
    const grantable = permissions.filter((p) => p.grantable);
    const member = builtIn.find((role) => role.value === 'member');

    const openDialog = (role: CustomRole | null) => {
        setEditing(role);
        setOpen(true);
    };

    return (
        <>
            <Head title={t('rolesPage.title')} />

            <div className="flex flex-col gap-8 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={t('rolesPage.title')}
                        description={t('rolesPage.description')}
                    />
                    <Button onClick={() => openDialog(null)}>
                        <Plus />
                        {t('rolesPage.add')}
                    </Button>
                </div>

                <section className="overflow-x-auto rounded-2xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-xs text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-start font-medium">
                                    {t('rolesPage.permission')}
                                </th>
                                {builtIn.map((role) => (
                                    <th
                                        key={role.value}
                                        className="px-3 py-3 text-center font-medium"
                                    >
                                        {t(`roles.${role.value}`)}
                                    </th>
                                ))}
                                {roles.map((role) => (
                                    <th
                                        key={role.id}
                                        className="bg-primary/5 px-3 py-3 text-center font-medium text-foreground"
                                    >
                                        <button
                                            type="button"
                                            className="inline-flex items-center gap-1 hover:underline"
                                            onClick={() => openDialog(role)}
                                        >
                                            {role.name}
                                            <Pencil className="size-3" />
                                        </button>
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {permissions.map((permission) => (
                                <tr key={permission.value}>
                                    <td className="px-4 py-2.5">
                                        {t(permissionKey(permission.value))}
                                    </td>
                                    {builtIn.map((role) => (
                                        <Cell
                                            key={role.value}
                                            on={role.permissions.includes(
                                                permission.value,
                                            )}
                                        />
                                    ))}
                                    {roles.map((role) => (
                                        <Cell
                                            key={role.id}
                                            custom
                                            on={
                                                role.permissions.includes(
                                                    permission.value,
                                                ) ||
                                                (member?.permissions.includes(
                                                    permission.value,
                                                ) ??
                                                    false)
                                            }
                                        />
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>

                <section className="grid gap-3">
                    <Heading
                        variant="small"
                        title={t('rolesPage.yours')}
                        description={t('rolesPage.yoursHint')}
                    />
                    {roles.length === 0 ? (
                        <p className="rounded-2xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                            {t('rolesPage.empty')}
                        </p>
                    ) : (
                        <ul className="divide-y rounded-2xl border">
                            {roles.map((role) => (
                                <li
                                    key={role.id}
                                    className="flex flex-wrap items-center gap-3 px-4 py-3 text-sm"
                                >
                                    <span className="grid min-w-0 flex-1">
                                        <span className="font-medium">
                                            {role.name}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {role.description ??
                                                t('rolesPage.counts', {
                                                    n: role.permissions.length,
                                                })}
                                        </span>
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {t('rolesPage.members', {
                                            n: role.members,
                                        })}
                                    </span>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => openDialog(role)}
                                    >
                                        <Pencil />
                                        {t('rolesPage.edit')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() => {
                                            if (
                                                window.confirm(
                                                    t(
                                                        'rolesPage.confirmDelete',
                                                        {
                                                            name: role.name,
                                                            n: role.members,
                                                        },
                                                    ),
                                                )
                                            ) {
                                                router.delete(
                                                    destroy.url({
                                                        customRole: role.id,
                                                    }),
                                                    KEEP,
                                                );
                                            }
                                        }}
                                    >
                                        <Trash2 />
                                        {t('rolesPage.delete')}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>

            <RoleDialog
                role={editing}
                open={open}
                onOpenChange={setOpen}
                grantable={grantable}
                memberPermissions={member?.permissions ?? []}
            />
        </>
    );
}

function Cell({ on, custom = false }: { on: boolean; custom?: boolean }) {
    return (
        <td className={custom ? 'bg-primary/5 px-3 py-2.5' : 'px-3 py-2.5'}>
            {on ? (
                <Check className="mx-auto size-4 text-emerald-600" />
            ) : (
                <Minus className="mx-auto size-4 text-muted-foreground/40" />
            )}
        </td>
    );
}

function RoleDialog({
    role,
    open,
    onOpenChange,
    grantable,
    memberPermissions,
}: {
    role: CustomRole | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    grantable: Permission[];
    memberPermissions: string[];
}) {
    const { t } = useTranslation();
    const form = useForm<{
        name: string;
        description: string;
        permissions: string[];
    }>({ name: '', description: '', permissions: [] });

    // Fill the form each time the dialog opens.
    useEffect(() => {
        if (open) {
            form.clearErrors();
            form.setData({
                name: role?.name ?? '',
                description: role?.description ?? '',
                permissions: role?.permissions ?? [],
            });
        }
        // Only when it opens, or for another role.
    }, [open, role?.id]);

    const toggle = (value: string, on: boolean) =>
        form.setData(
            'permissions',
            on
                ? [...form.data.permissions, value]
                : form.data.permissions.filter((p) => p !== value),
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const done = { ...KEEP, onSuccess: () => onOpenChange(false) };

        if (role) {
            form.put(update.url({ customRole: role.id }), done);
        } else {
            form.post(store.url(), done);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>
                            {role ? t('rolesPage.edit') : t('rolesPage.add')}
                        </DialogTitle>
                        <DialogDescription>
                            {t('rolesPage.formHelp')}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="role-name">{t('rolesPage.name')}</Label>
                        <Input
                            id="role-name"
                            value={form.data.name}
                            maxLength={60}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            placeholder={t('rolesPage.namePlaceholder')}
                            required
                            autoFocus
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="role-description">
                            {t('rolesPage.descriptionLabel')}
                        </Label>
                        <Input
                            id="role-description"
                            value={form.data.description}
                            maxLength={255}
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                        />
                        <InputError message={form.errors.description} />
                    </div>
                    <fieldset className="grid gap-2">
                        <legend className="mb-2 text-sm font-medium">
                            {t('rolesPage.grants')}
                        </legend>
                        <div className="grid max-h-72 gap-1.5 overflow-y-auto sm:grid-cols-2">
                            {grantable.map((permission) => {
                                const always = memberPermissions.includes(
                                    permission.value,
                                );

                                return (
                                    <label
                                        key={permission.value}
                                        className="flex items-center gap-2 rounded-md p-1.5 text-sm hover:bg-muted"
                                    >
                                        <Checkbox
                                            checked={
                                                always ||
                                                form.data.permissions.includes(
                                                    permission.value,
                                                )
                                            }
                                            disabled={always}
                                            onCheckedChange={(on) =>
                                                toggle(
                                                    permission.value,
                                                    on === true,
                                                )
                                            }
                                        />
                                        {t(permissionKey(permission.value))}
                                    </label>
                                );
                            })}
                        </div>
                        <InputError message={form.errors.permissions} />
                    </fieldset>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            {t('common.cancel')}
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {t('common.save')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

Roles.layout = {
    breadcrumbs: [{ title: 'rolesPage.title', href: index() }],
};
