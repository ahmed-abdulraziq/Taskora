import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { Check, Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { AssetDialog } from '@/components/assets/asset-dialogs';
import { AssetStatePill } from '@/components/assets/asset-state';
import {
    Cell,
    DataTable,
    Empty,
    ErpPage,
    Facts,
    Pager,
    useErpFormat,
    ViewTabs,
} from '@/components/erp/bits';
import { ACT } from '@/components/erp/dialogs';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { confirm, index, show } from '@/routes/assets';
import type { AssetState, CompanyAsset, Paginated } from '@/types';

const VIEWS = ['all', 'mine'] as const;
const STATES: AssetState[] = ['held', 'free', 'overdue', 'retired'];

type View = (typeof VIEWS)[number];

/** What the company lends its people: mine, or all of it. */
export default function Assets({
    view,
    state,
    q,
    mine,
    assets,
    manages,
    categories,
}: {
    view: View;
    state: AssetState | null;
    q: string;
    mine: CompanyAsset[] | null;
    assets: Paginated<CompanyAsset> | null;
    manages: boolean;
    categories: string[];
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [adding, setAdding] = useState(false);
    const [search, setSearch] = useState(q);

    setLayoutProps({
        breadcrumbs: [{ title: t('assets.title'), href: index() }],
    });

    const open = (query: { view: View; state?: string; q?: string }) =>
        router.get(
            index.url(undefined, {
                query: Object.fromEntries(
                    Object.entries(query).filter(([, value]) => value),
                ),
            }),
            {},
            { preserveScroll: true },
        );

    return (
        <>
            <Head title={t('assets.title')} />
            <ErpPage
                title={t('assets.title')}
                description={t(
                    view === 'mine'
                        ? 'assets.mineDescription'
                        : 'assets.description',
                )}
                actions={
                    manages && (
                        <Button onClick={() => setAdding(true)}>
                            <Plus />
                            {t('assets.new')}
                        </Button>
                    )
                }
            >
                {manages && (
                    <div className="flex flex-wrap items-center gap-2">
                        <ViewTabs
                            views={VIEWS.map((value) => ({
                                value,
                                label: t(`assets.views.${value}`),
                            }))}
                            value={view}
                            onChange={(next) => open({ view: next })}
                        />
                        {view === 'all' && (
                            <>
                                <NativeSelect
                                    className="w-auto"
                                    aria-label={t('assets.anyState')}
                                    value={state ?? ''}
                                    onChange={(e) =>
                                        open({ view, state: e.target.value, q })
                                    }
                                >
                                    <option value="">
                                        {t('assets.anyState')}
                                    </option>
                                    {STATES.map((one) => (
                                        <option key={one} value={one}>
                                            {t(`assets.states.${one}`)}
                                        </option>
                                    ))}
                                </NativeSelect>
                                <form
                                    role="search"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        open({
                                            view,
                                            state: state ?? '',
                                            q: search.trim(),
                                        });
                                    }}
                                >
                                    <Input
                                        type="search"
                                        className="w-60"
                                        aria-label={t('assets.search')}
                                        placeholder={t('assets.search')}
                                        value={search}
                                        onChange={(e) =>
                                            setSearch(e.target.value)
                                        }
                                    />
                                </form>
                            </>
                        )}
                    </div>
                )}
                {mine &&
                    (mine.length === 0 ? (
                        <Empty
                            title={t('assets.empty.mine')}
                            text={t('assets.empty.mineText')}
                        />
                    ) : (
                        <ul className="grid gap-3 md:grid-cols-2">
                            {mine.map((asset) => (
                                <MyAsset key={asset.id} asset={asset} />
                            ))}
                        </ul>
                    ))}
                {assets &&
                    (assets.data.length === 0 ? (
                        <Empty
                            title={t(
                                state || q
                                    ? 'assets.empty.found'
                                    : 'assets.empty.all',
                            )}
                            text={t(
                                state || q
                                    ? 'assets.empty.foundText'
                                    : 'assets.empty.allText',
                            )}
                        />
                    ) : (
                        <DataTable
                            head={[
                                { label: t('assets.fields.name') },
                                { label: t('assets.fields.holder') },
                                { label: t('assets.fields.givenOn') },
                                { label: t('assets.fields.dueOn') },
                                { label: t('assets.fields.state') },
                            ]}
                        >
                            {assets.data.map((asset) => (
                                <tr key={asset.id}>
                                    <Cell>
                                        <Link
                                            href={show({
                                                companyAsset: asset.id,
                                            })}
                                            className="font-medium hover:underline"
                                            dir="auto"
                                        >
                                            {asset.name}
                                        </Link>
                                        <span className="block text-xs text-muted-foreground">
                                            <Facts
                                                of={[
                                                    asset.category,
                                                    asset.serial,
                                                ]}
                                            />
                                        </span>
                                    </Cell>
                                    <Cell className="whitespace-nowrap">
                                        {asset.holder?.name ?? '—'}
                                    </Cell>
                                    <Cell className="whitespace-nowrap">
                                        {asset.holder
                                            ? date(asset.holder.given_on)
                                            : '—'}
                                    </Cell>
                                    <Cell className="whitespace-nowrap">
                                        {asset.holder?.due_on
                                            ? date(asset.holder.due_on)
                                            : '—'}
                                    </Cell>
                                    <Cell>
                                        <AssetStatePill asset={asset} />
                                    </Cell>
                                </tr>
                            ))}
                        </DataTable>
                    ))}
                {assets && <Pager page={assets} />}
            </ErpPage>
            {adding && (
                <AssetDialog
                    asset={null}
                    categories={categories}
                    onClose={() => setAdding(false)}
                />
            )}
        </>
    );
}

function MyAsset({ asset }: { asset: CompanyAsset }) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const holder = asset.holder;

    return (
        <li className="grid content-start gap-2 rounded-2xl border bg-card p-4 text-sm">
            <p className="flex items-start gap-2">
                <span className="me-auto text-base font-medium" dir="auto">
                    {asset.name}
                </span>
                <AssetStatePill asset={asset} />
            </p>
            <p className="text-muted-foreground">
                <Facts of={[asset.category, asset.serial]} />
            </p>
            {holder && (
                <>
                    <p className="text-muted-foreground">
                        <Facts
                            of={[
                                t('assets.since', {
                                    date: date(holder.given_on),
                                }),
                                holder.due_on &&
                                    t('assets.until', {
                                        date: date(holder.due_on),
                                    }),
                            ]}
                        />
                    </p>
                    {holder.given_note && <p dir="auto">{holder.given_note}</p>}
                    {!holder.confirmed_at && (
                        <div>
                            <Button
                                size="sm"
                                onClick={() =>
                                    router.post(
                                        confirm.url({ companyAsset: asset.id }),
                                        {},
                                        ACT,
                                    )
                                }
                            >
                                <Check />
                                {t('assets.confirm')}
                            </Button>
                        </div>
                    )}
                </>
            )}
        </li>
    );
}
