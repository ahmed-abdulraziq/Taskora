import { router, useForm } from '@inertiajs/react';
import { BadgeCheck, Flag, Search, Star, X } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, KeyboardEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Field, Money, Pill } from '@/components/erp/bits';
import { FormDialog, KEEP } from '@/components/erp/dialogs';
import { NativeSelect } from '@/components/native-select';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import { report } from '@/routes/freelance';
import { SPECIALTIES } from '@/types';
import type {
    MarketAgreementStatus,
    MarketOfferStatus,
    Reputation,
} from '@/types';

const MAX_SKILLS = 15;
const STARS = [1, 2, 3, 4, 5];

/** A budget from one amount to another, or one amount. */
export function Budget({
    min,
    max,
    currency,
}: {
    min: string;
    max: string;
    currency: string;
}) {
    const { t } = useTranslation();

    return Number(min) === Number(max) ? (
        <Money amount={max} currency={currency} />
    ) : (
        <span>
            <Money amount={min} currency={currency} /> {t('market.to')}{' '}
            <Money amount={max} currency={currency} />
        </span>
    );
}

export function Stars({
    rating,
    className,
}: {
    rating: number;
    className?: string;
}) {
    const { t } = useTranslation();

    return (
        <span
            className={cn('inline-flex items-center gap-0.5', className)}
            role="img"
            aria-label={t('market.ratingOf', { n: rating })}
        >
            {STARS.map((n) => (
                <Star
                    key={n}
                    className={cn(
                        'size-4',
                        n <= Math.round(rating)
                            ? 'fill-amber-400 text-amber-400'
                            : 'text-muted-foreground/40',
                    )}
                />
            ))}
        </span>
    );
}

/** Picks a rating of 1 to 5. */
export function StarPicker({
    value,
    onChange,
}: {
    value: number;
    onChange: (value: number) => void;
}) {
    const { t } = useTranslation();

    return (
        <div className="flex gap-1">
            {STARS.map((n) => (
                <button
                    key={n}
                    type="button"
                    aria-pressed={value === n}
                    aria-label={t('market.ratingOf', { n })}
                    onClick={() => onChange(n)}
                    className="rounded-md p-1 hover:bg-muted"
                >
                    <Star
                        className={cn(
                            'size-6',
                            n <= value
                                ? 'fill-amber-400 text-amber-400'
                                : 'text-muted-foreground/50',
                        )}
                    />
                </button>
            ))}
        </div>
    );
}

/** The rating, how many gave it and how much work was finished. */
export function ReputationLine({ of }: { of: Reputation }) {
    const { t } = useTranslation();

    return (
        <span className="inline-flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground">
            {of.rating !== null ? (
                <span className="inline-flex items-center gap-1">
                    <Star className="size-4 fill-amber-400 text-amber-400" />
                    <span className="font-medium text-foreground tabular-nums">
                        {of.rating.toFixed(1)}
                    </span>
                    {t('market.reviewsCount', { n: of.reviews })}
                </span>
            ) : (
                t('market.noReviews')
            )}
            {of.done > 0 && (
                <span>{t('market.doneCount', { n: of.done })}</span>
            )}
        </span>
    );
}

export function VerifiedBadge() {
    const { t } = useTranslation();

    return (
        <span
            className="inline-flex shrink-0 items-center gap-1 text-xs font-medium text-emerald-700 dark:text-emerald-300"
            title={t('market.verifiedHint')}
        >
            <BadgeCheck className="size-4" />
            {t('market.verified')}
        </span>
    );
}

export function Skills({ of }: { of: string[] }) {
    if (of.length === 0) {
        return null;
    }

    return (
        <ul className="flex flex-wrap gap-1.5">
            {of.map((skill) => (
                <li
                    key={skill}
                    className="rounded-full bg-muted px-2.5 py-0.5 text-xs"
                    dir="auto"
                >
                    {skill}
                </li>
            ))}
        </ul>
    );
}

export function Face({
    name,
    url,
    className,
}: {
    name: string;
    url: string | null;
    className?: string;
}) {
    return (
        <Avatar className={cn('size-10', className)}>
            {url && <AvatarImage src={url} alt="" />}
            <AvatarFallback>{name.slice(0, 1)}</AvatarFallback>
        </Avatar>
    );
}

const AGREEMENT_TONES = {
    proposed: 'warn',
    active: 'info',
    delivered: 'warn',
    completed: 'good',
    cancelled: 'neutral',
} as const;
const OFFER_TONES = {
    sent: 'info',
    withdrawn: 'neutral',
    declined: 'neutral',
    accepted: 'good',
} as const;

export function AgreementPill({ status }: { status: MarketAgreementStatus }) {
    const { t } = useTranslation();

    return (
        <Pill tone={AGREEMENT_TONES[status]}>
            {t(`market.agreementStatus.${status}`)}
        </Pill>
    );
}

export function OfferPill({
    status,
    lost = false,
}: {
    status: MarketOfferStatus;
    lost?: boolean;
}) {
    const { t } = useTranslation();

    return (
        <Pill tone={lost ? 'neutral' : OFFER_TONES[status]}>
            {t(lost ? 'market.lost' : `market.offerStatus.${status}`)}
        </Pill>
    );
}

