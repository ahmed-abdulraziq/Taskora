import { Head, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { useShortDate } from '@/components/files/use-short-date';
import { NativeSelect } from '@/components/native-select';
import { PersonAvatar } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { exportMethod, index } from '@/routes/audit';
import { dashboard as companyDashboard } from '@/routes/company';
import type { Person } from '@/types';

type Filters = {
    user_id?: number | null;
    action?: string | null;
    from?: string | null;
    to?: string | null;
};

type Entry = {
    id: number;
    action: string;
    label: string;
    details: string;
    person: Person | null;
    ip: string | null;
    created_at: string | null;
};

type Props = {
    filters: Filters;
    entries: { data: Entry[]; next_cursor: string | null };
    people: { id: number; name: string }[];
    actions: { value: string; label: string }[];
};

/**
 * The company's audit log (H10): role changes, removed members, the
 * company handed over, deleted projects, shares and chat moderation, with
 * filters and a CSV export. Owners and Admins only.
 */
export default function AuditLog({ filters, entries, people, actions }: Props) {
    const { t } = useTranslation();
    const when = useShortDate(true);
    const [form, setForm] = useState<Filters>(filters);
    const [rows, setRows] = useState<Entry[]>(entries.data);
    const [cursor, setCursor] = useState<string | null>(entries.next_cursor);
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
                only: ['entries'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onSuccess: (page) => {
                    const next = page.props.entries as Props['entries'];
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
            <Head title={t('audit.title')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <div className="me-auto space-y-1">
                        <h1 className="text-2xl font-semibold">
                            {t('audit.title')}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {t('audit.intro')}
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <a
                            href={exportMethod.url(undefined, {
                                query: query(filters),
                            })}
                        >
                            <Download className="size-4" />
                            {t('audit.export')}
                        </a>
                    </Button>
                </div>

                <section className="rounded-2xl border bg-card">
                    <form
                        onSubmit={apply}
                        className="grid gap-3 border-b p-4 sm:grid-cols-2 lg:grid-cols-5"
                    >
                        <div className="grid gap-1.5">
                            <Label htmlFor="audit-person">
                                {t('audit.person')}
                            </Label>
                            <NativeSelect
                                id="audit-person"
                                value={form.user_id ?? ''}
                                onChange={(e) =>
                                    setField('user_id', e.target.value)
                                }
                            >
                                <option value="">{t('audit.everyone')}</option>
                                {people.map((person) => (
                                    <option key={person.id} value={person.id}>
                                        {person.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="audit-action">
                                {t('audit.action')}
                            </Label>
                            <NativeSelect
                                id="audit-action"
                                value={form.action ?? ''}
                                onChange={(e) =>
                                    setField('action', e.target.value)
                                }
                            >
                                <option value="">
                                    {t('audit.allActions')}
                                </option>
                                {actions.map((action) => (
                                    <option
                                        key={action.value}
                                        value={action.value}
                                    >
                                        {action.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="audit-from">
                                {t('audit.from')}
                            </Label>
                            <Input
                                id="audit-from"
                                type="date"
                                value={form.from ?? ''}
                                onChange={(e) =>
                                    setField('from', e.target.value)
                                }
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="audit-to">{t('audit.to')}</Label>
                            <Input
                                id="audit-to"
                                type="date"
                                value={form.to ?? ''}
                                onChange={(e) => setField('to', e.target.value)}
                            />
                        </div>
                        <div className="flex items-end">
                            <Button type="submit" className="w-full">
                                {t('audit.filter')}
                            </Button>
                        </div>
                    </form>

                    {rows.length === 0 ? (
                        <p className="p-4 text-sm text-muted-foreground">
                            {t('audit.empty')}
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="text-xs text-muted-foreground">
                                    <tr className="border-b">
                                        <th className="px-4 py-2 text-start font-medium">
                                            {t('audit.when')}
                                        </th>
                                        <th className="px-4 py-2 text-start font-medium">
                                            {t('audit.person')}
                                        </th>
                                        <th className="px-4 py-2 text-start font-medium">
                                            {t('audit.action')}
                                        </th>
                                        <th className="px-4 py-2 text-start font-medium">
                                            {t('audit.details')}
                                        </th>
                                        <th className="px-4 py-2 text-start font-medium">
                                            {t('audit.ip')}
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
                                                            t('audit.system')}
                                                    </span>
                                                </span>
                                            </td>
                                            <td className="px-4 py-2 whitespace-nowrap">
                                                {row.label}
                                            </td>
                                            <td
                                                className="px-4 py-2"
                                                dir="auto"
                                            >
                                                {row.details}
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
                                {t('audit.more')}
                            </Button>
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}

AuditLog.layout = {
    breadcrumbs: [
        { title: 'nav.dashboard', href: companyDashboard() },
        { title: 'audit.title', href: index() },
    ],
};
