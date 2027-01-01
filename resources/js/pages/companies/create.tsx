import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { Building2, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import CompanyController from '@/actions/App/Http/Controllers/Companies/CompanyController';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { dashboard } from '@/routes';
import { deleted, join as joinCompany } from '@/routes/companies';
import { profile as freelancerPage } from '@/routes/freelance';
import { acceptPending } from '@/routes/invitations';
import type { CompanyRole } from '@/types';

type PendingInvitation = {
    id: number;
    company: { name: string; slug: string; logo_url: string | null };
    role: CompanyRole;
    expires_at: string;
};

type DomainCompany = {
    name: string;
    slug: string;
    logo_url: string | null;
    policy: 'auto' | 'request';
    requested: boolean;
};

type Props = {
    invitations: PendingInvitation[];
    domainCompanies: DomainCompany[];
    timezones: string[];
    hasCompanies: boolean;
    deletedCompanies: number;
};

function defaultTimezone(timezones: string[]): string {
    const browser = Intl.DateTimeFormat().resolvedOptions().timeZone;

    return timezones.includes(browser) ? browser : 'Africa/Cairo';
}

export default function CreateCompany({
    invitations,
    domainCompanies,
    timezones,
    hasCompanies,
    deletedCompanies,
}: Props) {
    const { t } = useTranslation();
    const { market } = usePage().props;
    const [slug, setSlug] = useState('');
    const [joining, setJoining] = useState<number | null>(null);
    const [joiningDomain, setJoiningDomain] = useState<string | null>(null);

    const joinByDomain = (slug: string) => {
        setJoiningDomain(slug);
        router.post(
            joinCompany.url(slug),
            {},
            { onFinish: () => setJoiningDomain(null) },
        );
    };

    const join = (id: number) => {
        setJoining(id);
        router.post(
            acceptPending.url(id),
            {},
            { onFinish: () => setJoining(null) },
        );
    };

    return (
        <>
            <Head title={t('onboarding.headTitle')} />

            <div className="flex flex-col gap-8">
                {deletedCompanies > 0 && (
                    <div className="flex items-center gap-3 rounded-xl border border-dashed p-3 text-sm">
                        <RotateCcw className="size-4 shrink-0 text-muted-foreground" />
                        <span className="flex-1">
                            {t('onboarding.deletedNotice', {
                                n: deletedCompanies,
                            })}
                        </span>
                        <Button size="sm" variant="outline" asChild>
                            <Link href={deleted()}>
                                {t('onboarding.deletedLink')}
                            </Link>
                        </Button>
                    </div>
                )}

                {invitations.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="text-sm font-medium">
                            {t('onboarding.invitationsTitle')}
                        </h2>
                        {invitations.map((invitation) => (
                            <div
                                key={invitation.id}
                                className="flex items-center gap-3 rounded-xl border p-3"
                            >
                                <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-accent">
                                    <Building2 className="size-4" />
                                </span>
                                <div className="grid flex-1 leading-tight">
                                    <span className="text-sm font-medium">
                                        {invitation.company.name}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {t('onboarding.invitedAs', {
                                            role: t(`roles.${invitation.role}`),
                                        })}
                                    </span>
                                </div>
                                <Button
                                    size="sm"
                                    disabled={joining !== null}
                                    onClick={() => join(invitation.id)}
                                    data-test={`join-${invitation.company.slug}`}
                                >
                                    {joining === invitation.id && <Spinner />}
                                    {t('onboarding.join')}
                                </Button>
                            </div>
                        ))}
                    </section>
                )}

                {domainCompanies.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="text-sm font-medium">
                            {t('onboarding.domainTitle')}
                        </h2>
                        {domainCompanies.map((company) => (
                            <div
                                key={company.slug}
                                className="flex items-center gap-3 rounded-xl border p-3"
                            >
                                {company.logo_url ? (
                                    <img
                                        src={company.logo_url}
                                        alt=""
                                        className="size-9 shrink-0 rounded-lg border object-contain"
                                    />
                                ) : (
                                    <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-accent">
                                        <Building2 className="size-4" />
                                    </span>
                                )}
                                <div className="grid flex-1 leading-tight">
                                    <span className="text-sm font-medium">
                                        {company.name}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {company.requested
                                            ? t('onboarding.domainRequested')
                                            : t(
                                                  company.policy === 'auto'
                                                      ? 'onboarding.domainAuto'
                                                      : 'onboarding.domainRequest',
                                              )}
                                    </span>
                                </div>
                                {!company.requested && (
                                    <Button
                                        size="sm"
                                        disabled={joiningDomain !== null}
                                        onClick={() =>
                                            joinByDomain(company.slug)
                                        }
                                    >
                                        {joiningDomain === company.slug && (
                                            <Spinner />
                                        )}
                                        {company.policy === 'auto'
                                            ? t('onboarding.join')
                                            : t('onboarding.askToJoin')}
                                    </Button>
                                )}
                            </div>
                        ))}
                    </section>
                )}

                <Form
                    {...CompanyController.store.form()}
                    className="grid gap-6"
                    disableWhileProcessing
                >
                    {({ processing, errors }) => (
                        <>
                            {(invitations.length > 0 ||
                                domainCompanies.length > 0) && (
                                <h2 className="text-sm font-medium">
                                    {t('onboarding.createTitle')}
                                </h2>
                            )}

                            <div className="grid gap-2">
                                <Label htmlFor="name">
                                    {t('onboarding.companyName')}
                                </Label>
                                <Input
                                    id="name"
                                    name="name"
                                    required
                                    autoFocus
                                    maxLength={100}
                                    placeholder={t(
                                        'onboarding.companyNamePlaceholder',
                                    )}
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="slug">
                                    {t('onboarding.slug')}
                                </Label>
                                <Input
                                    id="slug"
                                    name="slug"
                                    dir="ltr"
                                    maxLength={40}
                                    value={slug}
                                    onChange={(e) =>
                                        setSlug(
                                            e.target.value
                                                .toLowerCase()
                                                .replace(/[^a-z0-9-]/g, '-'),
                                        )
                                    }
                                    placeholder={t(
                                        'onboarding.slugPlaceholder',
                                    )}
                                />
                                <p className="text-xs text-muted-foreground">
                                    {t('onboarding.slugHint', {
                                        host: window.location.host,
                                        slug:
                                            slug ||
                                            t('onboarding.slugPlaceholder'),
                                    })}
                                </p>
                                <InputError message={errors.slug} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="timezone">
                                    {t('onboarding.timezone')}
                                </Label>
                                <NativeSelect
                                    id="timezone"
                                    name="timezone"
                                    dir="ltr"
                                    defaultValue={defaultTimezone(timezones)}
                                >
                                    {timezones.map((zone) => (
                                        <option key={zone} value={zone}>
                                            {zone}
                                        </option>
                                    ))}
                                </NativeSelect>
                                <InputError message={errors.timezone} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="logo">
                                    {t('onboarding.logo')}
                                </Label>
                                <Input
                                    id="logo"
                                    name="logo"
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp"
                                />
                                <InputError message={errors.logo} />
                            </div>

                            <Button
                                type="submit"
                                className="w-full"
                                disabled={processing}
                                data-test="create-company-button"
                            >
                                {processing && <Spinner />}
                                {t('onboarding.create')}
                            </Button>

                            {hasCompanies && (
                                <Button variant="ghost" asChild>
                                    <Link href={dashboard()}>
                                        {t('common.back')}
                                    </Link>
                                </Button>
                            )}
                        </>
                    )}
                </Form>

                {market && (
                    <div className="flex flex-wrap items-center gap-3 rounded-xl border p-3 text-sm">
                        <span className="me-auto">
                            {t('onboarding.freelancer')}
                        </span>
                        <Button size="sm" variant="outline" asChild>
                            <Link href={freelancerPage()}>
                                {t('onboarding.freelancerLink')}
                            </Link>
                        </Button>
                    </div>
                )}
            </div>
        </>
    );
}

CreateCompany.layout = {
    title: 'onboarding.title',
    description: 'onboarding.description',
};
