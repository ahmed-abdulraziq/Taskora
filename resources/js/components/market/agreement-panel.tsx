import { Link, router, useForm } from '@inertiajs/react';
import {
    Check,
    CircleDashed,
    FolderOpen,
    PackageCheck,
    Paperclip,
    Pencil,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Field, Money, Panel, useErpFormat } from '@/components/erp/bits';
import { ACT, FormDialog, KEEP } from '@/components/erp/dialogs';
import { AgreementPill, StarPicker, Stars } from '@/components/market/bits';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { formatBytes } from '@/lib/files';
import type {
    MarketAgreement,
    MarketFile,
    MarketSide,
    OfferPageProps,
} from '@/types';

/** Where each side's buttons go: each has its own routes. */
export type OfferUrls = {
    message: string;
    cancel: string;
    payment: string;
    review: string;
    file: (kind: 'messages' | 'deliveries', id: number) => string;
    /** The company's. */
    propose?: string;
    respond?: string;
    decline?: string;
    /** The freelancer's. */
    accept?: string;
    deliver?: string;
    withdraw?: string;
};

export function FileLink({ file, href }: { file: MarketFile; href: string }) {
    return (
        <a
            href={href}
            target="_blank"
            rel="noreferrer"
            className="inline-flex max-w-full items-center gap-1.5 rounded-lg border bg-background px-2.5 py-1.5 text-xs text-foreground hover:bg-muted"
        >
            <Paperclip className="size-3.5 shrink-0" />
            <bdi className="truncate">{file.name}</bdi>
            <bdi dir="ltr" className="shrink-0 text-muted-foreground">
                {formatBytes(file.size)}
            </bdi>
        </a>
    );
}

/**
 * What the two sides agreed on, and the one thing that comes next for
 * whoever is looking.
 */
