import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { SocialSignIn } from '@/components/social-sign-in';
import { Turnstile } from '@/components/turnstile';
import { login, privacy, terms } from '@/routes';
import { store } from '@/routes/register';
import { Trans, useTranslation } from 'react-i18next';

type Props = {
    passwordRules: string;
};

// Opens in a new tab, so the form keeps what was typed.
const LEGAL_LINK = 'text-foreground underline underline-offset-4';

export default function Register({ passwordRules }: Props) {
    const { t } = useTranslation();
    return (
        <>
            <Head title={t('auth.register.headTitle')} />
            <SocialSignIn />
            <Form
                {...store.form()}
                resetOnSuccess={['password', 'password_confirmation']}
                disableWhileProcessing
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="name">{t('common.name')}</Label>
                                <Input
                                    id="name"
                                    type="text"
                                    required
                                    autoFocus
                                    tabIndex={1}
                                    autoComplete="name"
                                    name="name"
                                    placeholder={t('common.fullName')}
                                />
                                <InputError
                                    message={errors.name}
                                    className="mt-2"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    {t('common.emailAddress')}
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    required
                                    tabIndex={2}
                                    autoComplete="email"
                                    name="email"
                                    placeholder={t('common.emailPlaceholder')}
                                    dir="ltr"
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">
                                    {t('common.password')}
                                </Label>
                                <PasswordInput
                                    id="password"
                                    required
                                    tabIndex={3}
                                    autoComplete="new-password"
                                    name="password"
                                    placeholder={t('common.password')}
                                    passwordrules={passwordRules}
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    {t('common.confirmPassword')}
                                </Label>
                                <PasswordInput
                                    id="password_confirmation"
                                    required
                                    tabIndex={4}
                                    autoComplete="new-password"
                                    name="password_confirmation"
                                    placeholder={t('common.confirmPassword')}
                                    passwordrules={passwordRules}
                                />
                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>

                            <div className="grid gap-2">
                                <label className="flex items-start gap-2.5 text-sm">
                                    <Checkbox
                                        id="terms"
                                        name="terms"
                                        value="1"
                                        required
                                        tabIndex={5}
                                        className="mt-0.5"
                                    />
                                    <span>
                                        <Trans
                                            i18nKey="auth.register.terms"
                                            components={{
                                                terms: (
                                                    <a
                                                        href={terms.url()}
                                                        target="_blank"
                                                        rel="noopener"
                                                        className={LEGAL_LINK}
                                                    />
                                                ),
                                                privacy: (
                                                    <a
                                                        href={privacy.url()}
                                                        target="_blank"
                                                        rel="noopener"
                                                        className={LEGAL_LINK}
                                                    />
                                                ),
                                            }}
                                        />
                                    </span>
                                </label>
                                <InputError message={errors.terms} />
                            </div>

                            <Turnstile
                                error={errors['cf-turnstile-response']}
                            />

                            <Button
                                type="submit"
                                className="mt-2 w-full"
                                tabIndex={6}
                                data-test="register-user-button"
                            >
                                {processing && <Spinner />}
                                {t('auth.register.submit')}
                            </Button>
                        </div>

                        <div className="text-center text-sm text-muted-foreground">
                            {t('auth.register.haveAccount')}{' '}
                            <TextLink href={login()} tabIndex={7}>
                                {t('common.logIn')}
                            </TextLink>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}

Register.layout = {
    title: 'auth.register.title',
    description: 'auth.register.description',
};
