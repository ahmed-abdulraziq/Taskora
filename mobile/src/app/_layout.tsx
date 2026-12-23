import {
    IBMPlexSansArabic_400Regular,
    IBMPlexSansArabic_500Medium,
    IBMPlexSansArabic_600SemiBold,
    IBMPlexSansArabic_700Bold,
    useFonts,
} from '@expo-google-fonts/ibm-plex-sans-arabic';
import { PersistQueryClientProvider } from '@tanstack/react-query-persist-client';
import {
    DarkTheme,
    DefaultTheme,
    SplashScreen,
    Stack,
    ThemeProvider,
} from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import * as SystemUI from 'expo-system-ui';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { Notified } from '@/features/notified';
import { LiveProvider } from '@/lib/live';
import { LocaleProvider } from '@/lib/locale';
import {
    CACHE_AGE,
    CACHE_VERSION,
    persister,
    queryClient,
    watchPhone,
} from '@/lib/query';
import { SessionProvider, useSession } from '@/lib/session';
import { AppThemeProvider, useTheme } from '@/lib/theme';
import { FONT } from '@/ui/text';
import { ToastProvider } from '@/ui/toast';

void SplashScreen.preventAutoHideAsync();

export default function RootLayout() {
    const [fonts, fontError] = useFonts({
        IBMPlexSansArabic_400Regular,
        IBMPlexSansArabic_500Medium,
        IBMPlexSansArabic_600SemiBold,
        IBMPlexSansArabic_700Bold,
    });

    useEffect(watchPhone, []);

    // Without its font the app still reads fine in the phone's own.
    if (!fonts && !fontError) {
        return null;
    }

    return (
        <SafeAreaProvider>
            <PersistQueryClientProvider
                client={queryClient}
                persistOptions={{
                    persister,
                    maxAge: CACHE_AGE,
                    buster: CACHE_VERSION,
                }}
            >
                <AppThemeProvider>
                    <LocaleProvider>
                        <ToastProvider>
                            <SessionProvider>
                                <LiveProvider>
                                    <Navigation />
                                </LiveProvider>
                            </SessionProvider>
                        </ToastProvider>
                    </LocaleProvider>
                </AppThemeProvider>
            </PersistQueryClientProvider>
        </SafeAreaProvider>
    );
}

function Navigation() {
    const { status, company } = useSession();
    const { t } = useTranslation();
    const { dark, colors } = useTheme();
    const base = dark ? DarkTheme : DefaultTheme;

    useEffect(() => {
        if (status !== 'loading') {
            SplashScreen.hide();
        }
    }, [status]);

    useEffect(() => {
        void SystemUI.setBackgroundColorAsync(colors.surface);
    }, [colors.surface]);

    if (status === 'loading') {
        return null;
    }

    return (
        <ThemeProvider
            value={{
                ...base,
                colors: {
                    ...base.colors,
                    primary: colors.primary,
                    background: colors.surface,
                    card: colors.background,
                    text: colors.text,
                    border: colors.border,
                },
            }}
        >
            <StatusBar style={dark ? 'light' : 'dark'} />
            {status === 'in' && company && <Notified />}
            <Stack
                screenOptions={{
                    headerTitleStyle: { fontFamily: FONT.semibold },
                    headerBackButtonDisplayMode: 'minimal',
                    headerShadowVisible: false,
                    headerTintColor: colors.text,
                }}
            >
                <Stack.Protected guard={status === 'in' && company !== null}>
                    <Stack.Screen
                        name="(tabs)"
                        options={{ headerShown: false }}
                    />
                    <Stack.Screen name="task/[ref]" options={{ title: '' }} />
                    <Stack.Screen
                        name="task/new"
                        options={{
                            title: t('tasks.new'),
                            presentation: 'modal',
                        }}
                    />
                    <Stack.Screen
                        name="project/[key]"
                        options={{ title: '' }}
                    />
                    <Stack.Screen name="meeting/[id]" options={{ title: '' }} />
                    <Stack.Screen name="chat/[id]" options={{ title: '' }} />
                    <Stack.Screen
                        name="chat/new"
                        options={{
                            title: t('chat.newDirect'),
                            presentation: 'modal',
                        }}
                    />
                    <Stack.Screen
                        name="notifications"
                        options={{
                            title: t('collaboration.notifications.title'),
                        }}
                    />
                    <Stack.Screen
                        name="time"
                        options={{ title: t('time.title') }}
                    />
                    <Stack.Screen
                        name="attendance"
                        options={{ title: t('erp.attendance.views.mine') }}
                    />
                    <Stack.Screen
                        name="leave/index"
                        options={{ title: t('nav.erpLeave') }}
                    />
                    <Stack.Screen
                        name="leave/new"
                        options={{
                            title: t('erp.leave.ask'),
                            presentation: 'modal',
                        }}
                    />
                    <Stack.Screen
                        name="payslips"
                        options={{ title: t('nav.erpPayslips') }}
                    />
                    <Stack.Screen
                        name="settings"
                        options={{ title: t('common.settings') }}
                    />
                    <Stack.Screen
                        name="delete-account"
                        options={{ title: t('deleteAccount.title') }}
                    />
                </Stack.Protected>
                <Stack.Protected guard={status === 'in' && company === null}>
                    <Stack.Screen
                        name="no-company"
                        options={{ headerShown: false }}
                    />
                </Stack.Protected>
                <Stack.Protected guard={status === 'offline'}>
                    <Stack.Screen
                        name="offline"
                        options={{ headerShown: false }}
                    />
                </Stack.Protected>
                <Stack.Screen
                    name="signed-in"
                    options={{ headerShown: false, animation: 'none' }}
                />
                <Stack.Protected guard={status === 'out'}>
                    <Stack.Screen
                        name="sign-in"
                        options={{ headerShown: false }}
                    />
                </Stack.Protected>
            </Stack>
        </ThemeProvider>
    );
}
