import { Form, Head } from '@inertiajs/react';
import { useRef } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import { useShortDate } from '@/components/files/use-short-date';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/security';
import type { Props as ManagePasskeysProps } from '@/components/manage-passkeys';
import ManagePasskeys from '@/components/manage-passkeys';
import type { Props as ManageTwoFactorProps } from '@/components/manage-two-factor';
import ManageTwoFactor from '@/components/manage-two-factor';
import { useTranslation } from 'react-i18next';

type Activity = {
    id: number;
    event: string;
    data: Record<string, unknown> | null;
    ip: string | null;
    device: string | null;
    created_at: string | null;
};

// oxfmt-ignore
type Props = {
    passwordRules: string;
    hasPassword: boolean;
    activity: Activity[];
} & ManagePasskeysProps &
    ManageTwoFactorProps;

export default function Security(props: Props) {
    const { t } = useTranslation();
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    return (
        <>
            <Head title={t('settings.securitySettings')} />

            <h1 className="sr-only">{t('settings.securitySettings')}</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={
                        props.hasPassword
                            ? t('settings.updatePassword')
                            : t('security.setPassword')
                    }
                    description={
                        props.hasPassword
                            ? t('settings.updatePasswordDescription')
                            : t('security.setPasswordDescription')
                    }
                />

                <Form
                    {...SecurityController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    resetOnError={[
                        'password',
                        'password_confirmation',
                        'current_password',
                    ]}
                    resetOnSuccess
                    onError={(errors) => {
                        if (errors.password) {
                            passwordInput.current?.focus();
                        }

                        if (errors.current_password) {
                            currentPasswordInput.current?.focus();
                        }
                    }}
                    className="space-y-6"
                >
                    {({ errors, processing }) => (
                        <>
                            {props.hasPassword && (
                                <div className="grid gap-2">
                                    <Label htmlFor="current_password">
                                        {t('common.currentPassword')}
                                    </Label>

                                    <PasswordInput
                                        id="current_password"
                                        ref={currentPasswordInput}
                                        name="current_password"
                                        className="mt-1 block w-full"
                                        autoComplete="current-password"
                                        placeholder={t(
                                            'common.currentPassword',
                                        )}
                                    />

                                    <InputError
                                        message={errors.current_password}
                                    />
                                </div>
                            )}

                            <div className="grid gap-2">
                                <Label htmlFor="password">
                                    {t('common.newPassword')}
                                </Label>

                                <PasswordInput
                                    id="password"
                                    ref={passwordInput}
                                    name="password"
                                    className="mt-1 block w-full"
                                    autoComplete="new-password"
                                    placeholder={t('common.newPassword')}
                                    passwordrules={props.passwordRules}
                                />

                                <InputError message={errors.password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    {t('common.confirmPassword')}
                                </Label>

                                <PasswordInput
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    className="mt-1 block w-full"
                                    autoComplete="new-password"
                                    placeholder={t('common.confirmPassword')}
                                    passwordrules={props.passwordRules}
                                />

                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>

                            <div className="flex items-center gap-4">
                                <Button
                                    disabled={processing}
                                    data-test="update-password-button"
                                >
                                    {t('common.save')}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>

            <ManageTwoFactor
                canManageTwoFactor={props.canManageTwoFactor}
                requiresConfirmation={props.requiresConfirmation}
                twoFactorEnabled={props.twoFactorEnabled}
            />

            <ManagePasskeys
                canManagePasskeys={props.canManagePasskeys}
                passkeys={props.passkeys}
            />

            <RecentActivity activity={props.activity} />
        </>
    );
}

/**
 * Sign-ins and changes to the account (H10), newest first, so someone
 * can spot one that wasn't them.
 */
function RecentActivity({ activity }: { activity: Activity[] }) {
    const { t } = useTranslation();
    const when = useShortDate(true);

    const note = (item: Activity): string | null => {
        const data = item.data ?? {};

        if (typeof data.device === 'string') {
            return data.device;
        }

        if (data.all === true) {
            return t('security.activity.allDevices');
        }

        if (data.step === 'two_factor') {
            return t('security.activity.twoFactorStep');
        }

        if (data.remembered === true) {
            return t('security.activity.remembered');
        }

        return null;
    };

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title={t('security.activity.title')}
                description={t('security.activity.description')}
            />

            {activity.length === 0 ? (
                <p className="rounded-xl border border-dashed px-4 py-6 text-center text-sm text-muted-foreground">
                    {t('security.activity.empty')}
                </p>
            ) : (
                <ul className="divide-y rounded-xl border">
                    {activity.map((item) => {
                        const failed =
                            item.event === 'sign_in_failed' ||
                            item.event === 'locked_out';
                        const extra = note(item);
                        const where = [item.device, item.ip]
                            .filter(Boolean)
                            .join(' · ');

                        return (
                            <li
                                key={item.id}
                                className="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-3 text-sm"
                            >
                                <span
                                    className={
                                        failed
                                            ? 'font-medium text-destructive'
                                            : 'font-medium'
                                    }
                                >
                                    {t(
                                        `security.activity.events.${item.event}`,
                                    )}
                                </span>
                                {extra && (
                                    <span
                                        className="text-muted-foreground"
                                        dir="auto"
                                    >
                                        {extra}
                                    </span>
                                )}
                                <span className="ms-auto text-xs text-muted-foreground">
                                    {when(item.created_at)}
                                </span>
                                {where && (
                                    <span
                                        className="basis-full text-xs text-muted-foreground"
                                        dir="ltr"
                                    >
                                        {where}
                                    </span>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
}

Security.layout = {
    breadcrumbs: [
        {
            title: 'settings.securitySettings',
            href: edit(),
        },
    ],
};
