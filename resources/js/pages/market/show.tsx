import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { Copy, ExternalLink, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import {
    Empty,
    ErpPage,
    Facts,
    Money,
    Panel,
    useErpFormat,
} from '@/components/erp/bits';
import { ACT, confirmDelete } from '@/components/erp/dialogs';
import {
    Budget,
    Face,
    OfferPill,
    ReputationLine,
    Skills,
    VerifiedBadge,
} from '@/components/market/bits';
import { ProjectDialog } from '@/components/market/project-dialog';
import { ProjectPill } from '@/components/market/project-pill';
import { Button } from '@/components/ui/button';
import { destroy, index, show, status } from '@/routes/market';
import { show as showOffer } from '@/routes/market/offers';
import type { PostedProject, ReceivedOffer } from '@/types';

/** One posted project, and who offered to do it. */
export default function ShowMarketProject({
    project,
    offers,
}: {
    project: PostedProject;
    offers: ReceivedOffer[];
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [editing, setEditing] = useState(false);
    const id = { marketProject: project.id };
    const awarded = project.status === 'awarded';

    setLayoutProps({
        breadcrumbs: [
            { title: t('market.title'), href: index() },
            { title: project.title, href: show(id) },
        ],
    });

    return (
        <>
            <Head title={project.title} />
            <ErpPage
                title={project.title}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        <ProjectPill project={project} />
                        <Budget
                            min={project.budget_min}
                            max={project.budget_max}
                            currency={project.currency}
                        />
                        <span>
                            <Facts
                                of={[
                                    t('market.inDays', { n: project.days }),
                                    t('market.until', {
                                        date: date(project.closes_on),
                                    }),
                                ]}
                            />
                        </span>
                    </span>
                }
                actions={
                    <>
                        <Button
                            variant="outline"
                            onClick={() =>
                                void navigator.clipboard
                                    .writeText(project.url)
                                    .then(() =>
                                        toast.success(t('forms.copied')),
                                    )
                            }
                        >
                            <Copy />
                            {t('market.copyLink')}
                        </Button>
                        <Button variant="outline" asChild>
                            <a
                                href={project.url}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <ExternalLink />
                                {t('market.publicPage')}
                            </a>
                        </Button>
                        {!awarded && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => setEditing(true)}
                                >
                                    <Pencil />
                                    {t('market.edit')}
                                </Button>
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        router.post(
                                            status.url(id),
                                            { open: project.status !== 'open' },
                                            ACT,
                                        )
                                    }
                                >
                                    {t(
                                        project.status === 'open'
                                            ? 'market.closeOffers'
                                            : 'market.reopenOffers',
                                    )}
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="text-destructive"
                                    aria-label={t('market.delete')}
                                    onClick={() =>
                                        confirmDelete(
                                            t('market.confirmDelete'),
                                            destroy.url(id),
                                        )
                                    }
                                >
                                    <Trash2 />
                                </Button>
                            </>
                        )}
                    </>
                }
            >
                <Panel>
                    <div className="grid gap-3">
                        <p className="text-sm whitespace-pre-line" dir="auto">
                            {project.description}
                        </p>
                        <Skills of={project.skills} />
                    </div>
                </Panel>
                <h2 className="text-lg font-semibold">
                    {t('market.offersCount', { n: offers.length })}
                </h2>
                {offers.length === 0 ? (
                    <Empty
                        title={t('market.noOffersYet')}
                        text={t('market.noOffersYetText')}
                    />
                ) : (
                    <ul className="grid gap-3">
                        {offers.map((offer) => (
                            <li
                                key={offer.id}
                                className="relative grid gap-3 rounded-2xl border bg-card p-4 hover:bg-muted/40"
                            >
                                <div className="flex flex-wrap items-start gap-3">
                                    <Face
                                        name={offer.freelancer.name}
                                        url={offer.freelancer.avatar_url}
                                    />
                                    <div className="me-auto min-w-0">
                                        <p className="flex flex-wrap items-center gap-2 font-medium">
                                            <Link
                                                href={showOffer({
                                                    ...id,
                                                    offer: offer.id,
                                                })}
                                                className="after:absolute after:inset-0"
                                                dir="auto"
                                            >
                                                {offer.freelancer.name}
                                            </Link>
                                            {offer.freelancer.verified && (
                                                <VerifiedBadge />
                                            )}
                                        </p>
                                        {offer.freelancer.headline && (
                                            <p
                                                className="text-sm text-muted-foreground"
                                                dir="auto"
                                            >
                                                {offer.freelancer.headline}
                                            </p>
                                        )}
                                        <ReputationLine of={offer.freelancer} />
                                    </div>
                                    <div className="grid justify-items-end gap-1 text-sm">
                                        <Money
                                            amount={offer.amount}
                                            currency={project.currency}
                                            className="text-base font-semibold"
                                        />
                                        <span className="text-muted-foreground">
                                            {t('market.inDays', {
                                                n: offer.days,
                                            })}
                                        </span>
                                        {offer.status !== 'sent' && (
                                            <OfferPill status={offer.status} />
                                        )}
                                    </div>
                                </div>
                                <p
                                    className="line-clamp-3 text-sm whitespace-pre-line"
                                    dir="auto"
                                >
                                    {offer.message}
                                </p>
                            </li>
                        ))}
                    </ul>
                )}
            </ErpPage>
            {editing && (
                <ProjectDialog
                    project={project}
                    onClose={() => setEditing(false)}
                />
            )}
        </>
    );
}
