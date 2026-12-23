import { openBrowserAsync } from 'expo-web-browser';
import { useTranslation } from 'react-i18next';
import { View } from 'react-native';
import { useSession } from '@/lib/session';
import { Button, Text } from '@/ui/kit';

/** Someone who signed up but isn't in a company yet; that is on the web. */
export default function NoCompany() {
    const { t } = useTranslation();
    const { server, reload, signOut } = useSession();

    return (
        <View
            style={{ flex: 1, justifyContent: 'center', gap: 16, padding: 32 }}
        >
            <Text size="heading" center>
                {t('nav.noCompany')}
            </Text>
            <Text center color="muted">
                {t('mobile.noCompany')}
            </Text>
            <Button
                label={t('mobile.openWeb')}
                onPress={() => void openBrowserAsync(`${server}/dashboard`)}
            />
            <Button
                kind="outline"
                label={t('mobile.retry')}
                onPress={() => void reload()}
            />
            <Button
                kind="ghost"
                label={t('common.logOut')}
                onPress={() => void signOut()}
            />
        </View>
    );
}
