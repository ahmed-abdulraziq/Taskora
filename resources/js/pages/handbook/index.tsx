import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { Pin, Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Empty,
    ErpPage,
    Facts,
    Pager,
    useErpFormat,
    ViewTabs,
} from '@/components/erp/bits';
import { PageDialog } from '@/components/handbook/page-dialog';
import { PageMarks } from '@/components/handbook/page-marks';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index, show } from '@/routes/handbook';
import type {
    CompanyPageSummary,
    HandbookOptions,
    PageKind,
    Paginated,
} from '@/types';

const KINDS: PageKind[] = ['announcement', 'handbook'];

/** The company's announcements, and its handbook by section. */
export default function Handbook({
    kind,
    q,
    pages,
    writes,
    options,
}: {
    kind: PageKind;
    q: string;
    pages: Paginated<CompanyPageSummary>;
    writes: boolean;
    options: HandbookOptions | null;
}) {
    const { t } = useTranslation();
    const [adding, setAdding] = useState(false);
    const [search, setSearch] = useState(q);

    setLayoutProps({
        breadcrumbs: [{ title: t('handbook.title'), href: index() }],
    });

    const open = (next: PageKind, words = '') =>
        router.get(
            index.url(undefined, {
                query: { kind: next, ...(words && { q: words }) },
            }),
            {},
            { preserveScroll: true },
        );
    const sections = [...new Set(pages.data.map((page) => page.section))];

    return (
        <>
            <Head title={t('handbook.title')} />
            <ErpPage
                title={t('handbook.title')}
                description={t('handbook.description')}
                actions={
                    writes && (
                        <Button onClick={() => setAdding(true)}>
                            <Plus />
                            {t(`handbook.new.${kind}`)}
                        </Button>
                    )
                }
            >
                <div className="flex flex-wrap items-center gap-2">
                    <ViewTabs
                        views={KINDS.map((value) => ({
                            value,
                            label: t(`handbook.kinds.${value}`),
                        }))}
                        value={kind}
                        onChange={(next) => open(next)}
                    />
                    <form
                        role="search"
                        onSubmit={(e) => {
                            e.preventDefault();
                            open(kind, search.trim());
                        }}
                    >
                        <Input
                            type="search"
                            className="w-56"
                            aria-label={t('handbook.search')}
                            placeholder={t('handbook.search')}
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                    </form>
                </div>
                {pages.data.length === 0 ? (
                    <Empty
                        title={t(
                            q
                                ? 'handbook.empty.search'
                                : `handbook.empty.${kind}`,
                        )}
                        text={t(
                            q
                                ? 'handbook.empty.searchText'
                                : writes
                                  ? `handbook.empty.${kind}Write`
                                  : 'handbook.empty.text',
                        )}
                    />
                ) : kind === 'announcement' ? (
                    <PageList pages={pages.data} />
                ) : (
                    sections.map((section) => (
                        <section key={section ?? ''} className="grid gap-2">
                            {(section || sections.length > 1) && (
                                <h2 className="font-semibold" dir="auto">
                                    {section ?? t('handbook.noSection')}
                                </h2>
                            )}
                            <PageList
                                pages={pages.data.filter(
                                    (page) => page.section === section,
                                )}
                            />
                        </section>
                    ))
                )}
                <Pager page={pages} />
            </ErpPage>
            {adding && options && (
                <PageDialog
                    page={null}
                    kind={kind}
                    options={options}
                    onClose={() => setAdding(false)}
                />
            )}
        </>
    );
}

function PageList({ pages }: { pages: CompanyPageSummary[] }) {
    const { t } = useTranslation();
    const { date } = useErpFormat();

    return (
        <ul className="grid gap-2">
            {pages.map((page) => (
                <li key={page.id}>
                    <Link
                        href={show({ companyPage: page.id })}
                        className="grid gap-1 rounded-2xl border bg-card p-4 hover:bg-muted/40"
                    >
                        <span className="flex flex-wrap items-center gap-2">
                            {page.pinned && (
                                <Pin
                                    className="size-4 text-primary"
                                    aria-label={t('handbook.fields.pinned')}
                                />
                            )}
                            <span
                                className={
                                    page.read ? 'font-medium' : 'font-semibold'
                                }
                                dir="auto"
                            >
                                {page.title}
                            </span>
                            <PageMarks page={page} />
                        </span>
                        <span
                            className="line-clamp-2 text-sm text-muted-foreground"
                            dir="auto"
                        >
                            {page.excerpt}
                        </span>
                        {page.kind === 'announcement' && page.published_at && (
                            <span className="text-xs text-muted-foreground">
                                <Facts
                                    of={[
                                        page.author?.name,
                                        date(page.published_at.slice(0, 10)),
                                    ]}
                                />
                            </span>
                        )}
                    </Link>
                </li>
            ))}
        </ul>
    );
}
