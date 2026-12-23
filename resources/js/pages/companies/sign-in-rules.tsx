import { Form, Head, Link } from '@inertiajs/react';
import { KeyRound, ShieldAlert } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import SignInRulesController from '@/actions/App/Http/Controllers/Companies/SignInRulesController';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useCompany } from '@/hooks/use-company';
import { dashboard } from '@/routes';
import { edit as accountSecurity } from '@/routes/security';

type Props = {
    rule: 'sso' | 'two_factor';
    provider: string | null;
};

/**
 * Shown when the company requires a sign-in this session hasn't done
 * (T-121): its Google or Microsoft account, or two-factor.
 */
export default function SignInRules({ rule, provider }: Props) {
    const { t } = useTranslation();
    const { company } = useCompany();
    const name = company?.name ?? '';

    return (
        <>
            <Head title={t('signInRules.title')} />

            <div className="flex flex-1 items-center justify-center p-4 md:p-6">
                <div className="grid max-w-md gap-5 rounded-xl border p-6 text-center">
                    <ShieldAlert className="mx-auto size-10 text-amber-600" />
                    <div className="grid gap-2">
                        <h1 className="text-lg font-semibold">
                            {t('signInRules.title')}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {rule === 'sso'
                                ? t('signInRules.sso', {
                                      company: name,
                                      provider,
                                  })
                                : t('signInRules.twoFactor', {
                                      company: name,
                                  })}
                        </p>
                    </div>

                    {rule === 'sso' ? (
                        <Form
                            {...SignInRulesController.provider.form()}
                            className="grid gap-2"
                        >
                            {({ processing }) => (
                                <Button disabled={processing}>
                                    {processing ? <Spinner /> : <KeyRound />}
                                    {t('signInRules.continue', { provider })}
                                </Button>
                            )}
                        </Form>
                    ) : (
                        <Button asChild>
                            <Link href={accountSecurity()}>
                                <KeyRound />
                                {t('signInRules.setUp')}
                            </Link>
                        </Button>
                    )}

                    <p className="text-xs text-muted-foreground">
                        {rule === 'sso'
                            ? t('signInRules.ssoNote')
                            : t('signInRules.twoFactorNote')}
                    </p>
                </div>
            </div>
        </>
    );
}

SignInRules.layout = {
    breadcrumbs: [{ title: 'signInRules.title', href: dashboard() }],
};
