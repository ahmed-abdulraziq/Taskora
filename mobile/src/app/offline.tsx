import { useTranslation } from 'react-i18next';
import { View } from 'react-native';
import { useSession } from '@/lib/session';
import { Button, Text } from '@/ui/kit';

/** Signed in, but the server can't be reached and nothing is kept. */
export default function Offline() {
    const { t } = useTranslation();
    const { reload, leave } = useSession();

    return (
        <View
            style={{ flex: 1, justifyContent: 'center', gap: 16, padding: 32 }}
        >
            <Text center color="muted">
                {t('mobile.errors.offline')}
            </Text>
            <Button label={t('mobile.retry')} onPress={() => void reload()} />
            <Button
                kind="ghost"
                label={t('common.logOut')}
                onPress={() => void leave()}
            />
        </View>
    );
}
