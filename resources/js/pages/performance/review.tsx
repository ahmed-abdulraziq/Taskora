import { Head, router, setLayoutProps, useForm } from '@inertiajs/react';
import { Check, Send, Trash2, Undo2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import {
    ErpPage,
    Facts,
    Field,
    Panel,
    Pill,
    useErpFormat,
} from '@/components/erp/bits';
import { ACT, confirmDelete, KEEP } from '@/components/erp/dialogs';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import {
    ReviewState,
    useReviewMonths,
} from '@/components/performance/reviews-panel';
import { PerformanceStats } from '@/components/performance/stats';
import { TrendChart } from '@/components/performance/trend-chart';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { useLocale } from '@/hooks/use-locale';
import { formatDay } from '@/lib/calendar';
import { show as performance } from '@/routes/performance';
import {
    acknowledge,
    destroy,
    share,
    show,
    takeBack,
    update,
} from '@/routes/reviews';
import type { PerformanceReview, ReviewLevel } from '@/types';

const LEVELS: ReviewLevel[] = ['exceeds', 'meets', 'partly', 'below'];
const TONES = {
    exceeds: 'good',
    meets: 'info',
    partly: 'warn',
    below: 'bad',
} as const;
const WORDS = ['strengths', 'improve', 'goals'] as const;

/** One review: the numbers of its months, next to what was written. */
export default function Review({ review }: { review: PerformanceReview }) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { date } = useErpFormat();
    const months = useReviewMonths();
    const latin = locale === 'ar' ? 'ar-EG-u-nu-latn' : locale;
    const title = t('reviews.of', { name: review.person.name });
    const numbers = review.numbers;

    setLayoutProps({
        breadcrumbs: [
            {
                title: t('performance.title'),
                href: performance({ user: review.person.id }),
            },
            { title, href: show({ performanceReview: review.id }) },
        ],
    });

    return (
        <>
            <Head title={title} />
            <ErpPage
                title={title}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        <span>
                            <Facts
                                of={[
                                    months(review),
                                    t('reviews.by', { name: review.reviewer }),
                                    review.shared_at &&
                                        date(review.shared_at.slice(0, 10)),
                                ]}
                            />
                        </span>
                        <ReviewState review={review} />
                    </span>
                }
                actions={
                    <>
                        {review.can.take_back && (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        takeBack.url({
                                            performanceReview: review.id,
                                        }),
                                        {},
                                        ACT,
                                    )
                                }
                            >
                                <Undo2 />
                                {t('reviews.takeBack')}
                            </Button>
                        )}
                        {review.can.write && (
                            <Button
                                variant="ghost"
                                className="text-destructive"
                                onClick={() =>
                                    confirmDelete(
                                        t('reviews.confirmDelete'),
                                        destroy.url({
                                            performanceReview: review.id,
                                        }),
                                    )
                                }
                            >
                                <Trash2 />
                                {t('reviews.delete')}
                            </Button>
                        )}
                    </>
                }
            >
                {numbers && (
                    <>
                        <PerformanceStats now={numbers.total} />
                        <p className="text-xs text-muted-foreground">
                            {t('performance.workDays', {
                                n: numbers.total.work_days,
                            })}
                            {numbers.total.leave_days > 0 &&
                                ` · ${t('performance.leaveDays', { n: numbers.total.leave_days })}`}
                            {' · '}
                            {t(
                                review.shared_at
                                    ? 'reviews.numbersKept'
                                    : 'reviews.numbersNow',
                            )}
                        </p>
                        {numbers.periods.length > 1 &&
                            numbers.total.done > 0 && (
                                <Panel title={t('performance.trend')}>
                                    <TrendChart
                                        label={t('performance.trend')}
                                        bars={numbers.periods.map((period) => ({
                                            key: period.start,
                                            label: formatDay(
                                                period.start,
                                                latin,
                                                {
                                                    month: 'short',
                                                },
                                            ),
                                            value: period.done,
                                            title: t('performance.bar', {
                                                period: formatDay(
                                                    period.start,
                                                    latin,
                                                    {
                                                        month: 'long',
                                                        year: 'numeric',
                                                    },
                                                ),
                                                done: period.done,
                                                points: period.points,
                                                days: period.work_days,
                                            }),
                                        }))}
                                    />
                                </Panel>
                            )}
                    </>
                )}
                {review.can.write ? (
                    <Write review={review} />
                ) : (
                    <Panel className="grid gap-5 md:p-6">
                        {review.level && (
                            <div>
                                <Pill tone={TONES[review.level]}>
                                    {t(`reviews.levels.${review.level}`)}
                                </Pill>
                            </div>
                        )}
                        {WORDS.filter((word) => review[word]).map((word) => (
                            <section key={word} className="grid gap-1">
                                <h2 className="font-semibold">
                                    {t(`reviews.fields.${word}`)}
                                </h2>
                                <p
                                    className="leading-relaxed whitespace-pre-wrap"
                                    dir="auto"
                                >
                                    {review[word]}
                                </p>
                            </section>
                        ))}
                    </Panel>
                )}
                {review.can.acknowledge && <Answer review={review} />}
                {review.acknowledged_at && (
                    <Panel
                        title={t('reviews.answerOf', {
                            name: review.person.name,
                            date: date(review.acknowledged_at.slice(0, 10)),
                        })}
                    >
                        <p
                            className="leading-relaxed whitespace-pre-wrap"
                            dir="auto"
                        >
                            {review.reply ?? t('reviews.noReply')}
                        </p>
                    </Panel>
                )}
            </ErpPage>
        </>
    );
}

