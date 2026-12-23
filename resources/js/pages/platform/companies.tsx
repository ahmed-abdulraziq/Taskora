import { Head, Link, router } from '@inertiajs/react';
import { Building2, Search } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { NativeSelect } from '@/components/native-select';
import { Pager, StatusBadge, useDates } from '@/components/platform/bits';
import type { Pagination, PlatformStatus } from '@/components/platform/bits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index, show } from '@/routes/platform/companies';

type Row = {
    id: number;
    name: string;
    slug: string;
    logo_url: string | null;
    status: PlatformStatus;
    created_at: string | null;
    owner: { name: string; email: string } | null;
    members: number;
    projects: number;
};

const STATUSES = ['all', 'active', 'suspended', 'deleting'] as const;

/**
 * Every company on the platform (T-605), newest first.
 */
export default function PlatformCompanies({
    companies,
    filters,
    pagination,
}: {
    companies: Row[];
    filters: { q: string; status: string };
    pagination: Pagination;
}) {
    const { t } = useTranslation();
    const { date } = useDates();
    const [q, setQ] = useState(filters.q);
    const [status, setStatus] = useState(filters.status);

    const search = (event: FormEvent) => {
        event.preventDefault();
        router.get(index.url(), { q, status }, { preserveState: true });
    };

    return (
        <>
            <Head title={t('platform.nav.companies')} />

            <form
                onSubmit={search}
                className="flex flex-wrap items-center gap-2"
            >
                <Input
                    value={q}
                    onChange={(e) => setQ(e.target.value)}
                    placeholder={t('platform.searchCompanies')}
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
                                {t('platform.company')}
                            </th>
                            <th className="px-4 py-2 text-start font-medium">
                                {t('platform.owner')}
                            </th>
                            <th className="px-4 py-2 text-end font-medium">
                                {t('platform.members')}
                            </th>
                            <th className="px-4 py-2 text-end font-medium">
                                {t('platform.projects')}
                            </th>
                            <th className="px-4 py-2 text-start font-medium">
                                {t('platform.created')}
                            </th>
                            <th className="px-4 py-2 text-start font-medium">
                                {t('platform.statusFilter')}
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {companies.length === 0 && (
                            <tr>
                                <td
                                    colSpan={6}
                                    className="px-4 py-6 text-center text-muted-foreground"
                                >
                                    {t('platform.noCompanies')}
                                </td>
                            </tr>
                        )}
                        {companies.map((company) => (
                            <tr key={company.id}>
                                <td className="px-4 py-2">
                                    <Link
                                        href={show(company.id)}
                                        className="flex items-center gap-2 font-medium hover:underline"
                                    >
                                        {company.logo_url ? (
                                            <img
                                                src={company.logo_url}
                                                alt=""
                                                className="size-7 rounded-md border object-contain"
                                            />
                                        ) : (
                                            <span className="flex size-7 items-center justify-center rounded-md bg-accent">
                                                <Building2 className="size-3.5" />
                                            </span>
                                        )}
                                        <span className="grid leading-tight">
                                            <span dir="auto">
                                                {company.name}
                                            </span>
                                            <span
                                                className="text-xs font-normal text-muted-foreground"
                                                dir="ltr"
                                            >
                                                {company.slug}
                                            </span>
                                        </span>
                                    </Link>
                                </td>
                                <td className="px-4 py-2">
                                    {company.owner && (
                                        <span className="grid leading-tight">
                                            <span dir="auto">
                                                {company.owner.name}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {company.owner.email}
                                            </span>
                                        </span>
                                    )}
                                </td>
                                <td className="px-4 py-2 text-end tabular-nums">
                                    {company.members}
                                </td>
                                <td className="px-4 py-2 text-end tabular-nums">
                                    {company.projects}
                                </td>
                                <td className="px-4 py-2 whitespace-nowrap text-muted-foreground">
                                    {date(company.created_at)}
                                </td>
                                <td className="px-4 py-2">
                                    <StatusBadge status={company.status} />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <Pager pagination={pagination} />
        </>
    );
}
