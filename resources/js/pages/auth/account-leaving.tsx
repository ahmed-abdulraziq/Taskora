import { Form, Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useLocale } from '@/hooks/use-locale';
import { logout } from '@/routes';
import { keep } from '@/routes/account';

const INTL_LOCALES = { ar: 'ar-EG', en: 'en-GB' } as const;
const LONG_DATE: Intl.DateTimeFormatOptions = { dateStyle: 'long' };

/**
 * Shown after signing in to an account its person asked to delete
 * (T-603): when it goes, and a way to keep it.
 */
export default function AccountLeaving({ deletesAt }: { deletesAt: string }) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const date = new Intl.DateTimeFormat(
        INTL_LOCALES[locale],
        LONG_DATE,
    ).format(new Date(deletesAt));

    return (
        <>
            <Head title={t('accountLeaving.title')} />

            <div className="space-y-6 text-center">
                <p className="text-sm text-muted-foreground">
                    {t('accountLeaving.body', { date })}
                </p>

                <Form {...keep.form()}>
                    {({ processing }) => (
                        <Button
                            className="w-full"
                            disabled={processing}
                            data-test="keep-account"
                        >
                            {processing && <Spinner />}
                            {t('accountLeaving.keep')}
                        </Button>
                    )}
                </Form>

                <TextLink href={logout()} className="mx-auto block text-sm">
                    {t('accountLeaving.signOut')}
                </TextLink>
            </div>
        </>
    );
}

AccountLeaving.layout = {
    title: 'accountLeaving.title',
    description: 'accountLeaving.description',
};
