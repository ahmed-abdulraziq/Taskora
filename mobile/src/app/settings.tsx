import Constants from 'expo-constants';
import { useRouter } from 'expo-router';
import { openBrowserAsync } from 'expo-web-browser';
import { Smartphone, Trash2 } from 'lucide-react-native';
import { useTranslation } from 'react-i18next';
import { api } from '@/api/client';
import type { Device, Locale } from '@/api/types';
import { useFormat } from '@/lib/format';
import { useAppInfo } from '@/lib/live';
import { useLocale } from '@/lib/locale';
import { useAction, useApi } from '@/lib/query';
import { useSession } from '@/lib/session';
import { useTheme } from '@/lib/theme';
import { Button, Page, Row, Rows, Section, Segments, Text } from '@/ui/kit';

export default function Settings() {
    const { t } = useTranslation();
    const router = useRouter();
    const format = useFormat();
    const { locale, setLocale } = useLocale();
    const { choice, setChoice } = useTheme();
    const { server } = useSession();
    const { data: info } = useAppInfo();
    const devices = useApi<{ data: Device[] }>('me/devices');
    // Emails and pushes follow the language, so the server hears of it.
    const saveLocale = useAction((next: Locale) =>
        api('me/locale', { method: 'PATCH', body: { locale: next } }),
    );
    const signOutDevice = useAction(
        (id: number) => api(`me/devices/${id}`, { method: 'DELETE' }),
        { touches: ['me'] },
    );

    return (
        <Page of={devices}>
            <Section title={t('language.label')}>
                <Segments<Locale>
                    value={locale}
                    onChange={(next) => {
                        setLocale(next);
                        saveLocale.mutate(next);
                    }}
                    options={[
                        { value: 'ar', label: 'العربية' },
                        { value: 'en', label: 'English' },
                    ]}
                />
            </Section>
            <Section title={t('settings.appearance')}>
                <Segments
                    value={choice}
                    onChange={setChoice}
                    options={[
                        { value: 'system', label: t('settings.system') },
                        { value: 'light', label: t('settings.light') },
                        { value: 'dark', label: t('settings.dark') },
                    ]}
                />
            </Section>
            <Section title={t('devices.title')}>
                <Rows>
                    {devices.data?.data.map((device, i) => (
                        <Row
                            key={device.id}
                            first={i === 0}
                            icon={Smartphone}
                            title={device.name}
                            detail={
                                device.current
                                    ? t('mobile.thisDevice')
                                    : device.last_used_at
                                      ? t('devices.lastUsed', {
                                            date: format.dateTime(
                                                device.last_used_at,
                                            ),
                                        })
                                      : t('devices.neverUsed')
                            }
                            end={
                                device.current ? undefined : (
                                    <Button
                                        kind="ghost"
                                        label={t('devices.signOut')}
                                        disabled={signOutDevice.isPending}
                                        onPress={() =>
                                            signOutDevice.mutate(device.id)
                                        }
                                    />
                                )
                            }
                        />
                    ))}
                </Rows>
            </Section>
            <Rows>
                {info && (
                    <>
                        <Row
                            first
                            title={t('mobile.privacy')}
                            chevron
                            onPress={() =>
                                void openBrowserAsync(info.links.privacy)
                            }
                        />
                        <Row
                            title={t('mobile.terms')}
                            chevron
                            onPress={() =>
                                void openBrowserAsync(info.links.terms)
                            }
                        />
                    </>
                )}
                <Row
                    first={!info}
                    icon={Trash2}
                    danger
                    title={t('deleteAccount.title')}
                    onPress={() => router.push('/delete-account')}
                />
            </Rows>
            <Text center size="tiny" color="muted">
                {t('app.name')} {Constants.expoConfig?.version} · {server}
            </Text>
        </Page>
    );
}
