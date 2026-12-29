import { Form, Head, Link } from '@inertiajs/react';
import { BadgeCheck, Copy, Globe, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import CompanySecurityController from '@/actions/App/Http/Controllers/Companies/CompanySecurityController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Spinner } from '@/components/ui/spinner';
import { useClipboard } from '@/hooks/use-clipboard';
import { formatDay } from '@/lib/calendar';
import { edit as companySettings } from '@/routes/company';
import { edit as securitySettings } from '@/routes/company/security';
import { edit as connectedAccounts } from '@/routes/connected-accounts';
import { index as members } from '@/routes/members';
import { edit as accountSecurity } from '@/routes/security';

type JoinPolicy = 'off' | 'auto' | 'request';

type Provider = {
    value: string;
    label: string;
    enabled: boolean;
    linked: boolean;
};

type Props = {
    security: {
        domain: string | null;
        verified_domain: string | null;
        verified_at: string | null;
        public_domain: boolean;
        record: string | null;
        join_policy: JoinPolicy;
        sso_provider: string | null;
        two_factor_required: boolean;
        pending_requests: number;
    };
    providers: Provider[];
    hasTwoFactor: boolean;
};

const POLICIES: JoinPolicy[] = ['off', 'auto', 'request'];
const NO_PROVIDER = '';
const TXT = 'TXT';
const LONG_DATE: Intl.DateTimeFormatOptions = {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
};

export default function CompanySecurity({
    security,
    providers,
    hasTwoFactor,
}: Props) {
    const { t, i18n } = useTranslation();
    const [copied, copy] = useClipboard();
    const [policy, setPolicy] = useState<JoinPolicy>(security.join_policy);
    const [provider, setProvider] = useState(security.sso_provider ?? '');
    const verified = security.verified_domain !== null;

    return (
        <>
            <Head title={t('companySecurity.title')} />

            <div className="flex max-w-2xl flex-col gap-10 p-4 md:p-6">
                <Heading
                    title={t('companySecurity.title')}
                    description={t('companySecurity.description')}
                />

                <section className="grid gap-4">
                    <Heading
                        variant="small"
                        title={t('companySecurity.domain.title')}
                        description={t('companySecurity.domain.description')}
                    />

                    {!security.domain && (
                        <p className="text-sm text-muted-foreground">
                            {t('companySecurity.domain.none')}{' '}
                            <Link
                                href={companySettings()}
                                className="text-foreground underline underline-offset-4"
                            >
                                {t('companySecurity.domain.addIt')}
                            </Link>
                        </p>
                    )}

                    {security.domain && security.public_domain && (
                        <p className="text-sm text-muted-foreground">
                            {t('companySecurity.domain.public')}{' '}
                            <code dir="ltr" className="rounded bg-muted px-1.5">
                                {security.domain}
                            </code>
                        </p>
                    )}

                    {verified && (
                        <div className="flex flex-wrap items-center gap-2 rounded-lg border p-3">
                            <BadgeCheck className="size-5 text-emerald-600" />
                            <code dir="ltr" className="font-medium">
                                {security.verified_domain}
                            </code>
                            <Badge variant="secondary">
                                {t('companySecurity.domain.verified')}
                            </Badge>
                            {security.verified_at && (
                                <span className="text-xs text-muted-foreground">
                                    {formatDay(
                                        security.verified_at.slice(0, 10),
                                        i18n.language,
                                        LONG_DATE,
                                    )}
                                </span>
                            )}
                        </div>
                    )}

                    {security.record && (
                        <Form
                            {...CompanySecurityController.verify.form()}
                            options={{ preserveScroll: true }}
                            className="grid gap-4 rounded-lg border p-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <p className="flex items-center gap-2 text-sm">
                                        <Globe className="size-4 shrink-0 text-muted-foreground" />
                                        {t('companySecurity.domain.addRecord')}
                                    </p>
                                    <dl className="grid grid-cols-[auto_1fr] items-center gap-x-4 gap-y-2 text-sm">
                                        <dt className="text-muted-foreground">
                                            {t('companySecurity.domain.host')}
                                        </dt>
                                        <dd>
                                            <code
                                                dir="ltr"
                                                className="rounded bg-muted px-1.5"
                                            >
                                                {security.domain}
                                            </code>
                                        </dd>
                                        <dt className="text-muted-foreground">
                                            {t('companySecurity.domain.type')}
                                        </dt>
                                        <dd>
                                            <code
                                                dir="ltr"
                                                className="rounded bg-muted px-1.5"
                                            >
                                                {TXT}
                                            </code>
                                        </dd>
                                        <dt className="text-muted-foreground">
                                            {t('companySecurity.domain.value')}
                                        </dt>
                                        <dd className="flex min-w-0 items-center gap-2">
                                            <code
                                                dir="ltr"
                                                className="min-w-0 flex-1 truncate rounded bg-muted px-1.5 py-1 text-xs"
                                            >
                                                {security.record}
                                            </code>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    void copy(
                                                        security.record ?? '',
                                                    )
                                                }
                                            >
                                                <Copy />
                                                {copied === security.record
                                                    ? t(
                                                          'integrations.help.copied',
                                                      )
                                                    : t(
                                                          'integrations.help.copy',
                                                      )}
                                            </Button>
                                        </dd>
                                    </dl>
                                    <p className="text-xs text-muted-foreground">
                                        {t('companySecurity.domain.wait')}
                                    </p>
                                    <InputError message={errors.domain} />
                                    <div>
                                        <Button disabled={processing}>
                                            {processing && <Spinner />}
                                            {t('companySecurity.domain.check')}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    )}
                </section>

                <Form
                    {...CompanySecurityController.update.form()}
                    options={{ preserveScroll: true }}
                    transform={(data) => ({
                        ...data,
                        sso_provider: provider || null,
                        two_factor_required: data.two_factor_required === '1',
                    })}
                    className="grid gap-10"
                >
                    {({ processing, errors }) => (
                        <>
                            <fieldset
                                className="grid gap-3"
                                disabled={!verified}
                            >
                                <Heading
                                    variant="small"
                                    title={t('companySecurity.join.title')}
                                    description={t(
                                        verified
                                            ? 'companySecurity.join.description'
                                            : 'companySecurity.join.verifyFirst',
                                    )}
                                />
                                {POLICIES.map((value) => (
                                    <Choice
                                        key={value}
                                        name="join_policy"
                                        value={value}
                                        checked={policy === value}
                                        onChange={() => setPolicy(value)}
                                        title={t(
                                            `companySecurity.join.${value}`,
                                        )}
                                        hint={t(
                                            `companySecurity.join.${value}Hint`,
                                        )}
                                    />
                                ))}
                                {!verified && (
                                    <input
                                        type="hidden"
                                        name="join_policy"
                                        value="off"
                                    />
                                )}
                                <InputError message={errors.join_policy} />
                                {security.pending_requests > 0 && (
                                    <Link
                                        href={members()}
                                        className="text-sm underline underline-offset-4"
                                    >
                                        {t('companySecurity.join.pending', {
                                            n: security.pending_requests,
                                        })}
                                    </Link>
                                )}
                            </fieldset>

                            <fieldset className="grid gap-3">
                                <Heading
                                    variant="small"
                                    title={t('companySecurity.sso.title')}
                                    description={t(
                                        'companySecurity.sso.description',
                                    )}
                                />
                                <Choice
                                    name="sso_choice"
                                    value={NO_PROVIDER}
                                    checked={provider === NO_PROVIDER}
                                    onChange={() => setProvider(NO_PROVIDER)}
                                    title={t('companySecurity.sso.none')}
                                    hint={t('companySecurity.sso.noneHint')}
                                />
                                {providers.map((item) => (
                                    <Choice
                                        key={item.value}
                                        name="sso_choice"
                                        value={item.value}
                                        checked={provider === item.value}
                                        disabled={
                                            !item.enabled &&
                                            security.sso_provider !== item.value
                                        }
                                        onChange={() => setProvider(item.value)}
                                        title={t(
                                            'companySecurity.sso.provider',
                                            {
                                                provider: item.label,
                                            },
                                        )}
                                        hint={
                                            !item.enabled
                                                ? t(
                                                      'companySecurity.sso.notSetUp',
                                                  )
                                                : item.linked
                                                  ? t(
                                                        'companySecurity.sso.hint',
                                                    )
                                                  : t(
                                                        'companySecurity.sso.linkFirst',
                                                    )
                                        }
                                    />
                                ))}
                                <InputError message={errors.sso_provider} />
                                {providers.some(
                                    (item) => item.enabled && !item.linked,
                                ) && (
                                    <Link
                                        href={connectedAccounts()}
                                        className="text-sm underline underline-offset-4"
                                    >
                                        {t('companySecurity.sso.connect')}
                                    </Link>
                                )}
                            </fieldset>

                            <fieldset className="grid gap-3">
                                <Heading
                                    variant="small"
                                    title={t('companySecurity.twoFactor.title')}
                                    description={t(
                                        'companySecurity.twoFactor.description',
                                    )}
                                />
                                <label className="flex items-start gap-3 rounded-lg border p-3 text-sm">
                                    <input
                                        type="hidden"
                                        name="two_factor_required"
                                        value="0"
                                    />
                                    <Checkbox
                                        name="two_factor_required"
                                        value="1"
                                        defaultChecked={
                                            security.two_factor_required
                                        }
                                        className="mt-0.5"
                                    />
                                    <span className="grid gap-1">
                                        <span className="font-medium">
                                            {t(
                                                'companySecurity.twoFactor.require',
                                            )}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {t(
                                                'companySecurity.twoFactor.hint',
                                            )}
                                        </span>
                                    </span>
                                </label>
                                {!hasTwoFactor && (
                                    <p className="text-sm text-muted-foreground">
                                        {t('companySecurity.twoFactor.yours')}{' '}
                                        <Link
                                            href={accountSecurity()}
                                            className="text-foreground underline underline-offset-4"
                                        >
                                            {t(
                                                'companySecurity.twoFactor.setUp',
                                            )}
                                        </Link>
                                    </p>
                                )}
                                <InputError
                                    message={errors.two_factor_required}
                                />
                            </fieldset>

                            <div>
                                <Button disabled={processing}>
                                    {processing && <Spinner />}
                                    <ShieldCheck />
                                    {t('companySecurity.save')}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

function Choice({
    name,
    value,
    checked,
    disabled,
    onChange,
    title,
    hint,
}: {
    name: string;
    value: string;
    checked: boolean;
    disabled?: boolean;
    onChange: () => void;
    title: string;
    hint: string;
}) {
    return (
        <label className="flex cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm has-checked:border-primary has-disabled:cursor-not-allowed has-disabled:opacity-60">
            <input
                type="radio"
                name={name}
                value={value}
                checked={checked}
                disabled={disabled}
                onChange={onChange}
                className="mt-1 accent-primary"
            />
            <span className="grid gap-1">
                <span className="font-medium">{title}</span>
                <span className="text-muted-foreground">{hint}</span>
            </span>
        </label>
    );
}

CompanySecurity.layout = {
    breadcrumbs: [{ title: 'nav.security', href: securitySettings() }],
};
