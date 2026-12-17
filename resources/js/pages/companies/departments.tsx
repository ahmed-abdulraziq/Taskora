import { Form, Head, router } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import DepartmentController from '@/actions/App/Http/Controllers/Companies/DepartmentController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { dashboard } from '@/routes';
import { destroy } from '@/routes/departments';

type Department = {
    id: number;
    name: string;
    parent_id: number | null;
    head: { id: number; name: string } | null;
    members_count: number;
};

type Props = {
    departments: Department[];
    members: { id: number; name: string }[];
    canManage: boolean;
};

/** Departments in tree order, each with its depth. */
function tree(departments: Department[]): [Department, number][] {
    const byParent = new Map<number | null, Department[]>();

    for (const d of departments) {
        const key = departments.some((p) => p.id === d.parent_id)
            ? d.parent_id
            : null;
        byParent.set(key, [...(byParent.get(key) ?? []), d]);
    }

    const out: [Department, number][] = [];
    const walk = (parent: number | null, depth: number) => {
        for (const d of byParent.get(parent) ?? []) {
            out.push([d, depth]);
            walk(d.id, depth + 1);
        }
    };
    walk(null, 0);

    return out;
}

function DepartmentFields({
    department,
    departments,
    members,
    errors,
}: {
    department?: Department;
    departments: Department[];
    members: Props['members'];
    errors: Record<string, string | undefined>;
}) {
    const { t } = useTranslation();
    const prefix = department ? `edit-${department.id}` : 'new';

    return (
        <>
            <div className="grid gap-1">
                <Label htmlFor={`${prefix}-name`}>
                    {t('departments.name')}
                </Label>
                <Input
                    id={`${prefix}-name`}
                    name="name"
                    required
                    maxLength={100}
                    defaultValue={department?.name}
                />
                <InputError message={errors.name} />
            </div>
            <div className="grid gap-1">
                <Label htmlFor={`${prefix}-parent`}>
                    {t('departments.parent')}
                </Label>
                <NativeSelect
                    id={`${prefix}-parent`}
                    name="parent_id"
                    defaultValue={department?.parent_id ?? ''}
                >
                    <option value="">{t('departments.noParent')}</option>
                    {departments
                        .filter((d) => d.id !== department?.id)
                        .map((d) => (
                            <option key={d.id} value={d.id}>
                                {d.name}
                            </option>
                        ))}
                </NativeSelect>
                <InputError message={errors.parent_id} />
            </div>
            <div className="grid gap-1">
                <Label htmlFor={`${prefix}-head`}>
                    {t('departments.head')}
                </Label>
                <NativeSelect
                    id={`${prefix}-head`}
                    name="head_user_id"
                    defaultValue={department?.head?.id ?? ''}
                >
                    <option value="">{t('departments.noHead')}</option>
                    {members.map((m) => (
                        <option key={m.id} value={m.id}>
                            {m.name}
                        </option>
                    ))}
                </NativeSelect>
                <InputError message={errors.head_user_id} />
            </div>
        </>
    );
}

export default function Departments({
    departments,
    members,
    canManage,
}: Props) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState<Department | null>(null);

    const remove = (department: Department) => {
        if (
            window.confirm(
                t('departments.confirmDelete', { name: department.name }),
            )
        ) {
            router.delete(destroy.url({ department: department.id }), {
                preserveScroll: true,
            });
        }
    };

    return (
        <>
            <Head title={t('departments.title')} />

            <div className="flex flex-col gap-8 p-4 md:p-6">
                <Heading
                    title={t('departments.title')}
                    description={t('departments.description')}
                />

                {canManage && (
                    <Form
                        {...DepartmentController.store.form()}
                        resetOnSuccess
                        options={{ preserveScroll: true }}
                        className="grid items-end gap-3 rounded-2xl border p-4 md:grid-cols-[2fr_1fr_1fr_auto]"
                    >
                        {({ processing, errors }) => (
                            <>
                                <DepartmentFields
                                    departments={departments}
                                    members={members}
                                    errors={errors}
                                />
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-test="add-department"
                                >
                                    {processing && <Spinner />}
                                    {t('departments.add')}
                                </Button>
                            </>
                        )}
                    </Form>
                )}

                {departments.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('departments.empty')}
                    </p>
                ) : (
                    <ul className="divide-y rounded-2xl border">
                        {tree(departments).map(([department, depth]) => (
                            <li
                                key={department.id}
                                className="flex items-center gap-3 px-4 py-3 text-sm"
                                style={{
                                    paddingInlineStart: `${1 + depth * 1.5}rem`,
                                }}
                            >
                                <div className="grid flex-1 leading-tight">
                                    <span className="font-medium">
                                        {department.name}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {[
                                            department.head?.name,
                                            t('departments.members', {
                                                count: department.members_count,
                                            }),
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                </div>
                                {canManage && (
                                    <>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                setEditing(department)
                                            }
                                        >
                                            <Pencil className="size-4" />
                                            <span className="sr-only">
                                                {t('departments.edit')}
                                            </span>
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            className="text-destructive"
                                            onClick={() => remove(department)}
                                        >
                                            <Trash2 className="size-4" />
                                            <span className="sr-only">
                                                {t('departments.delete')}
                                            </span>
                                        </Button>
                                    </>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{editing?.name}</DialogTitle>
                    </DialogHeader>
                    {editing && (
                        <Form
                            {...DepartmentController.update.form({
                                department: editing.id,
                            })}
                            options={{ preserveScroll: true }}
                            onSuccess={() => setEditing(null)}
                            className="grid gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <DepartmentFields
                                        department={editing}
                                        departments={departments}
                                        members={members}
                                        errors={errors}
                                    />
                                    <Button type="submit" disabled={processing}>
                                        {processing && <Spinner />}
                                        {t('common.save')}
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}

Departments.layout = {
    breadcrumbs: [{ title: 'nav.departments', href: dashboard() }],
};