export function SpecialtyOptions() {
    const { t } = useTranslation();

    return SPECIALTIES.map((specialty) => (
        <option key={specialty} value={specialty}>
            {t(`market.specialties.${specialty}`)}
        </option>
    ));
}

/** Skills as tags: Enter or a comma adds one. */
export function SkillsInput({
    id,
    value,
    onChange,
}: {
    id: string;
    value: string[];
    onChange: (value: string[]) => void;
}) {
    const { t } = useTranslation();
    const [text, setText] = useState('');

    const add = () => {
        const fresh = text
            .split(/[,،]/)
            .map((skill) => skill.trim().slice(0, 40))
            .filter((skill) => skill !== '' && !value.includes(skill));
        setText('');

        if (fresh.length > 0) {
            onChange([...new Set([...value, ...fresh])].slice(0, MAX_SKILLS));
        }
    };

    const onKey = (event: KeyboardEvent) => {
        if (['Enter', ',', '،'].includes(event.key)) {
            event.preventDefault();
            add();
        }
    };

    return (
        <div className="grid gap-2">
            <Input
                id={id}
                value={text}
                disabled={value.length >= MAX_SKILLS}
                placeholder={t('market.skillsPlaceholder')}
                onChange={(e) => setText(e.target.value)}
                onKeyDown={onKey}
                onBlur={add}
            />
            {value.length > 0 && (
                <ul className="flex flex-wrap gap-1.5">
                    {value.map((skill) => (
                        <li
                            key={skill}
                            className="flex items-center gap-1 rounded-full bg-muted py-0.5 ps-2.5 pe-1 text-xs"
                        >
                            <bdi>{skill}</bdi>
                            <button
                                type="button"
                                className="rounded-full p-0.5 hover:bg-background"
                                aria-label={t('market.removeSkill', { skill })}
                                onClick={() =>
                                    onChange(value.filter((s) => s !== skill))
                                }
                            >
                                <X className="size-3" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

/** Words and a specialty, kept in the address. */
export function MarketSearch({
    url,
    filters,
    placeholder,
}: {
    url: string;
    filters: { q: string; specialty: string };
    placeholder: string;
}) {
    const { t } = useTranslation();
    const [q, setQ] = useState(filters.q);

    const go = (next: { q: string; specialty: string }) =>
        router.get(
            url,
            Object.fromEntries(Object.entries(next).filter(([, v]) => v)),
            { preserveState: true, preserveScroll: true },
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        go({ ...filters, q });
    };

    return (
        <form
            onSubmit={submit}
            role="search"
            className="flex flex-wrap items-center gap-2"
        >
            <Input
                type="search"
                value={q}
                onChange={(e) => setQ(e.target.value)}
                placeholder={placeholder}
                aria-label={placeholder}
                className="min-w-full flex-1 bg-background sm:min-w-40"
            />
            <NativeSelect
                value={filters.specialty}
                onChange={(e) => go({ q, specialty: e.target.value })}
                aria-label={t('market.specialty')}
                className="w-auto bg-background"
            >
                <option value="">{t('market.allSpecialties')}</option>
                <SpecialtyOptions />
            </NativeSelect>
            <Button type="submit" variant="outline">
                <Search />
                {t('market.search')}
            </Button>
        </form>
    );
}

const REASONS = ['scam', 'abuse', 'payment', 'quality', 'stolen', 'other'];

/** Tells the platform about a page or the other side of an offer. */
export function ReportButton({
    subject,
    id,
}: {
    subject: 'profile' | 'project' | 'offer';
    id: number;
}) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const form = useForm({ subject, id, reason: 'scam', body: '' });

    return (
        <>
            <Button
                type="button"
                size="sm"
                variant="ghost"
                className="text-muted-foreground"
                onClick={() => setOpen(true)}
            >
                <Flag />
                {t('market.report')}
            </Button>
            <FormDialog
                open={open}
                onClose={() => setOpen(false)}
                title={t('market.reportTitle')}
                description={t('market.reportText')}
                submitLabel={t('market.reportSend')}
                processing={form.processing}
                onSubmit={() =>
                    form.post(report.url(), {
                        ...KEEP,
                        onSuccess: () => {
                            form.reset('body');
                            setOpen(false);
                        },
                    })
                }
            >
                <Field
                    id="report-reason"
                    label={t('market.reportReason')}
                    error={form.errors.reason}
                >
                    <NativeSelect
                        id="report-reason"
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                    >
                        {REASONS.map((reason) => (
                            <option key={reason} value={reason}>
                                {t(`market.reasons.${reason}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="report-body"
                    label={t('market.reportBody')}
                    error={form.errors.body}
                >
                    <Textarea
                        id="report-body"
                        rows={4}
                        maxLength={2000}
                        value={form.data.body}
                        onChange={(e) => form.setData('body', e.target.value)}
                    />
                </Field>
            </FormDialog>
        </>
    );
}
