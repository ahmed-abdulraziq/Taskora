import Constants from 'expo-constants';
import * as Device from 'expo-device';
import * as Notifications from 'expo-notifications';
import { AndroidImportance } from 'expo-notifications';
import { Platform } from 'react-native';
import { api } from '@/api/client';
import i18n from '@/i18n';

const TIMER = 'taskora-timer';

if (Platform.OS !== 'web') {
    Notifications.setNotificationHandler({
        handleNotification: async (notification) => {
            // The timer's own notification only belongs in the list.
            const quiet = notification.request.identifier === TIMER;

            return {
                shouldShowBanner: !quiet,
                shouldShowList: true,
                shouldPlaySound: false,
                shouldSetBadge: false,
            };
        },
    });
}

/** Asks once; Android needs a channel before it asks. */
async function allowed(): Promise<boolean> {
    if (Platform.OS === 'android') {
        await Promise.all([
            Notifications.setNotificationChannelAsync('default', {
                name: i18n.t('mobile.push.channel'),
                importance: AndroidImportance.DEFAULT,
            }),
            Notifications.setNotificationChannelAsync('chat', {
                name: i18n.t('chat.title'),
                importance: AndroidImportance.HIGH,
            }),
            Notifications.setNotificationChannelAsync('timer', {
                name: i18n.t('time.timer'),
                importance: AndroidImportance.LOW,
            }),
        ]);
    }

    const current = await Notifications.getPermissionsAsync();

    if (current.granted || !current.canAskAgain) {
        return current.granted;
    }

    return (await Notifications.requestPermissionsAsync()).granted;
}

/**
 * Tells the server where to push this phone's notifications (T-705). Quiet
 * when it can't: an emulator, Expo Go, a build without an EAS project, or
 * someone who said no. Everything is in the bell anyway.
 */
export async function registerPush(): Promise<void> {
    const projectId: string | undefined =
        Constants.expoConfig?.extra?.eas?.projectId ??
        Constants.easConfig?.projectId;

    if (Platform.OS === 'web' || !Device.isDevice || !projectId) {
        return;
    }

    try {
        if (await allowed()) {
            const { data } = await Notifications.getExpoPushTokenAsync({
                projectId,
            });
            await api('me/push-device', {
                method: 'PUT',
                body: { token: data, platform: Platform.OS },
            });
        }
    } catch (error) {
        console.warn('Push notifications are off:', error);
    }
}

export async function forgetPush(): Promise<void> {
    if (Platform.OS === 'web') {
        return;
    }

    await Notifications.dismissAllNotificationsAsync().catch(() => {});
}

/**
 * Keeps a notification up while the timer runs, so it isn't forgotten with
 * the app closed (T-704). Android only: iOS has no lasting notifications.
 */
export async function showTimer(
    timer: { title: string; body: string } | null,
): Promise<void> {
    if (Platform.OS !== 'android') {
        return;
    }

    try {
        if (!timer) {
            await Notifications.dismissNotificationAsync(TIMER);
        } else if (await allowed()) {
            await Notifications.scheduleNotificationAsync({
                identifier: TIMER,
                content: {
                    title: timer.title,
                    body: timer.body,
                    sticky: true,
                    autoDismiss: false,
                    data: { type: 'timer' },
                },
                trigger: { channelId: 'timer' },
            });
        }
    } catch (error) {
        console.warn('The timer notification did not show:', error);
    }
}

export type PushData = {
    type?: string;
    company?: string;
    project_key?: string;
    number?: number;
    meeting_id?: number;
    conversation_id?: number;
};

/** The screen a notification is about. */
export function screenFor(data: PushData): string {
    if (data.type === 'timer') {
        return '/time';
    }

    if (data.meeting_id) {
        return `/meeting/${data.meeting_id}`;
    }

    if (data.conversation_id) {
        return `/chat/${data.conversation_id}`;
    }

    if (data.project_key && data.number) {
        return `/task/${data.project_key}-${data.number}`;
    }

    return data.project_key ? `/project/${data.project_key}` : '/notifications';
}
