import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { dashboard, login, register } from '@/routes';
import { accept } from '@/routes/invitations';
import type { CompanyRole } from '@/types';

type Props = {
    token: string;
    invitation: {
        email: string;
        role: CompanyRole;
        company: { name: string; logo_url: string | null };
        inviter: string | null;
        status: 'pending' | 'expired' | 'accepted';
        emailMatches: boolean | null;
    } | null;
};

export default function ShowInvitation({ token, invitation }: Props) {
    const { t } = useTranslation();
    const { auth, errors } = usePage<{ errors: Record<string, string> }>()
        .props;
    const [processing, setProcessing] = useState(false);

    const join = () => {
        setProcessing(true);
        router.post(
            accept.url(token),
            {},
            { onFinish: () => setProcessing(false) },
        );
    };

    let content;

    if (!invitation) {
        content = (
            <p className="text-center text-sm">{t('invitation.notFound')}</p>
        );
    } else if (invitation.status !== 'pending') {
        content = (
            <p className="text-center text-sm">
                {t(`invitation.${invitation.status}`)}
            </p>
        );
    } else {
        const params = {
            inviter: invitation.inviter,
            company: invitation.company.name,
            role: t(`roles.${invitation.role}`),
            email: invitation.email,
        };

        content = (
            <div className="grid gap-6 text-center">
                {invitation.company.logo_url && (
                    <img
                        src={invitation.company.logo_url}
                        alt=""
                        className="mx-auto size-16 rounded-xl border object-contain"
                    />
                )}
                <p className="text-sm">
                    {t(
                        invitation.inviter
                            ? 'invitation.body'
                            : 'invitation.bodyNoInviter',
                        params,
                    )}
                </p>

                {!auth.user && (
                    <div className="grid gap-3">
                        <Button asChild>
                            <Link href={login()}>
                                {t('invitation.signInToAccept', params)}
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={register()}>
                                {t('invitation.signUpToAccept', params)}
                            </Link>
                        </Button>
                    </div>
                )}

                {auth.user && invitation.emailMatches === false && (
                    <p className="text-sm text-destructive">
                        {t('invitation.wrongEmail', params)}
                    </p>
                )}

                {auth.user && invitation.emailMatches && (
                    <Button
                        onClick={join}
                        disabled={processing}
                        data-test="accept-invitation"
                    >
                        {processing && <Spinner />}
                        {t('invitation.accept')}
                    </Button>
                )}

                <InputError message={errors.invitation} />
            </div>
        );
    }

    return (
        <>
            <Head title={t('invitation.headTitle')} />
            {content}
            {auth.user && invitation?.status !== 'pending' && (
                <Button variant="ghost" className="mt-6 w-full" asChild>
                    <Link href={dashboard()}>
                        {t('invitation.goToDashboard')}
                    </Link>
                </Button>
            )}
        </>
    );
}

ShowInvitation.layout = {
    title: 'invitation.title',
};
