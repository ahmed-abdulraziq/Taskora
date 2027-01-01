import { Head, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Empty, Facts, Pager, Pill } from '@/components/erp/bits';
import {
    Face,
    MarketSearch,
    ReputationLine,
    Skills,
    VerifiedBadge,
} from '@/components/market/bits';
import { MarketFrame } from '@/components/market/frame';
import { index, show } from '@/routes/freelance/people';
import type { Freelancer, Paginated } from '@/types';

/** The people who offer their work. */
export default function FreelancePeople({
    people,
    filters,
}: {
    people: Paginated<Freelancer>;
    filters: { q: string; specialty: string };
}) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('market.people')} />
            <MarketFrame>
                <div className="grid gap-1">
                    <h1 className="text-2xl font-semibold">
                        {t('market.people')}
                    </h1>
                    <p className="text-muted-foreground">
                        {t('market.peopleText')}
                    </p>
                </div>
                <MarketSearch
                    url={index.url()}
                    filters={filters}
                    placeholder={t('market.searchPeople')}
                />
                {people.data.length === 0 ? (
                    <Empty title={t('market.noPeople')} />
                ) : (
                    <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {people.data.map((person) => (
                            <li
                                key={person.id}
                                className="relative grid content-start gap-3 rounded-2xl border bg-card p-4 hover:border-primary"
                            >
                                <div className="flex items-start gap-3">
                                    <Face
                                        name={person.name}
                                        url={person.avatar_url}
                                    />
                                    <div className="me-auto min-w-0">
                                        <p className="flex flex-wrap items-center gap-x-2 font-semibold">
                                            <Link
                                                href={show({
                                                    slug: person.slug,
                                                })}
                                                className="after:absolute after:inset-0"
                                                dir="auto"
                                            >
                                                {person.name}
                                            </Link>
                                            {person.verified && (
                                                <VerifiedBadge />
                                            )}
                                        </p>
                                        <p
                                            className="text-sm text-muted-foreground"
                                            dir="auto"
                                        >
                                            {person.headline}
                                        </p>
                                    </div>
                                </div>
                                <ReputationLine of={person} />
                                <Skills of={person.skills.slice(0, 5)} />
                                <div className="flex items-center gap-2 text-xs text-muted-foreground">
                                    <span className="me-auto">
                                        <Facts
                                            of={[
                                                t(
                                                    `market.specialties.${person.specialty}`,
                                                ),
                                                person.city,
                                            ]}
                                        />
                                    </span>
                                    {person.available && (
                                        <Pill tone="good">
                                            {t('market.available')}
                                        </Pill>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                <Pager page={people} />
            </MarketFrame>
        </>
    );
}
