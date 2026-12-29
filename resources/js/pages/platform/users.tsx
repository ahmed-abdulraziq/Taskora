import { Head, router, useForm } from '@inertiajs/react';
import { Search, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Pager, StatusBadge, useDates } from '@/components/platform/bits';
import type { Pagination, PlatformStatus } from '@/components/platform/bits';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { index, restore, suspend } from '@/routes/platform/users';

type Row = {
    id: number;
    name: string;
    email: string;
    suspension_reason: string | null;
    companies: number;
    two_factor: boolean;
    super_admin: boolean;
    status: PlatformStatus;
    created_at: string | null;
    last_active_at: string | null;
};

const STATUSES = ['all', 'active', 'suspended', 'leaving', 'admins'] as const;

/**
 * Everyone on the platform (T-605), with a way to suspend an account that
 * abuses the service.
 */
export default function PlatformUsers({
    users,
    filters,
    pagination,
}: {
    users: Row[];
    filters: { q: string; status: string };
    pagination: Pagination;
}) {
    const { t } = useTranslation();
    const { date } = useDates();
    const [q, setQ] = useState(filters.q);
    const [status, setStatus] = useState(filters.status);
    const [suspending, setSuspending] = useState<Row | null>(null);
    const form = useForm({ reason: '' });

    const search = (event: FormEvent) => {
        event.preventDefault();
        router.get(index.url(), { q, status }, { preserveState: true });
    };

    const submitSuspend = (event: FormEvent) => {
        event.preventDefault();

        if (!suspending) {
            return;
        }

        form.post(suspend.url(suspending.id), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setSuspending(null);
            },
        });
    };

    const lift = (row: Row) =>
        router.delete(restore.url(row.id), { preserveScroll: true });

    return (
        <>
            <Head title={t('platform.nav.users')} />

            <form
                onSubmit={search}
                className="flex flex-wrap items-center gap-2"
            >
                <Input
                    value={q}
                    onChange={(e) => setQ(e.target.value)}
                    placeholder={t('platform.searchUsers')}
                    className="max-w-xs"
                />
                <NativeSelect
                    className="w-44"
                    value={status}
                    onChange={(e) => setStatus(e.target.value)}
                    aria-label={t('platform.statusFilter')}
                >
                    {STATUSES.map((s) => (
                        <option key={s} value={s}>
                            {t(`platform.filter.${s}`)}
                        </option>
                    ))}
                </NativeSelect>
                <Button type="submit" variant="outline">
                    <Search />
                    {t('platform.search')}
                </Button>
            </form>

            <div className="overflow-x-auto rounded-xl border">
                <table className="w-full text-sm">
                    <thead className="text-xs text-muted-foreground">
                        <tr className="border-b">
                            <th className="px-4 py-2 text-start font-medium">
                                {t('platform.person')}
                            </th>
                            <th className="px-4 py-2 text-end font-medium">
                                {t('platform.companies')}
                            </th>
                            <th className="px-4 py-2 text-start font-medium">
                                {t('platform.created')}
                            </th>
                            <th className="px-4 py-2 text-start font-medium">
                                {t('platform.lastActive')}
                            </th>
                            <th className="px-4 py-2 text-start font-medium">
                                {t('platform.statusFilter')}
                            </th>
                            <th className="px-4 py-2" />
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {users.length === 0 && (
                            <tr>
                                <td
                                    colSpan={6}
                                    className="px-4 py-6 text-center text-muted-foreground"
                                >
                                    {t('platform.noUsers')}
                                </td>
                            </tr>
                        )}
                        {users.map((row) => (
                            <tr key={row.id}>
                                <td className="px-4 py-2">
                                    <span className="grid leading-tight">
                                        <span className="flex items-center gap-1.5 font-medium">
                                            <bdi>{row.name}</bdi>
                                            {row.super_admin && (
                                                <Badge variant="secondary">
                                                    {t('platform.superAdmin')}
                                                </Badge>
                                            )}
                                            {row.two_factor && (
                                                <ShieldCheck
                                                    className="size-3.5 text-emerald-600"
                                                    aria-label={t(
                                                        'platform.twoFactorOn',
                                                    )}
                                                />
                                            )}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            {row.email}
                                        </span>
                                    </span>
                                </td>
                                <td className="px-4 py-2 text-end tabular-nums">
                                    {row.companies}
                                </td>
                                <td className="px-4 py-2 whitespace-nowrap text-muted-foreground">
                                    {date(row.created_at)}
                                </td>
                                <td className="px-4 py-2 whitespace-nowrap text-muted-foreground">
                                    {date(row.last_active_at)}
                                </td>
                                <td className="px-4 py-2">
                                    <span title={row.suspension_reason ?? ''}>
                                        <StatusBadge status={row.status} />
                                    </span>
                                </td>
                                <td className="px-4 py-2 text-end">
                                    {row.status === 'suspended' ? (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => lift(row)}
                                        >
                                            {t('platform.restoreUser')}
                                        </Button>
                                    ) : (
                                        !row.super_admin && (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                className="text-destructive"
                                                onClick={() =>
                                                    setSuspending(row)
                                                }
                                            >
                                                {t('platform.suspendUser')}
                                            </Button>
                                        )
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <Pager pagination={pagination} />

            <Dialog
                open={suspending !== null}
                onOpenChange={(open) => !open && setSuspending(null)}
            >
                <DialogContent>
                    <DialogTitle>
                        {t('platform.suspendUserTitle', {
                            name: suspending?.name ?? '',
                        })}
                    </DialogTitle>
                    <DialogDescription>
                        {t('platform.suspendUserHint')}
                    </DialogDescription>
                    <form onSubmit={submitSuspend} className="grid gap-4">
                        <div className="grid gap-1.5">
                            <Label htmlFor="user-suspend-reason">
                                {t('platform.reason')}
                            </Label>
                            <Textarea
                                id="user-suspend-reason"
                                value={form.data.reason}
                                onChange={(e) =>
                                    form.setData('reason', e.target.value)
                                }
                                rows={3}
                            />
                            <InputError message={form.errors.reason} />
                        </div>
                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="secondary">
                                    {t('common.cancel')}
                                </Button>
                            </DialogClose>
                            <Button
                                variant="destructive"
                                disabled={form.processing}
                            >
                                {t('platform.suspendUser')}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
