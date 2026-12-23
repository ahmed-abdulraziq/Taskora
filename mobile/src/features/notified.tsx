import {
    addNotificationResponseReceivedListener,
    clearLastNotificationResponse,
    getLastNotificationResponse,
    type NotificationResponse,
} from 'expo-notifications';
import { useRouter, type Href } from 'expo-router';
import { useEffect, useEffectEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Platform } from 'react-native';
import { useAppInfo } from '@/lib/live';
import { useFormat } from '@/lib/format';
import { registerPush, screenFor, showTimer, type PushData } from '@/lib/push';
import { useSession } from '@/lib/session';
import { useTimer } from './timer';

/**
 * Everything about the phone's notifications while someone is signed in:
 * telling the server where to push, opening what was tapped in the company
 * it is about, and the running timer's own notification.
 */
export function Notified() {
    const router = useRouter();
    const { t } = useTranslation();
    const format = useFormat();
    const { companies, company, switchCompany, user } = useSession();
    const { data: info } = useAppInfo();
    const { data: timer, isSuccess } = useTimer();
    const pushes = info?.push ?? false;

    useEffect(() => {
        if (pushes) {
            void registerPush();
        }
    }, [pushes, user?.id]);

    const open = useEffectEvent((response: NotificationResponse) => {
        const data = response.notification.request.content.data as PushData;
        clearLastNotificationResponse();

        if (data.company && data.company !== company?.slug) {
            // Someone can have left the company since.
            if (!companies.some((c) => c.slug === data.company)) {
                return;
            }

            switchCompany(data.company);
        }

        router.push(screenFor(data) as Href);
    });

    useEffect(() => {
        if (Platform.OS === 'web') {
            return;
        }

        const last = getLastNotificationResponse();

        if (last) {
            open(last);
        }

        const subscription = addNotificationResponseReceivedListener(open);

        return () => subscription.remove();
    }, []);

    const title = timer ? `${timer.task.ref} · ${timer.task.title}` : null;
    const body = timer
        ? t('mobile.timerSince', { time: format.time(timer.started_at) })
        : '';

    useEffect(() => {
        if (isSuccess) {
            void showTimer(title ? { title, body } : null);
        }
    }, [isSuccess, title, body]);

    return null;
}
