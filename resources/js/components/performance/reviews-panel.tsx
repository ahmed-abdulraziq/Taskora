import { Link, useForm } from '@inertiajs/react';
import { NotebookPen } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Field, Panel, Pill, useErpFormat } from '@/components/erp/bits';
import { FormDialog, KEEP } from '@/components/erp/dialogs';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { show, store } from '@/routes/reviews';
import type { ReviewSummary } from '@/types';

/** July 2026 to June 2027, or one month on its own. */
export function useReviewMonths() {
    const { t } = useTranslation();
    const { month } = useErpFormat();

    return ({ from, to }: { from: string; to: string }) =>
        from === to
            ? month(from)
            : t('reviews.months', { from: month(from), to: month(to) });
}

/** A draft, waiting for its person, or read by them. */
export function ReviewState({ review }: { review: ReviewSummary }) {
    const { t } = useTranslation();

    return !review.shared_at ? (
        <Pill tone="neutral">{t('reviews.draft')}</Pill>
    ) : review.acknowledged_at ? (
        <Pill tone="good">{t('reviews.read')}</Pill>
    ) : (
        <Pill tone="warn">{t('reviews.notRead')}</Pill>
    );
}

/** Someone's reviews, on their performance page. */
export function ReviewsPanel({
    userId,
    reviews,
    canReview,
}: {
    userId: number;
    reviews: ReviewSummary[];
    canReview: boolean;
}) {
    const { t } = useTranslation();
    const months = useReviewMonths();
    const [starting, setStarting] = useState(false);

    return (
        <Panel
            title={t('reviews.title')}
            action={
                canReview && (
                    <Button size="sm" onClick={() => setStarting(true)}>
                        <NotebookPen />
                        {t('reviews.new')}
                    </Button>
                )
            }
        >
            {reviews.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t(canReview ? 'reviews.emptyWrite' : 'reviews.empty')}
                </p>
            ) : (
                <ul className="divide-y">
                    {reviews.map((review) => (
                        <li key={review.id}>
                            <Link
                                href={show({ performanceReview: review.id })}
                                className="flex flex-wrap items-center gap-2 py-2.5 text-sm hover:underline"
                            >
                                <span className="font-medium">
                                    {months(review)}
                                </span>
                                <span className="me-auto text-muted-foreground">
                                    {t('reviews.by', { name: review.reviewer })}
                                </span>
                                <ReviewState review={review} />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
            {starting && (
                <StartDialog
                    userId={userId}
                    onClose={() => setStarting(false)}
                />
            )}
        </Panel>
    );
}

/** The year so far, or last year at the start of a new one. */
function usualMonths() {
    const now = new Date();
    const year = now.getFullYear();
    const month = now.getMonth() + 1;

    return month <= 3
        ? { from: `${year - 1}-01`, to: `${year - 1}-12` }
        : {
              from: `${year}-01`,
              to: `${year}-${String(month).padStart(2, '0')}`,
          };
}

function StartDialog({
    userId,
    onClose,
}: {
    userId: number;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm(usualMonths());
    const { data, setData, errors } = form;

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('reviews.new')}
            description={t('reviews.newHint')}
            submitLabel={t('reviews.start')}
            processing={form.processing}
            onSubmit={() => form.post(store.url({ user: userId }), KEEP)}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="rv-from"
                    label={t('reviews.fields.from')}
                    error={errors.from}
                >
                    <Input
                        id="rv-from"
                        type="month"
                        required
                        value={data.from}
                        onChange={(e) => setData('from', e.target.value)}
                    />
                </Field>
                <Field
                    id="rv-to"
                    label={t('reviews.fields.to')}
                    error={errors.to}
                >
                    <Input
                        id="rv-to"
                        type="month"
                        required
                        value={data.to}
                        onChange={(e) => setData('to', e.target.value)}
                    />
                </Field>
            </div>
        </FormDialog>
    );
}
