import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { api, ApiError } from '@/api/client';
import { useAction, useErrorText } from '@/lib/query';
import { useSession } from '@/lib/session';
import { confirm } from '@/ui/confirm';
import { Button, Card, Field, Page, Text } from '@/ui/kit';

/** Apple wants an account made for an app to be closable in it (T-707). */
export default function DeleteAccount() {
    const { t } = useTranslation();
    const { user, leave } = useSession();
    const errorText = useErrorText();
    const [proof, setProof] = useState('');
    // Someone who only signs in with Google or Microsoft types their email.
    const field = user?.has_password ? 'password' : 'email';
    const remove = useAction(
        () => api('me', { method: 'DELETE', body: { [field]: proof } }),
        { silent: true, onDone: () => void leave() },
    );
    const error =
        remove.error instanceof ApiError
            ? Object.values(remove.error.errors)[0]?.[0]
            : undefined;

    return (
        <Page>
            <Card>
                <Text weight="semibold">{t('deleteAccount.confirmTitle')}</Text>
                <Text size="small" color="muted">
                    {t('deleteAccount.confirmBody')}
                </Text>
            </Card>
            <Field
                key={field}
                label={t(
                    field === 'password' ? 'common.password' : 'common.email',
                )}
                value={proof}
                onChangeText={setProof}
                secureTextEntry={field === 'password'}
                autoCapitalize="none"
                autoCorrect={false}
                error={
                    error ??
                    (remove.error && errorText(remove.error)) ??
                    undefined
                }
                ltr
            />
            <Button
                kind="danger"
                label={t('deleteAccount.title')}
                busy={remove.isPending}
                disabled={proof === ''}
                onPress={() =>
                    confirm(
                        t('deleteAccount.confirmTitle'),
                        t('deleteAccount.title'),
                        () => remove.mutate(),
                    )
                }
            />
        </Page>
    );
}
