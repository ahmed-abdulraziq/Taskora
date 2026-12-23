import { usePage } from '@inertiajs/react';
import { Trans, useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { privacy, terms } from '@/routes';
import { redirect } from '@/routes/social';
import type { SocialProviderOption } from '@/types';

export function ProviderIcon({
    provider,
}: {
    provider: SocialProviderOption['key'];
}) {
    if (provider === 'google') {
        return (
            <svg viewBox="0 0 24 24" className="size-4" aria-hidden="true">
                <path
                    fill="#4285F4"
                    d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 0 1-2.2 3.32v2.77h3.57c2.08-1.92 3.27-4.74 3.27-8.1z"
                />
                <path
                    fill="#34A853"
                    d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84A11 11 0 0 0 12 23z"
                />
                <path
                    fill="#FBBC05"
                    d="M5.84 14.1a6.6 6.6 0 0 1 0-4.2V7.06H2.18a11 11 0 0 0 0 9.88l3.66-2.84z"
                />
                <path
                    fill="#EA4335"
                    d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15A11 11 0 0 0 2.18 7.06l3.66 2.84C6.71 7.31 9.14 5.38 12 5.38z"
                />
            </svg>
        );
    }

    return (
        <svg viewBox="0 0 24 24" className="size-4" aria-hidden="true">
            <path fill="#F25022" d="M1 1h10.5v10.5H1z" />
            <path fill="#7FBA00" d="M12.5 1H23v10.5H12.5z" />
            <path fill="#00A4EF" d="M1 12.5h10.5V23H1z" />
            <path fill="#FFB900" d="M12.5 12.5H23V23H12.5z" />
        </svg>
    );
}

/**
 * "Continue with Google / Microsoft" buttons. Only providers whose OAuth
 * app is set up on the server are listed, so this shows nothing until then.
 */
export function SocialSignIn() {
    const { t } = useTranslation();
    const { socialProviders, errors } = usePage<{
        errors: Record<string, string>;
    }>().props;

    if (socialProviders.length === 0) {
        return errors.social ? <InputError message={errors.social} /> : null;
    }

    return (
        <div className="grid gap-3">
            {socialProviders.map((provider) => (
                <Button
                    key={provider.key}
                    variant="outline"
                    className="w-full"
                    asChild
                >
                    {/* A full page load: the browser leaves for Google/Microsoft. */}
                    <a
                        href={redirect.url(provider.key)}
                        data-test={`social-${provider.key}`}
                    >
                        <ProviderIcon provider={provider.key} />
                        {t('social.continueWith', { provider: provider.label })}
                    </a>
                </Button>
            ))}

            <InputError message={errors.social} />

            {/* A first sign-in this way makes an account (T-602). */}
            <p className="text-center text-xs text-muted-foreground">
                <Trans
                    i18nKey="social.consent"
                    components={{
                        terms: <TextLink href={terms()} />,
                        privacy: <TextLink href={privacy()} />,
                    }}
                />
            </p>

            <div className="relative text-center text-xs text-muted-foreground">
                <span className="absolute inset-x-0 top-1/2 h-px bg-border" />
                <span className="relative bg-background px-2">
                    {t('social.or')}
                </span>
            </div>
        </div>
    );
}
