import { Globe, Languages, Server } from 'lucide-react-native';
import { openBrowserAsync } from 'expo-web-browser';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ScrollView, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import Svg, { Path, Rect } from 'react-native-svg';
import { ApiError } from '@/api/client';
import { useAppInfo } from '@/lib/live';
import { useLocale } from '@/lib/locale';
import { useErrorText } from '@/lib/query';
import { normalizeServer } from '@/lib/server';
import { useSession } from '@/lib/session';
import { Button, Field, Shell, Text } from '@/ui/kit';

type Step = 'password' | 'code' | 'recovery';

export default function SignIn() {
    const { t } = useTranslation();
    const { locale, setLocale } = useLocale();
    const { server, signIn, signInWithBrowser } = useSession();
    const { data: info } = useAppInfo();
    const errorText = useErrorText();
    const [step, setStep] = useState<Step>('password');
    const [picking, setPicking] = useState(server === '');
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [code, setCode] = useState('');
    const [busy, setBusy] = useState(false);
    const [browsing, setBrowsing] = useState(false);
    const [error, setError] = useState<unknown>(null);
    const problem = error instanceof ApiError ? error : null;

    const go = (next: Step) => {
        setStep(next);
        setCode('');
        setError(null);
    };

    const submit = async () => {
        setBusy(true);
        setError(null);

        try {
            await signIn({
                email: email.trim(),
                password,
                ...(step === 'code' ? { code: code.trim() } : {}),
                ...(step === 'recovery' ? { recovery_code: code.trim() } : {}),
            });
        } catch (reason) {
            setBusy(false);

            // Two-factor sign-in is on: the password was right.
            if (
                step === 'password' &&
                reason instanceof ApiError &&
                reason.field('code')
            ) {
                go('code');
            } else {
                setError(reason);
            }
        }
    };

    const browse = async () => {
        setBrowsing(true);
        setError(null);

        try {
            await signInWithBrowser();
        } catch (reason) {
            setError(reason);
        }

        setBrowsing(false);
    };

    // Passkeys work there too, so the button is there with no provider.
    const providers = info?.sign_in.browser ?? [];
    const browserLabel =
        providers.length === 2
            ? t('mobile.signIn.both')
            : providers[0] === 'google'
              ? t('mobile.signIn.google')
              : providers[0] === 'microsoft'
                ? t('mobile.signIn.microsoft')
                : t('mobile.signIn.browser');

    const fieldError =
        problem?.field('email') ??
        problem?.field('code') ??
        problem?.field('recovery_code');

    return (
        <Shell>
            <SafeAreaView style={{ flex: 1 }}>
                <ScrollView
                    contentContainerStyle={{
                        flexGrow: 1,
                        justifyContent: 'center',
                        padding: 24,
                        gap: 24,
                    }}
                    keyboardShouldPersistTaps="handled"
                >
                    <View style={{ alignItems: 'center', gap: 12 }}>
                        <Svg width={64} height={64} viewBox="0 0 32 32">
                            <Rect
                                width={32}
                                height={32}
                                rx={9}
                                fill="#4f39f6"
                            />
                            <Path
                                d="M10.67 12.67h10.67M10.67 16h6.67M10.67 19.33h4"
                                stroke="#fff"
                                strokeWidth={1.6}
                                strokeLinecap="round"
                            />
                        </Svg>
                        <Text size="title">{t('app.name')}</Text>
                        <Text center color="muted" size="small">
                            {t('app.tagline')}
                        </Text>
                    </View>

                    {picking ? (
                        <ServerForm onDone={() => setPicking(false)} />
                    ) : step === 'password' ? (
                        <View style={{ gap: 14 }}>
                            <Field
                                testID="email"
                                label={t('common.email')}
                                value={email}
                                onChangeText={setEmail}
                                autoCapitalize="none"
                                autoComplete="email"
                                autoCorrect={false}
                                inputMode="email"
                                placeholder={t('common.emailPlaceholder')}
                                error={fieldError}
                                ltr
                            />
                            <Field
                                testID="password"
                                label={t('common.password')}
                                value={password}
                                onChangeText={setPassword}
                                autoComplete="current-password"
                                secureTextEntry
                                onSubmitEditing={() => void submit()}
                                ltr
                            />
                        </View>
                    ) : (
                        <View style={{ gap: 14 }}>
                            <Text color="muted" size="small">
                                {t(
                                    step === 'code'
                                        ? 'auth.twoFactor.codeDescription'
                                        : 'auth.twoFactor.recoveryDescription',
                                )}
                            </Text>
                            <Field
                                key={step}
                                label={t(
                                    step === 'code'
                                        ? 'auth.twoFactor.codeTitle'
                                        : 'auth.twoFactor.recoveryTitle',
                                )}
                                value={code}
                                onChangeText={setCode}
                                autoFocus
                                autoCapitalize="none"
                                autoComplete={
                                    step === 'code' ? 'one-time-code' : 'off'
                                }
                                inputMode={step === 'code' ? 'numeric' : 'text'}
                                error={fieldError}
                                ltr
                            />
                            <Button
                                kind="ghost"
                                label={t(
                                    step === 'code'
                                        ? 'auth.twoFactor.useRecovery'
                                        : 'auth.twoFactor.useCode',
                                )}
                                onPress={() =>
                                    go(step === 'code' ? 'recovery' : 'code')
                                }
                            />
                        </View>
                    )}

                    {!picking && (
                        <View style={{ gap: 10 }}>
                            {error !== null && !fieldError && (
                                <Text size="small" color="danger">
                                    {errorText(error)}
                                </Text>
                            )}
                            <Button
                                label={t('common.logIn')}
                                onPress={() => void submit()}
                                busy={busy}
                                disabled={
                                    email.trim() === '' ||
                                    password === '' ||
                                    (step !== 'password' && code.trim() === '')
                                }
                            />
                            {step !== 'password' ? (
                                <Button
                                    kind="ghost"
                                    label={t('common.back')}
                                    onPress={() => go('password')}
                                />
                            ) : (
                                info && (
                                    <>
                                        <Button
                                            kind="outline"
                                            icon={Globe}
                                            label={browserLabel}
                                            busy={browsing}
                                            disabled={busy}
                                            onPress={() => void browse()}
                                        />
                                        <View
                                            style={{
                                                flexDirection: 'row',
                                                justifyContent: 'space-between',
                                            }}
                                        >
                                            <Button
                                                kind="ghost"
                                                label={t('auth.login.forgot')}
                                                onPress={() =>
                                                    void openBrowserAsync(
                                                        info.links
                                                            .forgot_password,
                                                    )
                                                }
                                            />
                                            <Button
                                                kind="ghost"
                                                label={t('common.signUp')}
                                                onPress={() =>
                                                    void openBrowserAsync(
                                                        info.links.register,
                                                    )
                                                }
                                            />
                                        </View>
                                    </>
                                )
                            )}
                        </View>
                    )}
                </ScrollView>

                <View
                    style={{
                        flexDirection: 'row',
                        justifyContent: 'center',
                        gap: 8,
                        paddingHorizontal: 16,
                    }}
                >
                    <Button
                        kind="ghost"
                        icon={Languages}
                        label={t('language.switchTo')}
                        onPress={() => setLocale(locale === 'ar' ? 'en' : 'ar')}
                    />
                    {!picking && (
                        <Button
                            kind="ghost"
                            icon={Server}
                            label={t('mobile.server.short')}
                            onPress={() => setPicking(true)}
                        />
                    )}
                </View>
            </SafeAreaView>
        </Shell>
    );
}

/** Which Taskora to sign in to, checked before it is kept. */
function ServerForm({ onDone }: { onDone: () => void }) {
    const { t } = useTranslation();
    const { server, setServer } = useSession();
    const [address, setAddress] = useState(server);
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState(false);

    const save = async () => {
        setBusy(true);
        setFailed(false);

        try {
            await setServer(normalizeServer(address));
            onDone();
        } catch {
            setFailed(true);
            setBusy(false);
        }
    };

    return (
        <View style={{ gap: 14 }}>
            <Field
                testID="server"
                label={t('mobile.server.title')}
                hint={t('mobile.server.hint')}
                error={failed ? t('mobile.server.failed') : undefined}
                value={address}
                onChangeText={setAddress}
                placeholder="taskora.example.com"
                autoCapitalize="none"
                autoCorrect={false}
                inputMode="url"
                onSubmitEditing={() => void save()}
                ltr
            />
            <Button
                label={t('common.continue')}
                onPress={() => void save()}
                busy={busy}
                disabled={normalizeServer(address) === ''}
            />
            {server !== '' && (
                <Button
                    kind="ghost"
                    label={t('common.cancel')}
                    onPress={onDone}
                />
            )}
        </View>
    );
}
