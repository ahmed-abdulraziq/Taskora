import { Head, useHttp } from '@inertiajs/react';
import { CircleCheck } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Field } from '@/components/erp/bits';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { PublicPage, SpamTrap } from '@/components/public/public-page';
import type { PublicCompany } from '@/components/public/public-page';
import { Turnstile } from '@/components/turnstile';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { store } from '@/routes/public-forms';
import type { RequestForm } from '@/types';

type Props = {
    token: string;
    company: PublicCompany;
    /** Null while it takes no answers. */
    form: Pick<RequestForm, 'name' | 'intro' | 'asks' | 'questions'> | null;
    opened: string;
    embedded: boolean;
};

const ASKS = [
    ['organization', 'text', 'organization', 150],
    ['email', 'email', 'email', 255],
    ['phone', 'tel', 'tel', 40],
] as const;

/** A company's form, as anyone with its link sees it. */
export default function PublicForm({
    token,
    company,
    form,
    opened,
    embedded,
}: Props) {
    const { t } = useTranslation();
    const [thanks, setThanks] = useState<string | null>(null);

    return (
        <>
            <Head title={form?.name ?? company.name}>
                <meta name="robots" content="noindex" />
            </Head>
            <PublicPage company={company} embedded={embedded}>
                <section className="rounded-2xl border bg-card p-4 sm:p-6">
                    {thanks ? (
                        <div
                            role="status"
                            className="flex flex-col items-center gap-3 py-8 text-center"
                        >
                            <CircleCheck className="size-10 text-emerald-600" />
                            <p className="text-lg font-medium" dir="auto">
                                {thanks}
                            </p>
                        </div>
                    ) : form ? (
                        <Answers
                            token={token}
                            form={form}
                            opened={opened}
                            onSent={setThanks}
                        />
                    ) : (
                        <p className="py-8 text-center text-muted-foreground">
                            {t('forms.public.closed')}
                        </p>
                    )}
                </section>
            </PublicPage>
        </>
    );
}

function Answers({
    token,
    form,
    opened,
    onSent,
}: {
    token: string;
    form: NonNullable<Props['form']>;
    opened: string;
    onSent: (thanks: string) => void;
}) {
    const { t } = useTranslation();
    const [failed, setFailed] = useState(false);
    // A CAPTCHA answer works once: a new one for each try.
    const [tries, setTries] = useState(0);
    const http = useHttp<
        {
            name: string;
            email: string;
            phone: string;
            organization: string;
            message: string;
            answers: Record<string, string>;
            website: string;
            opened: string;
        },
        { message: string }
    >({
        name: '',
        email: '',
        phone: '',
        organization: '',
        message: '',
        answers: {},
        website: '',
        opened,
    });
    const { data, setData } = http;
    const errors = http.errors as Partial<Record<string, string>>;

    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setFailed(false);
        const captcha = new FormData(event.currentTarget).get(
            'cf-turnstile-response',
        );
        http.transform((values) => ({
            ...values,
            ...(captcha ? { 'cf-turnstile-response': captcha } : {}),
        }));

        let refused = false;

        try {
            const { message } = await http.post(store.url({ token }), {
                onError: () => {
                    refused = true;
                },
            });
            onSent(message);
        } catch {
            setFailed(!refused);
            setTries((n) => n + 1);
        }
    };

    const answer = (id: string, value: string) =>
        setData('answers', { ...data.answers, [id]: value });
    const optional = (label: string, required: boolean) =>
        required ? label : t('forms.public.optional', { label });

    return (
        <form
            onSubmit={(e) => void submit(e)}
            className="relative grid gap-4"
            noValidate={false}
        >
            <div className="space-y-2">
                <h1 className="text-xl font-semibold" dir="auto">
                    {form.name}
                </h1>
                {form.intro && (
                    <p
                        className="text-sm whitespace-pre-line text-muted-foreground"
                        dir="auto"
                    >
                        {form.intro}
                    </p>
                )}
            </div>
            <Field
                id="form-name"
                label={t('forms.public.name')}
                error={errors.name}
            >
                <Input
                    id="form-name"
                    required
                    maxLength={100}
                    autoComplete="name"
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                />
            </Field>
            {ASKS.filter(([ask]) => form.asks[ask] !== 'hidden').map(
                ([ask, type, complete, max]) => (
                    <Field
                        key={ask}
                        id={`form-${ask}`}
                        label={optional(
                            t(`forms.asks.${ask}`),
                            form.asks[ask] === 'required',
                        )}
                        error={errors[ask]}
                    >
                        <Input
                            id={`form-${ask}`}
                            type={type}
                            dir={ask === 'organization' ? 'auto' : 'ltr'}
                            autoComplete={complete}
                            maxLength={max}
                            required={form.asks[ask] === 'required'}
                            value={data[ask]}
                            onChange={(e) => setData(ask, e.target.value)}
                        />
                    </Field>
                ),
            )}
            {form.questions.map((question) => {
                const id = `form-${question.id}`;
                const shared = {
                    id,
                    required: question.required,
                    value: data.answers[question.id] ?? '',
                };

                return (
                    <Field
                        key={question.id}
                        id={id}
                        label={optional(question.label, question.required)}
                        error={errors[`answers.${question.id}`]}
                    >
                        {question.type === 'choice' ? (
                            <NativeSelect
                                {...shared}
                                onChange={(e) =>
                                    answer(question.id, e.target.value)
                                }
                            >
                                <option value="">
                                    {t('forms.public.choose')}
                                </option>
                                {question.options.map((option) => (
                                    <option key={option} value={option}>
                                        {option}
                                    </option>
                                ))}
                            </NativeSelect>
                        ) : question.type === 'long' ? (
                            <Textarea
                                {...shared}
                                rows={3}
                                maxLength={5000}
                                onChange={(e) =>
                                    answer(question.id, e.target.value)
                                }
                            />
                        ) : (
                            <Input
                                {...shared}
                                maxLength={300}
                                onChange={(e) =>
                                    answer(question.id, e.target.value)
                                }
                            />
                        )}
                    </Field>
                );
            })}
            <Field
                id="form-message"
                label={t('forms.public.message')}
                error={errors.message}
            >
                <Textarea
                    id="form-message"
                    required
                    rows={5}
                    maxLength={5000}
                    value={data.message}
                    onChange={(e) => setData('message', e.target.value)}
                />
            </Field>
            <SpamTrap
                value={data.website}
                onChange={(value) => setData('website', value)}
            />
            <Turnstile key={tries} error={errors['cf-turnstile-response']} />
            <InputError
                message={failed ? t('forms.public.failed') : undefined}
            />
            <div>
                <Button type="submit" disabled={http.processing}>
                    {http.processing && <Spinner />}
                    {t('forms.public.send')}
                </Button>
            </div>
        </form>
    );
}
