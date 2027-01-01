import { Head, Link, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Field, Panel, useErpFormat } from '@/components/erp/bits';
import { KEEP } from '@/components/erp/dialogs';
import {
    Budget,
    Face,
    OfferPill,
    ReportButton,
    ReputationLine,
    Skills,
} from '@/components/market/bits';
import { MarketFrame } from '@/components/market/frame';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { login, register } from '@/routes';
import { profile } from '@/routes/freelance';
import { show as showOffer, store } from '@/routes/freelance/offers';
import type { MarketOfferStatus, MarketProject } from '@/types';

type Mine = {
    id: number;
    amount: string;
    days: number;
    message: string;
    status: MarketOfferStatus;
};

/** One project, and the offer a freelancer sends on it. */
export default function FreelanceProject({
    project,
    mine,
    blocked,
}: {
    project: MarketProject;
    mine: Mine | null;
    blocked: 'sign_in' | 'closed' | 'member' | 'profile' | 'answered' | null;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const facts = [
        [
            t('market.budget'),
            <Budget
                key="budget"
                min={project.budget_min}
                max={project.budget_max}
                currency={project.currency}
            />,
        ],
        [t('market.fields.days'), project.days],
        [t('market.specialty'), t(`market.specialties.${project.specialty}`)],
        [t('market.fields.closesOn'), date(project.closes_on)],
        [t('market.offers'), project.offers],
    ] as const;

    return (
        <>
            <Head title={project.title} />
            <MarketFrame>
                <h1 className="text-2xl font-semibold text-balance" dir="auto">
                    {project.title}
                </h1>
                <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <div className="grid min-w-0 gap-5">
                        <Panel>
                            <div className="grid gap-4">
                                <p
                                    className="leading-relaxed whitespace-pre-line"
                                    dir="auto"
                                >
                                    {project.description}
                                </p>
                                <Skills of={project.skills} />
                                {blocked !== 'sign_in' && (
                                    <div className="-ms-2">
                                        <ReportButton
                                            subject="project"
                                            id={project.id}
                                        />
                                    </div>
                                )}
                            </div>
                        </Panel>
                        {mine && mine.status !== 'withdrawn' && (
                            <Panel
                                title={t('market.yourOffer')}
                                action={<OfferPill status={mine.status} />}
                            >
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={showOffer({ offer: mine.id })}>
                                        {t('market.openOffer')}
                                    </Link>
                                </Button>
                            </Panel>
                        )}
                        {blocked === null ? (
                            <OfferForm project={project} mine={mine} />
                        ) : (
                            blocked !== 'answered' && (
                                <Panel title={t('market.sendOffer')}>
                                    <div className="grid gap-3 text-sm">
                                        <p className="text-muted-foreground">
                                            {t(`market.blocked.${blocked}`)}
                                        </p>
                                        {blocked === 'sign_in' && (
                                            <div className="flex gap-2">
                                                <Button asChild>
                                                    <Link href={register()}>
                                                        {t('landing.start')}
                                                    </Link>
                                                </Button>
                                                <Button
                                                    variant="outline"
                                                    asChild
                                                >
                                                    <Link href={login()}>
                                                        {t('common.logIn')}
                                                    </Link>
                                                </Button>
                                            </div>
                                        )}
                                        {blocked === 'profile' && (
                                            <div>
                                                <Button asChild>
                                                    <Link href={profile()}>
                                                        {t('market.makePage')}
                                                    </Link>
                                                </Button>
                                            </div>
                                        )}
                                    </div>
                                </Panel>
                            )
                        )}
                    </div>
                    <div className="grid gap-5">
                        <Panel>
                            <dl className="grid gap-3 text-sm">
                                {facts.map(([label, value]) => (
                                    <div
                                        key={label}
                                        className="flex items-baseline justify-between gap-3"
                                    >
                                        <dt className="shrink-0 text-muted-foreground">
                                            {label}
                                        </dt>
                                        <dd className="text-end font-medium">
                                            {value}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </Panel>
                        <Panel title={t('market.company')}>
                            <div className="flex items-start gap-3">
                                <Face
                                    name={project.company.name}
                                    url={project.company.logo_url}
                                    className="rounded-lg"
                                />
                                <div className="min-w-0">
                                    <p className="font-medium" dir="auto">
                                        {project.company.name}
                                    </p>
                                    <ReputationLine of={project.company} />
                                </div>
                            </div>
                        </Panel>
                    </div>
                </div>
            </MarketFrame>
        </>
    );
}

function OfferForm({
    project,
    mine,
}: {
    project: MarketProject;
    mine: Mine | null;
}) {
    const { t } = useTranslation();
    const form = useForm({
        amount: mine ? String(Number(mine.amount)) : '',
        days: String(mine?.days ?? project.days),
        message: mine?.message ?? '',
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const sent = mine?.status === 'sent';

    return (
        <Panel title={t(sent ? 'market.editOffer' : 'market.sendOffer')}>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(store.url({ project: project.id }), KEEP);
                }}
            >
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        id="offer-amount"
                        label={t('market.priceIn', {
                            currency: project.currency,
                        })}
                        error={errors.amount}
                    >
                        <Input
                            id="offer-amount"
                            type="number"
                            min={1}
                            step="0.01"
                            required
                            value={form.data.amount}
                            onChange={(e) =>
                                form.setData('amount', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id="offer-days"
                        label={t('market.fields.days')}
                        error={errors.days}
                    >
                        <Input
                            id="offer-days"
                            type="number"
                            min={1}
                            max={365}
                            required
                            value={form.data.days}
                            onChange={(e) =>
                                form.setData('days', e.target.value)
                            }
                        />
                    </Field>
                </div>
                <Field
                    id="offer-message"
                    label={t('market.offerMessage')}
                    hint={t('market.offerMessageHint')}
                    error={errors.message ?? errors.offer}
                >
                    <Textarea
                        id="offer-message"
                        required
                        rows={6}
                        minLength={20}
                        maxLength={5000}
                        value={form.data.message}
                        onChange={(e) =>
                            form.setData('message', e.target.value)
                        }
                    />
                </Field>
                <div>
                    <Button type="submit" disabled={form.processing}>
                        {t(sent ? 'common.save' : 'market.sendOffer')}
                    </Button>
                </div>
            </form>
        </Panel>
    );
}
