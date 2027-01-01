import { Head, Link } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import {
    Empty,
    Facts,
    Money,
    Panel,
    useErpFormat,
} from '@/components/erp/bits';
import {
    AgreementPill,
    Face,
    OfferPill,
    ReputationLine,
    VerifiedBadge,
} from '@/components/market/bits';
import { MarketFrame } from '@/components/market/frame';
import { Button } from '@/components/ui/button';
import { index, profile } from '@/routes/freelance';
import { show as showOffer } from '@/routes/freelance/offers';
import { show as showPerson } from '@/routes/freelance/people';
import type { Freelancer, SentOffer } from '@/types';

/** A freelancer's own side: their page, and every offer they sent. */
export default function MyFreelance({
    person,
    published,
    hidden,
    offers,
}: {
    person: Freelancer;
    published: boolean;
    hidden: boolean;
    offers: SentOffer[];
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    // What waits for them or is under way comes first.
    const open = (offer: SentOffer) =>
        offer.agreement !== null &&
        !['completed', 'cancelled'].includes(offer.agreement);
    const groups = [
        [t('market.underWay'), offers.filter(open)],
        [t('market.myOffers'), offers.filter((offer) => !open(offer))],
    ] as const;

    return (
        <>
            <Head title={t('market.mine')} />
            <MarketFrame>
                {(hidden || !published) && (
                    <p className="rounded-lg bg-amber-500/10 px-3 py-2 text-sm text-amber-800 dark:text-amber-300">
                        {t(
                            hidden
                                ? 'market.pageHidden'
                                : 'market.notPublished',
                        )}
                    </p>
                )}
                <Panel>
                    <div className="flex flex-wrap items-center gap-3">
                        <Face name={person.name} url={person.avatar_url} />
                        <div className="me-auto min-w-0">
                            <h1 className="flex flex-wrap items-center gap-2 font-semibold">
                                <bdi>{person.name}</bdi>
                                {person.verified && <VerifiedBadge />}
                            </h1>
                            <ReputationLine of={person} />
                        </div>
                        <Button size="sm" variant="outline" asChild>
                            <Link href={showPerson({ slug: person.slug })}>
                                {t('market.viewPage')}
                            </Link>
                        </Button>
                        <Button size="sm" variant="outline" asChild>
                            <Link href={profile()}>
                                <Pencil />
                                {t('market.editPage')}
                            </Link>
                        </Button>
                    </div>
                </Panel>
                {offers.length === 0 && (
                    <Empty
                        title={t('market.noOffersSent')}
                        text={t('market.noOffersSentText')}
                        action={
                            <Button asChild>
                                <Link href={index()}>{t('market.browse')}</Link>
                            </Button>
                        }
                    />
                )}
                {groups.map(
                    ([title, rows]) =>
                        rows.length > 0 && (
                            <section key={title} className="grid gap-3">
                                <h2 className="text-base font-semibold">
                                    {title}
                                </h2>
                                <ul className="grid gap-2">
                                    {rows.map((offer) => (
                                        <li key={offer.id}>
                                            <Link
                                                href={showOffer({
                                                    offer: offer.id,
                                                })}
                                                className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-2xl border bg-card p-4 hover:border-primary"
                                            >
                                                <span className="me-auto grid min-w-0">
                                                    <span
                                                        className="font-medium"
                                                        dir="auto"
                                                    >
                                                        {offer.project.title}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        <Facts
                                                            of={[
                                                                offer.company,
                                                                date(
                                                                    offer.created_at,
                                                                ),
                                                            ]}
                                                        />
                                                    </span>
                                                </span>
                                                <Money
                                                    amount={offer.amount}
                                                    currency={
                                                        offer.project.currency
                                                    }
                                                    className="text-sm"
                                                />
                                                {offer.agreement ? (
                                                    <AgreementPill
                                                        status={offer.agreement}
                                                    />
                                                ) : (
                                                    <OfferPill
                                                        status={offer.status}
                                                        lost={offer.lost}
                                                    />
                                                )}
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        ),
                )}
            </MarketFrame>
        </>
    );
}