export function AgreementPanel({
    side,
    agreement,
    page,
    urls,
}: {
    side: MarketSide;
    agreement: MarketAgreement;
    page: OfferPageProps;
    urls: OfferUrls;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [open, setOpen] = useState<
        'terms' | 'cancel' | 'deliver' | 'changes' | null
    >(null);
    const mine = side === 'freelancer';
    const { status } = agreement;
    const running = status === 'active' || status === 'delivered';
    const who = mine ? page.project.company.name : page.offer.freelancer.name;

    return (
        <>
            <Panel
                title={t('market.agreement')}
                action={<AgreementPill status={status} />}
            >
                <div className="grid gap-4 text-sm">
                    <p className="text-muted-foreground">
                        {status === 'cancelled'
                            ? t('market.next.cancelled', {
                                  who:
                                      agreement.cancelled_side === side
                                          ? t('market.you')
                                          : who,
                              })
                            : t(`market.next.${side}.${status}`, { who })}
                    </p>
                    {agreement.cancel_reason && (
                        <p
                            className="rounded-lg bg-muted p-3 whitespace-pre-line"
                            dir="auto"
                        >
                            {agreement.cancel_reason}
                        </p>
                    )}
                    <dl className="grid grid-cols-2 gap-3">
                        <div>
                            <dt className="text-xs text-muted-foreground">
                                {t('market.price')}
                            </dt>
                            <dd className="text-base font-semibold">
                                <Money
                                    amount={agreement.amount}
                                    currency={agreement.currency}
                                />
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-muted-foreground">
                                {t('market.dueOn')}
                            </dt>
                            <dd className="text-base font-semibold">
                                {date(agreement.due_on)}
                            </dd>
                        </div>
                        <div className="col-span-2">
                            <dt className="text-xs text-muted-foreground">
                                {t('market.deliverables')}
                            </dt>
                            <dd className="whitespace-pre-line" dir="auto">
                                {agreement.deliverables}
                            </dd>
                        </div>
                    </dl>
                    <div className="flex flex-wrap gap-2">
                        {running && agreement.project?.url && (
                            <Button
                                asChild
                                variant={mine ? 'default' : 'outline'}
                            >
                                <Link href={agreement.project.url}>
                                    <FolderOpen />
                                    {t('market.openWork')}
                                </Link>
                            </Button>
                        )}
                        {mine && status === 'proposed' && urls.accept && (
                            <Button
                                onClick={() =>
                                    router.post(
                                        urls.accept ?? '',
                                        { revision: agreement.revision },
                                        ACT,
                                    )
                                }
                            >
                                <Check />
                                {t('market.agree')}
                            </Button>
                        )}
                        {mine && status === 'active' && (
                            <Button
                                variant="outline"
                                onClick={() => setOpen('deliver')}
                            >
                                <PackageCheck />
                                {t('market.deliver')}
                            </Button>
                        )}
                        {!mine && status === 'proposed' && (
                            <Button
                                variant="outline"
                                onClick={() => setOpen('terms')}
                            >
                                <Pencil />
                                {t('market.editTerms')}
                            </Button>
                        )}
                        {!mine && status === 'delivered' && urls.respond && (
                            <>
                                <Button
                                    onClick={() => {
                                        if (
                                            window.confirm(
                                                t('market.confirmAccept'),
                                            )
                                        ) {
                                            router.post(
                                                urls.respond ?? '',
                                                { accepted: true },
                                                ACT,
                                            );
                                        }
                                    }}
                                >
                                    <Check />
                                    {t('market.acceptWork')}
                                </Button>
                                <Button
                                    variant="outline"
                                    onClick={() => setOpen('changes')}
                                >
                                    {t('market.askChanges')}
                                </Button>
                            </>
                        )}
                        {(running || status === 'proposed') && (
                            <Button
                                variant="ghost"
                                className="text-destructive"
                                onClick={() => setOpen('cancel')}
                            >
                                {t(
                                    mine && status === 'proposed'
                                        ? 'market.refuse'
                                        : 'market.cancelAgreement',
                                )}
                            </Button>
                        )}
                    </div>
                </div>
            </Panel>

            {agreement.deliveries.length > 0 && (
                <Panel title={t('market.deliveries')}>
                    <ul className="grid gap-4 text-sm">
                        {agreement.deliveries.map((delivery) => (
                            <li
                                key={delivery.id}
                                className="grid gap-2 border-b pb-4 last:border-0 last:pb-0"
                            >
                                <p className="text-xs text-muted-foreground">
                                    {date(delivery.created_at)}
                                </p>
                                <p className="whitespace-pre-line" dir="auto">
                                    {delivery.note}
                                </p>
                                {delivery.file && (
                                    <div>
                                        <FileLink
                                            file={delivery.file}
                                            href={urls.file(
                                                'deliveries',
                                                delivery.id,
                                            )}
                                        />
                                    </div>
                                )}
                                {delivery.response && (
                                    <div className="rounded-lg bg-muted p-3">
                                        <p className="font-medium">
                                            {t(
                                                `market.responses.${delivery.response}`,
                                            )}
                                        </p>
                                        {delivery.response_note && (
                                            <p
                                                className="whitespace-pre-line"
                                                dir="auto"
                                            >
                                                {delivery.response_note}
                                            </p>
                                        )}
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}

            {(running || status === 'completed') && (
                <Payment side={side} agreement={agreement} url={urls.payment} />
            )}

            {status === 'completed' && (
                <Reviews agreement={agreement} who={who} url={urls.review} />
            )}

            {open === 'terms' && urls.propose && (
                <AgreementDialog
                    page={page}
                    url={urls.propose}
                    onClose={() => setOpen(null)}
                />
            )}
            {open === 'cancel' && (
                <WordsDialog
                    url={urls.cancel}
                    field="reason"
                    title={t(
                        mine && status === 'proposed'
                            ? 'market.refuse'
                            : 'market.cancelAgreement',
                    )}
                    description={t(
                        status === 'proposed'
                            ? 'market.refuseText'
                            : 'market.cancelText',
                    )}
                    label={t('market.cancelReason')}
                    submitLabel={t('market.confirm')}
                    destructive
                    onClose={() => setOpen(null)}
                />
            )}
            {open === 'deliver' && urls.deliver && (
                <WordsDialog
                    url={urls.deliver}
                    field="note"
                    title={t('market.deliver')}
                    description={t('market.deliverText')}
                    label={t('market.deliverNote')}
                    submitLabel={t('market.deliver')}
                    maxFileMb={page.max_file_mb}
                    onClose={() => setOpen(null)}
                />
            )}
            {open === 'changes' && urls.respond && (
                <WordsDialog
                    url={urls.respond}
                    field="note"
                    extra={{ accepted: false }}
                    title={t('market.askChanges')}
                    description={t('market.changesText')}
                    label={t('market.changesNote')}
                    submitLabel={t('market.send')}
                    onClose={() => setOpen(null)}
                />
            )}
        </>
    );
}

/** Each side says the money moved; Taskora never touches it. */
function Payment({
    side,
    agreement,
    url,
}: {
    side: MarketSide;
    agreement: MarketAgreement;
    url: string;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const done = side === 'company' ? agreement.paid_at : agreement.received_at;
    const lines = [
        [
            agreement.paid_at,
            t('market.companyPaid'),
            t('market.companyNotPaid'),
        ],
        [
            agreement.received_at,
            t('market.freelancerReceived'),
            t('market.freelancerNotReceived'),
        ],
    ] as const;

    return (
        <Panel title={t('market.payment')}>
            <div className="grid gap-3 text-sm">
                <p className="text-xs text-muted-foreground">
                    {t('market.paymentText')}
                </p>
                <ul className="grid gap-2">
                    {lines.map(([at, yes, no]) => (
                        <li key={yes} className="flex items-center gap-2">
                            {at ? (
                                <Check className="size-4 shrink-0 text-emerald-600" />
                            ) : (
                                <CircleDashed className="size-4 shrink-0 text-muted-foreground" />
                            )}
                            <span className="me-auto">{at ? yes : no}</span>
                            {at && (
                                <span className="text-xs text-muted-foreground">
                                    {date(at)}
                                </span>
                            )}
                        </li>
                    ))}
                </ul>
                {agreement.has_expense && (
                    <p className="text-xs text-muted-foreground">
                        {t('market.expenseAdded')}
                    </p>
                )}
                {!done && (
                    <div>
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => {
                                if (
                                    window.confirm(
                                        t(`market.confirmPayment.${side}`),
                                    )
                                ) {
                                    router.post(url, {}, ACT);
                                }
                            }}
                        >
                            {t(`market.confirmPaymentButton.${side}`)}
                        </Button>
                    </div>
                )}
            </div>
        </Panel>
    );
}

function Reviews({
    agreement,
    who,
    url,
}: {
    agreement: MarketAgreement;
    who: string;
    url: string;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const form = useForm({ rating: 0, body: '' });

    if (agreement.reviews.length === 0 && !agreement.can_review) {
        return null;
    }

    return (
        <Panel title={t('market.reviews')}>
            <div className="grid gap-4 text-sm">
                {agreement.reviews.map((review) => (
                    <div key={String(review.mine)} className="grid gap-1">
                        <p className="flex items-center gap-2 font-medium">
                            <bdi className="me-auto">
                                {review.mine
                                    ? t('market.yourReview')
                                    : t('market.reviewFrom', { who })}
                            </bdi>
                            <Stars rating={review.rating} />
                        </p>
                        {review.body && (
                            <p className="whitespace-pre-line" dir="auto">
                                {review.body}
                            </p>
                        )}
                        {!review.shown && (
                            <p className="text-xs text-muted-foreground">
                                {t('market.reviewWaits', {
                                    date: date(agreement.review_until),
                                })}
                            </p>
                        )}
                    </div>
                ))}
                {agreement.can_review && (
                    <form
                        className="grid gap-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(url, KEEP);
                        }}
                    >
                        <p className="text-muted-foreground">
                            {t('market.reviewText', {
                                who,
                                date: date(agreement.review_until),
                            })}
                        </p>
                        <StarPicker
                            value={form.data.rating}
                            onChange={(rating) =>
                                form.setData('rating', rating)
                            }
                        />
                        <Field
                            id="review-body"
                            label={t('market.reviewBody')}
                            error={form.errors.rating ?? form.errors.body}
                        >
                            <Textarea
                                id="review-body"
                                rows={3}
                                maxLength={2000}
                                value={form.data.body}
                                onChange={(e) =>
                                    form.setData('body', e.target.value)
                                }
                            />
                        </Field>
                        <div>
                            <Button
                                size="sm"
                                type="submit"
                                disabled={
                                    form.processing || form.data.rating === 0
                                }
                            >
                                {t('market.sendReview')}
                            </Button>
                        </div>
                    </form>
                )}
            </div>
        </Panel>
    );
}

/** The terms: picks the offer, or changes them before they're agreed. */
export function AgreementDialog({
    page,
    url,
    onClose,
}: {
    page: OfferPageProps;
    url: string;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const { agreement, offer, project } = page;
    const due = new Date();
    due.setDate(due.getDate() + offer.days);
    const form = useForm({
        amount: String(Number(agreement?.amount ?? offer.amount)),
        deliverables: agreement?.deliverables ?? '',
        due_on: agreement?.due_on ?? due.toLocaleDateString('en-CA'),
        project_id: String(agreement?.project?.id ?? ''),
    });
    const errors = form.errors as Partial<Record<string, string>>;

    const submit = () => {
        form.transform((data) => ({
            ...data,
            project_id: data.project_id ? Number(data.project_id) : null,
        }));
        form.put(url, { ...KEEP, onSuccess: onClose });
    };

    return (
        <FormDialog
            open
            wide
            onClose={onClose}
            title={t('market.writeAgreement')}
            description={t('market.agreementText', {
                who: offer.freelancer.name,
            })}
            submitLabel={t('market.sendAgreement')}
            processing={form.processing}
            onSubmit={submit}
            error={errors.offer ?? errors.agreement ?? errors.name}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="ag-amount"
                    label={t('market.priceIn', { currency: project.currency })}
                    error={errors.amount}
                >
                    <Input
                        id="ag-amount"
                        type="number"
                        min={1}
                        step="0.01"
                        required
                        value={form.data.amount}
                        onChange={(e) => form.setData('amount', e.target.value)}
                    />
                </Field>
                <Field
                    id="ag-due"
                    label={t('market.dueOn')}
                    error={errors.due_on}
                >
                    <Input
                        id="ag-due"
                        type="date"
                        required
                        value={form.data.due_on}
                        onChange={(e) => form.setData('due_on', e.target.value)}
                    />
                </Field>
            </div>
            <Field
                id="ag-deliverables"
                label={t('market.deliverables')}
                hint={t('market.deliverablesHint')}
                error={errors.deliverables}
            >
                <Textarea
                    id="ag-deliverables"
                    required
                    rows={5}
                    maxLength={5000}
                    value={form.data.deliverables}
                    onChange={(e) =>
                        form.setData('deliverables', e.target.value)
                    }
                />
            </Field>
            <Field
                id="ag-project"
                label={t('market.workProject')}
                hint={t('market.workProjectHint')}
                error={errors.project_id}
            >
                <NativeSelect
                    id="ag-project"
                    value={form.data.project_id}
                    onChange={(e) => form.setData('project_id', e.target.value)}
                >
                    <option value="">{t('market.newWorkProject')}</option>
                    {page.work_projects.map((option) => (
                        <option key={option.id} value={option.id}>
                            {option.name}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
        </FormDialog>
    );
}

/** A few words, with a file when there's room for one. */
function WordsDialog({
    url,
    field,
    extra = {},
    title,
    description,
    label,
    submitLabel,
    destructive = false,
    maxFileMb,
    onClose,
}: {
    url: string;
    field: 'reason' | 'note';
    extra?: Record<string, boolean>;
    title: string;
    description: ReactNode;
    label: string;
    submitLabel: string;
    destructive?: boolean;
    maxFileMb?: number;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm<{ text: string; file: File | null }>({
        text: '',
        file: null,
    });
    const errors = form.errors as Partial<Record<string, string>>;

    const submit = () => {
        form.transform((data) => ({
            [field]: data.text,
            ...extra,
            ...(data.file ? { file: data.file } : {}),
        }));
        form.post(url, { ...KEEP, onSuccess: onClose });
    };

    return (
        <FormDialog
            open
            onClose={onClose}
            title={title}
            description={description}
            submitLabel={submitLabel}
            destructive={destructive}
            processing={form.processing}
            onSubmit={submit}
            error={errors.agreement}
        >
            <Field id="words" label={label} error={errors[field]}>
                <Textarea
                    id="words"
                    rows={4}
                    required
                    maxLength={field === 'reason' ? 1000 : 5000}
                    value={form.data.text}
                    onChange={(e) => form.setData('text', e.target.value)}
                />
            </Field>
            {maxFileMb && (
                <Field
                    id="words-file"
                    label={t('market.file')}
                    hint={t('market.fileHint', { n: maxFileMb })}
                    error={errors.file}
                >
                    <Input
                        id="words-file"
                        type="file"
                        onChange={(e) =>
                            form.setData('file', e.target.files?.[0] ?? null)
                        }
                    />
                </Field>
            )}
        </FormDialog>
    );
}
