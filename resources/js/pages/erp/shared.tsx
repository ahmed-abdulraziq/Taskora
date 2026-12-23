import { Head, useForm } from '@inertiajs/react';
import { CircleCheck, CircleX, Download } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import AppLogo from '@/components/app-logo';
import { Field, StatePill, useErpFormat } from '@/components/erp/bits';
import { KEEP } from '@/components/erp/dialogs';
import { Paper } from '@/components/erp/paper';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { pdf, respond } from '@/routes/erp/shared';
import type { ErpPaper } from '@/types';

type Props = {
    token: string;
    company: { name: string; logo_url: string | null };
    document: ErpPaper;
};

/** What a client sees from their link: the document, and their answer. */
export default function Shared({ token, company, document }: Props) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const heading = `${t(`erp.types.${document.type}`)} ${document.number ?? ''}`;
    const quote = document.type === 'quote';

    return (
        <>
            <Head title={heading}>
                <meta name="robots" content="noindex" />
            </Head>
            <div className="min-h-svh bg-muted/40">
                <div className="mx-auto flex max-w-3xl flex-col gap-5 p-4 md:p-10">
                    <header className="flex flex-wrap items-center gap-3">
                        {company.logo_url ? (
                            <img
                                src={company.logo_url}
                                alt=""
                                className="size-10 rounded-lg object-cover"
                            />
                        ) : (
                            <AppLogo />
                        )}
                        <div className="me-auto min-w-0">
                            <p
                                className="text-sm text-muted-foreground"
                                dir="auto"
                            >
                                {company.name}
                            </p>
                            <h1 className="flex flex-wrap items-center gap-2 text-xl font-semibold">
                                {heading}
                                <StatePill state={document.state} />
                            </h1>
                        </div>
                        <Button variant="outline" asChild>
                            <a
                                href={pdf.url({ token })}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Download />
                                {t('erp.document.pdf')}
                            </a>
                        </Button>
                    </header>

                    <section className="space-y-5 rounded-2xl border bg-card p-4 sm:p-6">
                        {document.title && (
                            <h2 className="text-lg font-semibold" dir="auto">
                                {document.title}
                            </h2>
                        )}
                        <Paper document={document} />
                    </section>

                    {quote && document.state === 'issued' && (
                        <Answer token={token} />
                    )}
                    {quote && document.state === 'expired' && (
                        <p className="rounded-2xl border bg-card p-4 text-sm">
                            {t('erp.shared.expired')}
                        </p>
                    )}
                    {quote && document.responded_at && (
                        <div className="flex items-start gap-3 rounded-2xl border bg-card p-4">
                            {document.status === 'accepted' ? (
                                <CircleCheck className="size-5 shrink-0 text-emerald-600" />
                            ) : (
                                <CircleX className="size-5 shrink-0 text-red-600" />
                            )}
                            <div className="text-sm">
                                <p className="font-medium">
                                    {t(
                                        document.status === 'accepted'
                                            ? 'erp.shared.accepted'
                                            : 'erp.shared.rejected',
                                        {
                                            name: document.response_name,
                                            date: date(document.responded_at),
                                        },
                                    )}
                                </p>
                                {document.response_note && (
                                    <p
                                        className="text-muted-foreground"
                                        dir="auto"
                                    >
                                        {document.response_note}
                                    </p>
                                )}
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

function Answer({ token }: { token: string }) {
    const { t } = useTranslation();
    const [accept, setAccept] = useState(true);
    const form = useForm({ name: '', note: '' });
    const errors = form.errors as Partial<Record<string, string>>;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, accept }));
        form.post(respond.url({ token }), KEEP);
    };

    return (
        <form
            onSubmit={submit}
            className="grid gap-4 rounded-2xl border bg-card p-4 sm:p-6"
        >
            <div>
                <h2 className="font-semibold">{t('erp.shared.title')}</h2>
                <p className="text-sm text-muted-foreground">
                    {t('erp.shared.help')}
                </p>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="answer-name"
                    label={t('common.fullName')}
                    error={errors.name}
                >
                    <Input
                        id="answer-name"
                        dir="auto"
                        autoComplete="name"
                        required
                        maxLength={120}
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </Field>
                <Field
                    id="answer-note"
                    label={t('erp.shared.note')}
                    error={errors.note}
                >
                    <Textarea
                        id="answer-note"
                        rows={1}
                        className="min-h-9"
                        dir="auto"
                        maxLength={1000}
                        value={form.data.note}
                        onChange={(e) => form.setData('note', e.target.value)}
                    />
                </Field>
            </div>
            <InputError message={errors.answer} />
            <div className="flex flex-wrap gap-2">
                <Button
                    type="submit"
                    disabled={form.processing}
                    onClick={() => setAccept(true)}
                >
                    {form.processing && accept && <Spinner />}
                    {t('erp.shared.accept')}
                </Button>
                <Button
                    type="submit"
                    variant="outline"
                    disabled={form.processing}
                    onClick={() => setAccept(false)}
                >
                    {form.processing && !accept && <Spinner />}
                    {t('erp.shared.reject')}
                </Button>
            </div>
        </form>
    );
}