function Write({ review }: { review: PerformanceReview }) {
    const { t } = useTranslation();
    const form = useForm({
        level: review.level ?? '',
        strengths: review.strengths ?? '',
        improve: review.improve ?? '',
        goals: review.goals ?? '',
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const at = { performanceReview: review.id };

    return (
        <form
            className="grid gap-5 rounded-2xl border bg-card p-4 md:p-6"
            onSubmit={(e) => {
                e.preventDefault();
                form.put(update.url(at), KEEP);
            }}
        >
            {WORDS.map((word) => (
                <Field
                    key={word}
                    id={`rv-${word}`}
                    label={t(`reviews.fields.${word}`)}
                    hint={t(`reviews.hints.${word}`)}
                    error={errors[word]}
                >
                    <Textarea
                        id={`rv-${word}`}
                        className="min-h-28"
                        maxLength={5000}
                        dir="auto"
                        value={form.data[word]}
                        onChange={(e) => form.setData(word, e.target.value)}
                    />
                </Field>
            ))}
            <Field
                id="rv-level"
                label={t('reviews.fields.level')}
                hint={t('reviews.hints.level')}
                error={errors.level}
            >
                <NativeSelect
                    id="rv-level"
                    className="sm:max-w-72"
                    value={form.data.level}
                    onChange={(e) =>
                        form.setData(
                            'level',
                            e.target.value as ReviewLevel | '',
                        )
                    }
                >
                    <option value="">{t('reviews.noLevel')}</option>
                    {LEVELS.map((level) => (
                        <option key={level} value={level}>
                            {t(`reviews.levels.${level}`)}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <InputError message={errors.review} />
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    disabled={form.processing}
                    onClick={() => {
                        if (
                            window.confirm(
                                t('reviews.confirmShare', {
                                    name: review.person.name,
                                }),
                            )
                        ) {
                            form.post(share.url(at), KEEP);
                        }
                    }}
                >
                    <Send />
                    {t('reviews.share', { name: review.person.name })}
                </Button>
                <Button
                    type="submit"
                    variant="outline"
                    disabled={form.processing}
                >
                    {t('reviews.saveDraft')}
                </Button>
                <p className="text-xs text-muted-foreground">
                    {t('reviews.draftHint')}
                </p>
            </div>
        </form>
    );
}

/** Its person read it, and can say what they think. */
function Answer({ review }: { review: PerformanceReview }) {
    const { t } = useTranslation();
    const form = useForm({ reply: '' });

    return (
        <form
            className="grid gap-4 rounded-2xl border bg-card p-4 md:p-6"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(
                    acknowledge.url({ performanceReview: review.id }),
                    ACT,
                );
            }}
        >
            <Field
                id="rv-reply"
                label={t('reviews.fields.reply')}
                hint={t('reviews.hints.reply')}
                error={form.errors.reply}
            >
                <Textarea
                    id="rv-reply"
                    className="min-h-24"
                    maxLength={5000}
                    dir="auto"
                    value={form.data.reply}
                    onChange={(e) => form.setData('reply', e.target.value)}
                />
            </Field>
            <div>
                <Button type="submit" disabled={form.processing}>
                    <Check />
                    {t('reviews.acknowledge')}
                </Button>
            </div>
        </form>
    );
}
