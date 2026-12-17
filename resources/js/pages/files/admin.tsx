import { Head, Link, router } from '@inertiajs/react';
import { Download, FolderOpen } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { useShortDate } from '@/components/files/use-short-date';
import { NativeSelect } from '@/components/native-select';
import { PersonAvatar } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard as companyDashboard } from '@/routes/company';
import { index as files } from '@/routes/files';
import { exportMethod, index, settings } from '@/routes/files/admin';
import type { Person } from '@/types';

type Filters = {
    user_id?: number | null;
    folder_id?: number | null;
    action?: string | null;
    from?: string | null;
    to?: string | null;
};

type Row = {
    id: number;
    action: string;
    person: Person | null;
    email: string | null;
    subject_type: 'folder' | 'file';
    subject_id: number;
    subject_name: string | null;
    folder_id: number | null;
    data: Record<string, unknown> | null;
    ip: string | null;
    created_at: string | null;
};

type Props = {
    filters: Filters;
    activity: { data: Row[]; next_cursor: string | null };
    people: { id: number; name: string }[];
    folders: { id: number; name: string }[];
    actions: string[];
    externalSharing: boolean;
};

/**
 * File administration (T-408, T-409): whether files can be shared with
 * people outside the company, and the access log with filters and export.
 */
export default function FilesAdmin({
    filters,
    activity,
    people,
    folders,
    actions,
    externalSharing,
}: Props) {
    const { t } = useTranslation();
    const when = useShortDate(true);
    const [form, setForm] = useState<Filters>(filters);
    const [rows, setRows] = useState<Row[]>(activity.data);
    const [cursor, setCursor] = useState<string | null>(activity.next_cursor);
    const [loading, setLoading] = useState(false);

    const query = (values: Filters) =>
        Object.fromEntries(
            Object.entries(values).filter(
                ([, value]) =>
                    value !== null && value !== undefined && value !== '',
            ),
        ) as Record<string, string | number>;

    const apply = (event: FormEvent) => {
        event.preventDefault();
        router.get(index.url(undefined, { query: query(form) }));
    };

    const loadMore = () => {
        if (!cursor) {
            return;
        }

        setLoading(true);
        router.get(
            index.url(undefined, { query: { ...query(filters), cursor } }),
            {},
            {
                only: ['activity'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onSuccess: (page) => {
                    const next = page.props.activity as Props['activity'];
                    setRows((current) => [...current, ...next.data]);
                    setCursor(next.next_cursor);
                },
                onFinish: () => setLoading(false),
            },
        );
    };

    const setField = (field: keyof Filters, value: string) =>
        setForm((current) => ({
            ...current,
            [field]: value === '' ? null : value,
        }));

    return (
        <>
            <Head title={t('files.admin.title')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <div className="me-auto space-y-1">
                        <h1 className="text-2xl font-semibold">
                            {t('files.admin.title')}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {t('files.admin.intro')}
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href={files()}>
                            <FolderOpen className="size-4" />
                            {t('files.title')}
                        </Link>
                    </Button>
                </div>

                <section className="flex items-start gap-3 rounded-2xl border bg-card p-5">
                    <Checkbox
                        id="external-sharing"
                        checked={externalSharing}
                        onCheckedChange={(checked) =>
                            router.post(
                                settings.url(),
                                { external_sharing: checked === true },
                                { preserveScroll: true },
                            )
                        }
                    />
                    <div className="grid gap-1">
                        <Label htmlFor="external-sharing">
                            {t('files.admin.externalSharing')}
                        </Label>
                        <p className="text-sm text-muted-foreground">
                            {t('files.admin.externalSharingHint')}
                        </p>
                    </div>
                </section>

                <section className="rounded-2xl border bg-card">
                    <div className="flex flex-wrap items-center gap-2 border-b px-4 py-3">
                        <h2 className="me-auto text-base font-semibold">
                            {t('files.admin.log')}
                        </h2>
                        <Button variant="outline" size="sm" asChild>
                            <a
                                href={exportMethod.url(undefined, {
                                    query: query(filters),
                                })}
                            >
                                <Download className="size-4" />
                                {t('files.admin.export')}
                            </a>
                        </Button>
                    </div>

                    <form
                        onSubmit={apply}
                        className="grid gap-3 border-b p-4 sm:grid-cols-2 lg:grid-cols-6"
                    >
                        <div className="grid gap-1.5">
                            <Label htmlFor="log-person">
                                {t('files.admin.person')}
                            </Label>
                            <NativeSelect
                                id="log-person"
                                value={form.user_id ?? ''}
                                onChange={(e) =>
                                    setField('user_id', e.target.value)
                                }
                            >
                                <option value="">
                                    {t('files.admin.everyone')}
                                </option>
                                {people.map((person) => (
                                    <option key={person.id} value={person.id}>
                                        {person.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="log-folder">
                                {t('files.admin.folder')}
                            </Label>
                            <NativeSelect
                                id="log-folder"
                                value={form.folder_id ?? ''}
                                onChange={(e) =>
                                    setField('folder_id', e.target.value)
                                }
                            >
                                <option value="">
                                    {t('files.admin.allFolders')}
                                </option>
                                {folders.map((folder) => (
                                    <option key={folder.id} value={folder.id}>
                                        {folder.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="log-action">
                                {t('files.admin.action')}
                            </Label>
                            <NativeSelect
                                id="log-action"
                                value={form.action ?? ''}
                                onChange={(e) =>
                                    setField('action', e.target.value)
                                }
                            >
                                <option value="">
                                    {t('files.admin.allActions')}
                                </option>
                                {actions.map((action) => (
                                    <option key={action} value={action}>
                                        {t(`files.actions.${action}`)}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="log-from">
                                {t('files.admin.from')}
                            </Label>
                            <Input
                                id="log-from"
                                type="date"
                                value={form.from ?? ''}
                                onChange={(e) =>
                                    setField('from', e.target.value)
                                }
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="log-to">
                                {t('files.admin.to')}
                            </Label>
                            <Input
                                id="log-to"
                                type="date"
                                value={form.to ?? ''}
                                onChange={(e) => setField('to', e.target.value)}
                            />
                        </div>
                        <div className="flex items-end">
                            <Button type="submit" className="w-full">
                                {t('files.admin.filter')}
                            </Button>
                        </div>
                    </form>

                    {rows.length === 0 ? (
                        <p className="p-4 text-sm text-muted-foreground">
                            {t('files.noActivity')}
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="text-xs text-muted-foreground">
                                    <tr className="border-b">
                                        <th className="px-4 py-2 text-start font-medium">
                                            {t('files.admin.when')}
                                        </th>
                                        <th className="px-4 py-2 text-start font-medium">
                                            {t('files.admin.person')}
                                        </th>
                                        <th className="px-4 py-2 text-start font-medium">
                                            {t('files.admin.action')}
                                        </th>
                                        <th className="px-4 py-2 text-start font-medium">
                                            {t('files.admin.item')}
                                        </th>
                                        <th className="px-4 py-2 text-start font-medium">
                                            {t('files.admin.ip')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {rows.map((row) => (
                                        <tr key={row.id}>
                                            <td className="px-4 py-2 whitespace-nowrap text-muted-foreground">
                                                {when(row.created_at)}
                                            </td>
                                            <td className="px-4 py-2">
                                                <span className="flex items-center gap-2">
                                                    {row.person && (
                                                        <PersonAvatar
                                                            person={row.person}
                                                        />
                                                    )}
                                                    <span dir="auto">
                                                        {row.person?.name ??
                                                            row.email ??
                                                            t('files.system')}
                                                    </span>
                                                </span>
                                            </td>
                                            <td className="px-4 py-2">
                                                {t(
                                                    `files.actions.${row.action}`,
                                                )}
                                            </td>
                                            <td
                                                className="px-4 py-2"
                                                dir="auto"
                                            >
                                                {row.subject_name}
                                            </td>
                                            <td
                                                className="px-4 py-2 text-muted-foreground tabular-nums"
                                                dir="ltr"
                                            >
                                                {row.ip}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {cursor && (
                        <div className="border-t p-3 text-center">
                            <Button
                                variant="ghost"
                                size="sm"
                                disabled={loading}
                                onClick={loadMore}
                            >
                                {t('files.admin.more')}
                            </Button>
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}

FilesAdmin.layout = {
    breadcrumbs: [
        { title: 'nav.dashboard', href: companyDashboard() },
        { title: 'nav.files', href: files() },
        { title: 'files.admin.title', href: index() },
    ],
};
