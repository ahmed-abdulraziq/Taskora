import { Head, Link, useHttp } from '@inertiajs/react';
import { ChevronLeft, CircleCheck } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Field } from '@/components/erp/bits';
import { QuestionField } from '@/components/forms/questions';
import { JobFacts } from '@/components/hiring/bits';
import InputError from '@/components/input-error';
import { PublicPage, SpamTrap } from '@/components/public/public-page';
import type { PublicCompany } from '@/components/public/public-page';
import { Turnstile } from '@/components/turnstile';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { index, store } from '@/routes/public-jobs';
import type { PublicJob } from '@/types';

type Props = {
    slug: string;
    company: PublicCompany;
    job: PublicJob;
    opened: string;
    max_cv_mb: number;
};

const INPUTS = {
    name: { type: 'text', complete: 'name', max: 100 },
    email: { type: 'email', complete: 'email', max: 255 },
    phone: { type: 'tel', complete: 'tel', max: 40 },
    link: { type: 'url', complete: 'url', max: 255 },
} as const;

/** One job, and applying to it without an account. */
export default function Apply(props: Props) {
    const { t } = useTranslation();
    const { slug, company, job } = props;
    const [thanks, setThanks] = useState<string | null>(null);

    return (
        <>
            <Head title={`${job.title} - ${company.name}`} />
            <PublicPage company={company}>
                <Link
                    href={index({ slug })}
                    className="flex w-fit items-center gap-1 text-sm text-muted-foreground hover:underline"
                >
                    <ChevronLeft className="size-4 rtl:rotate-180" />
                    {t('hiring.public.all')}
                </Link>
                <section className="grid gap-3 rounded-2xl border bg-card p-4 sm:p-6">
                    <h1 className="text-2xl font-semibold" dir="auto">
                        {job.title}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        <JobFacts job={job} />
                    </p>
                    <p className="text-sm whitespace-pre-line" dir="auto">
                        {job.description}
                    </p>
                </section>
                <section className="rounded-2xl border bg-card p-4 sm:p-6">
                    {thanks ? (
                        <div
                            role="status"
                            className="flex flex-col items-center gap-3 py-8 text-center"
                        >
                            <CircleCheck className="size-10 text-emerald-600" />
                            <p className="text-lg font-medium">{thanks}</p>
                        </div>
                    ) : job.takes_applications ? (
                        <ApplyForm {...props} onSent={setThanks} />
                    ) : (
                        <p className="py-8 text-center text-muted-foreground">
                            {t('hiring.public.closed')}
                        </p>
                    )}
                </section>
            </PublicPage>
        </>
    );
}

function ApplyForm({
    slug,
    job,
    opened,
    max_cv_mb,
    onSent,
}: Props & { onSent: (thanks: string) => void }) {
    const { t } = useTranslation();
    const [failed, setFailed] = useState(false);
    const [tooBig, setTooBig] = useState(false);
    // A CAPTCHA answer works once: a new one for each try.
    const [tries, setTries] = useState(0);
    const http = useHttp<
        {
            name: string;
            email: string;
            phone: string;
            link: string;
            message: string;
            cv: File | null;
            answers: Record<string, string>;
            website: string;
            opened: string;
        },
        { message: string }
    >({
        name: '',
        email: '',
        phone: '',
        link: '',
        message: '',
        cv: null,
        answers: {},
        website: '',
        opened,
    });
    const { data, setData } = http;
    const errors = http.errors as Partial<Record<string, string>>;

    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setFailed(false);

        if (tooBig) {
            return;
        }

        const captcha = new FormData(event.currentTarget).get(
            'cf-turnstile-response',
        );
        http.transform((values) => ({
            ...values,
            ...(captcha ? { 'cf-turnstile-response': captcha } : {}),
        }));

        let refused = false;

        try {
            const { message } = await http.post(
                store.url({ slug, job: job.id }),
                {
                    onError: () => {
                        refused = true;
                    },
                },
            );
            onSent(message);
        } catch {
            setFailed(!refused);
            setTries((n) => n + 1);
        }
    };

    const line = {
        values: data,
        errors,
        onChange: (name: keyof typeof INPUTS, value: string) =>
            setData(name, value),
    };

    return (
        <form onSubmit={(e) => void submit(e)} className="relative grid gap-4">
            <h2 className="text-lg font-semibold">
                {t('hiring.public.apply')}
            </h2>
            <Line name="name" {...line} label={t('forms.public.name')} />
            <div className="grid gap-4 sm:grid-cols-2">
                <Line name="email" {...line} label={t('hiring.email')} />
                <Line name="phone" {...line} label={t('hiring.phone')} />
            </div>
            <Field
                id="apply-cv"
                label={t('hiring.public.cv')}
                hint={t('hiring.public.cvHint', { n: max_cv_mb })}
                error={
                    tooBig
                        ? t('hiring.public.tooBig', { n: max_cv_mb })
                        : errors.cv
                }
            >
                <Input
                    id="apply-cv"
                    type="file"
                    required
                    accept=".pdf,.doc,.docx"
                    onChange={(e) => {
                        const file = e.target.files?.[0] ?? null;
                        setTooBig(
                            !!file && file.size > max_cv_mb * 1024 * 1024,
                        );
                        setData('cv', file);
                    }}
                />
            </Field>
            <Line
                name="link"
                {...line}
                label={t('forms.public.optional', { label: t('hiring.link') })}
            />
            {job.questions.map((question) => (
                <QuestionField
                    key={question.id}
                    question={question}
                    value={data.answers[question.id] ?? ''}
                    error={errors[`answers.${question.id}`]}
                    onChange={(value) =>
                        setData('answers', {
                            ...data.answers,
                            [question.id]: value,
                        })
                    }
                />
            ))}
            <Field
                id="apply-message"
                label={t('forms.public.optional', {
                    label: t('hiring.public.message'),
                })}
                error={errors.message}
            >
                <Textarea
                    id="apply-message"
                    rows={4}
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
                    {t('hiring.public.send')}
                </Button>
            </div>
        </form>
    );
}

/** One line to type in; only the link can be left out. */
function Line({
    name,
    label,
    values,
    errors,
    onChange,
}: {
    name: keyof typeof INPUTS;
    label: string;
    values: Record<keyof typeof INPUTS, string>;
    errors: Partial<Record<string, string>>;
    onChange: (name: keyof typeof INPUTS, value: string) => void;
}) {
    const { type, complete, max } = INPUTS[name];

    return (
        <Field id={`apply-${name}`} label={label} error={errors[name]}>
            <Input
                id={`apply-${name}`}
                type={type}
                dir={name === 'name' ? 'auto' : 'ltr'}
                autoComplete={complete}
                maxLength={max}
                required={name !== 'link'}
                value={values[name]}
                onChange={(e) => onChange(name, e.target.value)}
            />
        </Field>
    );
}
