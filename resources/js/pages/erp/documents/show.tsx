import {
    Head,
    Link,
    router,
    setLayoutProps,
    useForm,
    usePage,
} from '@inertiajs/react';
import {
    Ban,
    Copy,
    Download,
    FileCheck,
    Link2,
    Mail,
    Pencil,
    Plus,
    Send,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import {
    ErpPage,
    Facts,
    Field,
    Money,
    Panel,
    StatePill,
    useErpFormat,
} from '@/components/erp/bits';
import { documentCrumbs } from '@/components/erp/crumbs';
import {
    confirmDelete,
    FormDialog,
    KEEP,
    ReasonDialog,
} from '@/components/erp/dialogs';
import { Paper } from '@/components/erp/paper';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { isoDay } from '@/lib/erp';
import {
    copy,
    destroy,
    edit,
    issue,
    pdf,
    send,
    show,
    voidMethod as voidDocument,
} from '@/routes/erp/documents';
import {
    destroy as destroyPayment,
    store as storePayment,
} from '@/routes/erp/documents/payments';
import type { ErpDocument, PaymentMethod } from '@/types';

type OpenDialog = 'issue' | 'send' | 'void' | 'payment' | null;

const METHODS: PaymentMethod[] = [
    'transfer',
    'cash',
    'card',
    'cheque',
    'other',
];

/** A quote or a statement, what happened to it, and what can happen next. */
export default function ShowDocument({ document }: { document: ErpDocument }) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const errors = usePage().props.errors as Partial<Record<string, string>>;
    const [dialog, setDialog] = useState<OpenDialog>(null);
    const close = () => setDialog(null);
    const { type, status, id } = document;
    const statement = type === 'statement';
    const draft = status === 'draft';
    const live = !draft && status !== 'void';
    const paid = Number(document.paid_total) > 0;
    const heading = `${t(`erp.types.${type}`)} ${document.number ?? t('erp.document.noNumber')}`;

    setLayoutProps({
        breadcrumbs: documentCrumbs(type, {
            title: document.number ?? t('erp.states.draft'),
            href: show({ document: id }),
        }),
    });

    const makeCopy = (as?: 'quote' | 'statement') =>
        router.post(copy.url({ document: id }), as ? { type: as } : {});

    const copyLink = async () => {
        if (document.client_link) {
            await navigator.clipboard.writeText(document.client_link);
            toast.success(t('erp.document.linkCopied'));
        }
    };

    const history = [
        document.created_by && {
            label: t('erp.history.created', { name: document.created_by.name }),
            on: null,
        },
        document.issued_at && {
            label: t('erp.history.issued'),
            on: document.issued_at,
        },
        document.viewed_at && {
            label: t('erp.history.viewed'),
            on: document.viewed_at,
        },
        document.responded_at && {
            label: t(
                status === 'rejected'
                    ? 'erp.history.rejected'
                    : 'erp.history.accepted',
                { name: document.response_name },
            ),
            on: document.responded_at,
            note: document.response_note,
        },
        document.voided_at && {
            label: t('erp.history.voided'),
            on: document.voided_at,
            note: document.void_reason,
        },
    ].filter((event) => !!event);

    return (
        <>
            <Head title={heading} />
            <ErpPage
                title={heading}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        <StatePill state={document.state} />
                        {document.title && (
                            <span dir="auto">{document.title}</span>
                        )}
                    </span>
                }
                actions={
                    <>
                        {draft && (
                            <>
                                <Button onClick={() => setDialog('issue')}>
                                    <Send />
                                    {t('erp.document.issue')}
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link href={edit({ document: id })}>
                                        <Pencil />
                                        {t('erp.document.edit')}
                                    </Link>
                                </Button>
                            </>
                        )}
                        {status === 'accepted' && (
                            <Button onClick={() => makeCopy('statement')}>
                                <FileCheck />
                                {t('erp.document.toStatement')}
                            </Button>
                        )}
                        {statement &&
                            status === 'issued' &&
                            Number(document.balance) > 0 && (
                                <Button onClick={() => setDialog('payment')}>
                                    <Plus />
                                    {t('erp.payments.record')}
                                </Button>
                            )}
                        {live && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => setDialog('send')}
                                >
                                    <Mail />
                                    {t('erp.document.send')}
                                </Button>
                                <Button
                                    variant="outline"
                                    onClick={() => void copyLink()}
                                >
                                    <Link2 />
                                    {t('erp.document.copyLink')}
                                </Button>
                            </>
                        )}
                        <Button variant="outline" asChild>
                            <a
                                href={pdf.url({ document: id })}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Download />
                                {t('erp.document.pdf')}
                            </a>
                        </Button>
                        <Button variant="outline" onClick={() => makeCopy()}>
                            <Copy />
                            {t('erp.document.copy')}
                        </Button>
                        {draft && (
                            <Button
                                variant="ghost"
                                className="text-destructive"
                                onClick={() =>
                                    confirmDelete(
                                        t('erp.document.confirmDelete'),
                                        destroy.url({ document: id }),
                                    )
                                }
                            >
                                <Trash2 />
                                {t('erp.document.deleteDraft')}
                            </Button>
                        )}
                        {live && !paid && (
                            <Button
                                variant="ghost"
                                className="text-destructive"
                                onClick={() => setDialog('void')}
                            >
                                <Ban />
                                {t('erp.document.void')}
                            </Button>
                        )}
                    </>
                }
            >
                <InputError message={dialog ? undefined : errors.document} />

                <div className="grid grid-cols-1 items-start gap-4 xl:grid-cols-[minmax(0,1fr)_20rem]">
                    <Panel className="p-4 sm:p-6">
                        <Paper document={document} />
                    </Panel>

                    <div className="grid gap-4">
                        {statement && !draft && (
                            <Panel title={t('erp.payments.title')}>
                                {document.payments.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        {t('erp.payments.none')}
                                    </p>
                                ) : (
                                    <ul className="divide-y text-sm">
                                        {document.payments.map((payment) => (
                                            <li
                                                key={payment.id}
                                                className="flex items-center gap-2 py-2"
                                            >
                                                <div className="me-auto min-w-0">
                                                    <Money
                                                        amount={payment.amount}
                                                        currency={
                                                            document.currency
                                                        }
                                                        className="font-medium"
                                                    />
                                                    <p className="text-xs text-muted-foreground">
                                                        <Facts
                                                            of={[
                                                                date(
                                                                    payment.paid_on,
                                                                ),
                                                                t(
                                                                    `erp.payments.methods.${payment.method}`,
                                                                ),
                                                                payment.reference,
                                                            ]}
                                                        />
                                                    </p>
                                                </div>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-8 text-destructive"
                                                    aria-label={t(
                                                        'erp.payments.remove',
                                                    )}
                                                    onClick={() =>
                                                        confirmDelete(
                                                            t(
                                                                'erp.payments.confirmRemove',
                                                            ),
                                                            destroyPayment.url({
                                                                document: id,
                                                                payment:
                                                                    payment.id,
                                                            }),
                                                        )
                                                    }
                                                >
                                                    <Trash2 />
                                                </Button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <InputError message={errors.paid_on} />
                            </Panel>
                        )}
                        <Panel title={t('erp.history.title')}>
                            <ol className="grid gap-3 text-sm">
                                {document.source && (
                                    <li>
                                        {t('erp.history.from')}{' '}
                                        <Link
                                            href={show({
                                                document: document.source.id,
                                            })}
                                            className="text-primary hover:underline"
                                        >
                                            {t(
                                                `erp.types.${document.source.type}`,
                                            )}{' '}
                                            <bdi>
                                                {document.source.number ??
                                                    t('erp.states.draft')}
                                            </bdi>
                                        </Link>
                                    </li>
                                )}
                                {history.map((event) => (
                                    <li key={event.label}>
                                        <p dir="auto">{event.label}</p>
                                        {event.note && (
                                            <p
                                                className="text-muted-foreground"
                                                dir="auto"
                                            >
                                                {event.note}
                                            </p>
                                        )}
                                        {event.on && (
                                            <p className="text-xs text-muted-foreground">
                                                {date(event.on)}
                                            </p>
                                        )}
                                    </li>
                                ))}
                            </ol>
                        </Panel>
                    </div>
                </div>
            </ErpPage>

            {(dialog === 'issue' || dialog === 'send') && (
                <SendDialog
                    document={document}
                    issuing={dialog === 'issue'}
                    onClose={close}
                />
            )}
            {dialog === 'payment' && (
                <PaymentDialog document={document} onClose={close} />
            )}
            <ReasonDialog
                url={voidDocument.url({ document: id })}
                field="reason"
                open={dialog === 'void'}
                onClose={close}
                title={t('erp.document.voidTitle')}
                description={t(
                    statement
                        ? 'erp.document.voidStatement'
                        : 'erp.document.voidQuote',
                )}
                label={t('erp.document.reason')}
                submitLabel={t('erp.document.void')}
            />
        </>
    );
}

/** Issuing, with or without an email, and sending again later. */
function SendDialog({
    document,
    issuing,
    onClose,
}: {
    document: ErpDocument;
    issuing: boolean;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({ email: document.buyer?.contact_email ?? '' });
    const errors = form.errors as Partial<Record<string, string>>;
    const problem =
        errors.document ??
        errors.client_id ??
        errors.lines ??
        errors.issued_on ??
        errors.due_on;

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t(
                issuing ? 'erp.document.issueTitle' : 'erp.document.sendTitle',
            )}
            description={t(
                issuing ? 'erp.document.issueHelp' : 'erp.document.sendHelp',
            )}
            submitLabel={t(
                !issuing
                    ? 'erp.document.send'
                    : form.data.email
                      ? 'erp.document.issueAndSend'
                      : 'erp.document.issueOnly',
            )}
            processing={form.processing}
            onSubmit={() =>
                form.post(
                    (issuing ? issue : send).url({ document: document.id }),
                    { ...KEEP, onSuccess: onClose },
                )
            }
            error={problem}
        >
            <Field
                id="send-email"
                label={t('erp.document.clientEmail')}
                error={errors.email}
                hint={issuing ? t('erp.document.emailHint') : undefined}
            >
                <Input
                    id="send-email"
                    type="email"
                    dir="ltr"
                    required={!issuing}
                    value={form.data.email}
                    onChange={(e) => form.setData('email', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

function PaymentDialog({
    document,
    onClose,
}: {
    document: ErpDocument;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm<{
        amount: string;
        paid_on: string;
        method: PaymentMethod;
        reference: string;
    }>({
        amount: document.balance,
        paid_on: isoDay(),
        method: 'transfer',
        reference: '',
    });

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('erp.payments.record')}
            description={t('erp.payments.help')}
            processing={form.processing}
            onSubmit={() =>
                form.post(storePayment.url({ document: document.id }), {
                    ...KEEP,
                    onSuccess: onClose,
                })
            }
        >
            <div className="grid grid-cols-2 gap-4">
                <Field
                    id="pay-amount"
                    label={t('erp.expenses.amountIn', {
                        currency: document.currency,
                    })}
                    error={form.errors.amount}
                >
                    <Input
                        id="pay-amount"
                        inputMode="decimal"
                        dir="ltr"
                        required
                        value={form.data.amount}
                        onChange={(e) => form.setData('amount', e.target.value)}
                    />
                </Field>
                <Field
                    id="pay-day"
                    label={t('erp.payments.paidOn')}
                    error={form.errors.paid_on}
                >
                    <Input
                        id="pay-day"
                        type="date"
                        required
                        value={form.data.paid_on}
                        onChange={(e) =>
                            form.setData('paid_on', e.target.value)
                        }
                    />
                </Field>
                <Field
                    id="pay-method"
                    label={t('erp.payments.method')}
                    error={form.errors.method}
                >
                    <NativeSelect
                        id="pay-method"
                        value={form.data.method}
                        onChange={(e) =>
                            form.setData(
                                'method',
                                e.target.value as PaymentMethod,
                            )
                        }
                    >
                        {METHODS.map((method) => (
                            <option key={method} value={method}>
                                {t(`erp.payments.methods.${method}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="pay-reference"
                    label={t('erp.payments.reference')}
                    error={form.errors.reference}
                >
                    <Input
                        id="pay-reference"
                        dir="auto"
                        maxLength={120}
                        value={form.data.reference}
                        onChange={(e) =>
                            form.setData('reference', e.target.value)
                        }
                    />
                </Field>
            </div>
        </FormDialog>
    );
}
