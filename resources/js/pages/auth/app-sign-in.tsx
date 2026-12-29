import { Form, Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { change, store } from '@/routes/app-sign-in';

type Props = {
    ask: { challenge: string; state: string; redirect: string };
    account: { name: string; email: string };
};

/** Asks before handing this browser's sign-in to the phone app (T-702). */
export default function AppSignIn({ ask, account }: Props) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('appSignIn.title')} />

            <div className="space-y-6 text-center">
                <div>
                    <p className="font-medium">{account.name}</p>
                    <p className="text-sm text-muted-foreground" dir="ltr">
                        {account.email}
                    </p>
                </div>

                <Form {...store.form()} transform={() => ask}>
                    {({ processing }) => (
                        <Button
                            className="w-full"
                            disabled={processing}
                            data-test="continue-in-app"
                        >
                            {processing && <Spinner />}
                            {t('appSignIn.continue')}
                        </Button>
                    )}
                </Form>

                <Form {...change.form()} transform={() => ask}>
                    {({ processing }) => (
                        <Button
                            variant="ghost"
                            className="w-full"
                            disabled={processing}
                        >
                            {t('appSignIn.change')}
                        </Button>
                    )}
                </Form>

                <p className="text-sm text-muted-foreground">
                    {t('appSignIn.warning')}
                </p>
            </div>
        </>
    );
}

AppSignIn.layout = {
    title: 'appSignIn.title',
    description: 'appSignIn.description',
};
