import { Head, Link, usePage } from '@inertiajs/react';
import { ExternalLink, Pencil } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Facts, Panel, Pill, useErpFormat } from '@/components/erp/bits';
import {
    Face,
    ReportButton,
    ReputationLine,
    Skills,
    Stars,
    VerifiedBadge,
} from '@/components/market/bits';
import { MarketFrame } from '@/components/market/frame';
import { Button } from '@/components/ui/button';
import { profile } from '@/routes/freelance';
import type { Freelancer, FreelancerReview, FreelancerWork } from '@/types';

/** A freelancer's public page. */
export default function FreelancePerson({
    person,
    reviews,
    own,
}: {
    person: Freelancer & { works: FreelancerWork[]; published: boolean };
    reviews: FreelancerReview[];
    own: boolean;
}) {
    const { t } = useTranslation();
    const { auth } = usePage().props;
    const { date } = useErpFormat();

    return (
        <>
            <Head title={person.name} />
            <MarketFrame>
                {own && !person.published && (
                    <p className="rounded-lg bg-amber-500/10 px-3 py-2 text-sm text-amber-800 dark:text-amber-300">
                        {t('market.onlyYou')}
                    </p>
                )}
                <Panel>
                    <div className="flex flex-wrap items-start gap-4">
                        <Face
                            name={person.name}
                            url={person.avatar_url}
                            className="size-16 text-xl"
                        />
                        <div className="me-auto grid min-w-0 gap-1">
                            <h1 className="flex flex-wrap items-center gap-2 text-2xl font-semibold">
                                <bdi>{person.name}</bdi>
                                {person.verified && <VerifiedBadge />}
                            </h1>
                            <p dir="auto">{person.headline}</p>
                            <p className="text-sm text-muted-foreground">
                                <Facts
                                    of={[
                                        t(
                                            `market.specialties.${person.specialty}`,
                                        ),
                                        person.city,
                                        t('market.since', {
                                            date: date(person.since),
                                        }),
                                    ]}
                                />
                            </p>
                            <ReputationLine of={person} />
                        </div>
                        <div className="flex items-center gap-2">
                            <Pill tone={person.available ? 'good' : 'neutral'}>
                                {t(
                                    person.available
                                        ? 'market.available'
                                        : 'market.busy',
                                )}
                            </Pill>
                            {own && (
                                <Button size="sm" variant="outline" asChild>
                                    <Link href={profile()}>
                                        <Pencil />
                                        {t('market.editPage')}
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </div>
                </Panel>
                <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <div className="grid min-w-0 gap-5">
                        <Panel title={t('market.about')}>
                            <p
                                className="leading-relaxed whitespace-pre-line"
                                dir="auto"
                            >
                                {person.bio}
                            </p>
                        </Panel>
                        {person.works.length > 0 && (
                            <Panel title={t('market.works')}>
                                <ul className="grid gap-4 sm:grid-cols-2">
                                    {person.works.map((work, i) => (
                                        <li
                                            key={i}
                                            className="grid content-start gap-1 rounded-xl border p-3 text-sm"
                                        >
                                            <p
                                                className="font-medium"
                                                dir="auto"
                                            >
                                                {work.title}
                                            </p>
                                            {work.text && (
                                                <p
                                                    className="whitespace-pre-line text-muted-foreground"
                                                    dir="auto"
                                                >
                                                    {work.text}
                                                </p>
                                            )}
                                            {work.url && (
                                                <a
                                                    href={work.url}
                                                    target="_blank"
                                                    rel="noreferrer nofollow ugc"
                                                    className="inline-flex items-center gap-1 text-primary hover:underline"
                                                >
                                                    <ExternalLink className="size-3.5" />
                                                    {t('market.openWorkLink')}
                                                </a>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </Panel>
                        )}
                        <Panel title={t('market.reviews')}>
                            {reviews.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('market.noReviews')}
                                </p>
                            ) : (
                                <ul className="grid gap-4 text-sm">
                                    {reviews.map((review) => (
                                        <li
                                            key={review.id}
                                            className="grid gap-1 border-b pb-4 last:border-0 last:pb-0"
                                        >
                                            <p className="flex flex-wrap items-center gap-2">
                                                <bdi className="font-medium">
                                                    {review.from}
                                                </bdi>
                                                <Stars rating={review.rating} />
                                                <span className="ms-auto text-xs text-muted-foreground">
                                                    {date(review.created_at)}
                                                </span>
                                            </p>
                                            {review.body && (
                                                <p
                                                    className="whitespace-pre-line"
                                                    dir="auto"
                                                >
                                                    {review.body}
                                                </p>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Panel>
                    </div>
                    <div className="grid gap-5">
                        {person.skills.length > 0 && (
                            <Panel title={t('market.skills')}>
                                <Skills of={person.skills} />
                            </Panel>
                        )}
                        {auth.user && !own && (
                            <div>
                                <ReportButton
                                    subject="profile"
                                    id={person.id}
                                />
                            </div>
                        )}
                    </div>
                </div>
            </MarketFrame>
        </>
    );
}
