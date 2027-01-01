import { Head, router, setLayoutProps } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    CalendarClock,
    HandHelping,
    Pencil,
    Trash2,
    Undo2,
} from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    AssetDialog,
    DueDialog,
    GiveDialog,
    TakeBackDialog,
} from '@/components/assets/asset-dialogs';
import { AssetStatePill } from '@/components/assets/asset-state';
import { ErpPage, Facts, Panel, useErpFormat } from '@/components/erp/bits';
import { ACT, confirmDelete } from '@/components/erp/dialogs';
import { Button } from '@/components/ui/button';
import { destroy, index, retire, show } from '@/routes/assets';
import type { AssetCustody, CompanyAssetDetails } from '@/types';

/** One thing the company owns, and everyone who has had it. */
export default function Asset({
    asset,
    people,
    categories,
}: {
    asset: CompanyAssetDetails;
    people: { id: number; name: string }[];
    categories: string[];
}) {
    const { t } = useTranslation();
    const [dialog, setDialog] = useState<
        'edit' | 'give' | 'back' | 'due' | null
    >(null);
    const close = () => setDialog(null);

    setLayoutProps({
        breadcrumbs: [
            { title: t('assets.title'), href: index() },
            { title: asset.name, href: show({ companyAsset: asset.id }) },
        ],
    });

    return (
        <>
            <Head title={asset.name} />
            <ErpPage
                title={asset.name}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        <span>
                            <Facts of={[asset.category, asset.serial]} />
                        </span>
                        <AssetStatePill asset={asset} />
                    </span>
                }
                actions={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setDialog('edit')}
                        >
                            <Pencil />
                            {t('handbook.editPage')}
                        </Button>
                        {asset.holder ? (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => setDialog('due')}
                                >
                                    <CalendarClock />
                                    {t('assets.changeDue')}
                                </Button>
                                <Button onClick={() => setDialog('back')}>
                                    <Undo2 />
                                    {t('assets.takeBack')}
                                </Button>
                            </>
                        ) : (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        router.put(
                                            retire.url({
                                                companyAsset: asset.id,
                                            }),
                                            { retired: !asset.retired },
                                            ACT,
                                        )
                                    }
                                >
                                    {asset.retired ? (
                                        <ArchiveRestore />
                                    ) : (
                                        <Archive />
                                    )}
                                    {t(
                                        asset.retired
                                            ? 'assets.restore'
                                            : 'assets.retire',
                                    )}
                                </Button>
                                {!asset.retired && (
                                    <Button onClick={() => setDialog('give')}>
                                        <HandHelping />
                                        {t('assets.give')}
                                    </Button>
                                )}
                            </>
                        )}
                    </>
                }
            >
                {asset.note && (
                    <Panel title={t('assets.fields.note')}>
                        <p className="text-sm whitespace-pre-wrap" dir="auto">
                            {asset.note}
                        </p>
                    </Panel>
                )}
                <Panel title={t('assets.history')}>
                    {asset.history.length === 0 ? (
                        <div className="grid justify-items-start gap-3 text-sm text-muted-foreground">
                            <p>{t('assets.empty.history')}</p>
                            <Button
                                size="sm"
                                variant="ghost"
                                className="text-destructive"
                                onClick={() =>
                                    confirmDelete(
                                        t('assets.confirmDelete', {
                                            name: asset.name,
                                        }),
                                        destroy.url({ companyAsset: asset.id }),
                                    )
                                }
                            >
                                <Trash2 />
                                {t('assets.delete')}
                            </Button>
                        </div>
                    ) : (
                        <ol className="divide-y">
                            {asset.history.map((custody) => (
                                <Custody key={custody.id} custody={custody} />
                            ))}
                        </ol>
                    )}
                </Panel>
            </ErpPage>
            {dialog === 'edit' && (
                <AssetDialog
                    asset={asset}
                    categories={categories}
                    onClose={close}
                />
            )}
            {dialog === 'give' && (
                <GiveDialog asset={asset} people={people} onClose={close} />
            )}
            {dialog === 'back' && (
                <TakeBackDialog asset={asset} onClose={close} />
            )}
            {dialog === 'due' && <DueDialog asset={asset} onClose={close} />}
        </>
    );
}

function Custody({ custody }: { custody: AssetCustody }) {
    const { t } = useTranslation();
    const { date } = useErpFormat();

    return (
        <li className="grid gap-1 py-3 text-sm first:pt-0 last:pb-0">
            <p className="font-medium">{custody.name}</p>
            <p className="text-muted-foreground">
                <Facts
                    of={[
                        t('assets.since', { date: date(custody.given_on) }),
                        custody.returned_on
                            ? t('assets.returned', {
                                  date: date(custody.returned_on),
                              })
                            : custody.due_on &&
                              t('assets.until', { date: date(custody.due_on) }),
                        t(
                            custody.confirmed_at
                                ? 'assets.confirmed'
                                : 'assets.notConfirmed',
                        ),
                    ]}
                />
            </p>
            {custody.given_note && (
                <p dir="auto">
                    {t('assets.whenGiven', { note: custody.given_note })}
                </p>
            )}
            {custody.returned_note && (
                <p dir="auto">
                    {t('assets.whenReturned', { note: custody.returned_note })}
                </p>
            )}
        </li>
    );
}
