import { Head, router, setLayoutProps, usePage } from '@inertiajs/react';
import { BellRing, Check, CheckCheck, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    ErpPage,
    Facts,
    Panel,
    useErpFormat,
    ViewTabs,
} from '@/components/erp/bits';
import { ACT, confirmDelete } from '@/components/erp/dialogs';
import { PageBody } from '@/components/handbook/page-body';
import { PageDialog } from '@/components/handbook/page-dialog';
import { PageMarks } from '@/components/handbook/page-marks';
import { PersonAvatar } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { confirm, destroy, index, remind, show } from '@/routes/handbook';
import type { CompanyPage, HandbookOptions, PageReader } from '@/types';

/** One page or announcement, and who read it for whoever writes them. */
export default function HandbookPage({
    page,
    writes,
    readers,
    options,
}: {
    page: CompanyPage;
    writes: boolean;
    readers: PageReader[] | null;
    options: HandbookOptions | null;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [editing, setEditing] = useState(false);
    // Whoever wrote it isn't asked to confirm.
    const mine = page.author?.id === usePage().props.auth.user?.id;

    setLayoutProps({
        breadcrumbs: [
            {
                title: t(`handbook.kinds.${page.kind}`),
                href: index(undefined, { query: { kind: page.kind } }),
            },
            { title: page.title, href: show({ companyPage: page.id }) },
        ],
    });

    return (
        <>
            <Head title={page.title} />
            <ErpPage
                title={page.title}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        <span>
                            <Facts
                                of={[
                                    page.section,
                                    page.author?.name,
                                    date(
                                        (page.kind === 'handbook'
                                            ? page.updated_at
                                            : (page.published_at ??
                                              page.updated_at)
                                        ).slice(0, 10),
                                    ),
                                ]}
                            />
                        </span>
                        <PageMarks page={page} />
                    </span>
                }
                actions={
                    writes && (
                        <>
                            <Button
                                variant="outline"
                                onClick={() => setEditing(true)}
                            >
                                <Pencil />
                                {t('handbook.editPage')}
                            </Button>
                            <Button
                                variant="ghost"
                                className="text-destructive"
                                onClick={() =>
                                    confirmDelete(
                                        t('handbook.confirmDelete', {
                                            title: page.title,
                                        }),
                                        destroy.url({ companyPage: page.id }),
                                    )
                                }
                            >
                                <Trash2 />
                                {t('handbook.delete')}
                            </Button>
                        </>
                    )
                }
            >
                <div className="grid items-start gap-5 lg:grid-cols-3">
                    <Panel
                        className={
                            readers && page.published_at
                                ? 'md:p-6 lg:col-span-2'
                                : 'md:p-6 lg:col-span-3'
                        }
                    >
                        <PageBody body={page.body} />
                        {page.confirm && !mine && page.published_at && (
                            <div className="mt-6 border-t pt-4">
                                {page.read ? (
                                    <p className="flex items-center gap-2 text-sm text-muted-foreground">
                                        <CheckCheck className="size-4 text-emerald-600" />
                                        {t('handbook.confirmed')}
                                    </p>
                                ) : (
                                    <Button
                                        onClick={() =>
                                            router.post(
                                                confirm.url({
                                                    companyPage: page.id,
                                                }),
                                                {},
                                                ACT,
                                            )
                                        }
                                    >
                                        <Check />
                                        {t('handbook.confirm')}
                                    </Button>
                                )}
                            </div>
                        )}
                    </Panel>
                    {readers && page.published_at && (
                        <Readers page={page} readers={readers} />
                    )}
                </div>
            </ErpPage>
            {editing && options && (
                <PageDialog
                    page={page}
                    kind={page.kind}
                    options={options}
                    onClose={() => setEditing(false)}
                />
            )}
        </>
    );
}

function Readers({
    page,
    readers,
}: {
    page: CompanyPage;
    readers: PageReader[];
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const at = (reader: PageReader) =>
        page.confirm ? reader.confirmed_at : reader.read_at;
    const done = readers.filter((reader) => at(reader));
    const left = readers.filter((reader) => !at(reader));
    const [view, setView] = useState<'left' | 'done'>('left');
    const shown = view === 'left' ? left : done;

    return (
        <Panel title={t('handbook.readers')}>
            <div className="grid gap-3">
                <ViewTabs
                    views={[
                        {
                            value: 'left',
                            label: t('handbook.notRead', { n: left.length }),
                        },
                        {
                            value: 'done',
                            label: t('handbook.didRead', { n: done.length }),
                        },
                    ]}
                    value={view}
                    onChange={setView}
                />
                {shown.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t(
                            view === 'left'
                                ? 'handbook.allRead'
                                : 'handbook.noneRead',
                        )}
                    </p>
                ) : (
                    <ul className="grid max-h-96 gap-2 overflow-y-auto">
                        {shown.map((reader) => (
                            <li
                                key={reader.person.id}
                                className="flex items-center gap-2 text-sm"
                            >
                                <PersonAvatar person={reader.person} />
                                <span className="me-auto truncate">
                                    {reader.person.name}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {at(reader)
                                        ? date(String(at(reader)).slice(0, 10))
                                        : reader.read_at &&
                                          t('handbook.opened')}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
                {view === 'left' && left.length > 0 && (
                    <Button
                        variant="outline"
                        onClick={() =>
                            router.post(
                                remind.url({ companyPage: page.id }),
                                {},
                                ACT,
                            )
                        }
                    >
                        <BellRing />
                        {t('handbook.remind')}
                    </Button>
                )}
            </div>
        </Panel>
    );
}
