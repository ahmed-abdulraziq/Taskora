import { Stack, useRouter, type Href } from 'expo-router';
import { BellOff, CheckCheck } from 'lucide-react-native';
import { useTranslation } from 'react-i18next';
import { View } from 'react-native';
import { notificationText } from '@web/lib/notifications';
import { api } from '@/api/client';
import type { Notice, NoticePage } from '@/api/types';
import { useFormat } from '@/lib/format';
import { screenFor, type PushData } from '@/lib/push';
import { useAction, useApiPages } from '@/lib/query';
import { useTheme } from '@/lib/theme';
import { Button, Empty, IconButton, Page, Row, Rows, Text } from '@/ui/kit';

export default function Notifications() {
    const { t } = useTranslation();
    const router = useRouter();
    const format = useFormat();
    const { colors } = useTheme();
    const query = useApiPages<NoticePage>('notifications', (page) =>
        page.next ? `before=${encodeURIComponent(page.next)}` : null,
    );
    const notices = query.data?.pages.flatMap((page) => page.data) ?? [];
    const unread = query.data?.pages[0]?.unread ?? 0;
    const read = useAction(
        (id: string) => api(`notifications/${id}/read`, { method: 'POST' }),
        { touches: ['notifications'], silent: true },
    );
    const readAll = useAction(
        () => api('notifications/read', { method: 'POST' }),
        { touches: ['notifications'] },
    );

    const open = (notice: Notice) => {
        if (!notice.read) {
            read.mutate(notice.id);
        }

        const screen = screenFor(notice.data as PushData);

        if (screen !== '/notifications') {
            router.push(screen as Href);
        }
    };

    return (
        <>
            <Stack.Screen
                options={{
                    headerRight: () =>
                        unread > 0 ? (
                            <IconButton
                                icon={CheckCheck}
                                label={t(
                                    'collaboration.notifications.markAllRead',
                                )}
                                color="primary"
                                disabled={readAll.isPending}
                                onPress={() => readAll.mutate()}
                            />
                        ) : null,
                }}
            />
            <Page of={query}>
                {notices.length === 0 ? (
                    <Empty
                        icon={BellOff}
                        text={t('collaboration.notifications.empty')}
                    />
                ) : (
                    <Rows>
                        {notices.map((notice, i) => {
                            const { line, detail } = notificationText(
                                t,
                                notice,
                                format.dateOrTime,
                            );

                            return (
                                <Row
                                    key={notice.id}
                                    first={i === 0}
                                    lines={3}
                                    lead={
                                        <View
                                            style={{
                                                width: 8,
                                                height: 8,
                                                borderRadius: 4,
                                                backgroundColor: notice.read
                                                    ? 'transparent'
                                                    : colors.primary,
                                            }}
                                        />
                                    }
                                    title={line}
                                    detail={detail}
                                    end={
                                        <Text size="tiny" color="muted">
                                            {format.recent(notice.created_at)}
                                        </Text>
                                    }
                                    onPress={() => open(notice)}
                                />
                            );
                        })}
                    </Rows>
                )}
                {query.hasNextPage && (
                    <Button
                        kind="outline"
                        label={t('collaboration.notifications.older')}
                        busy={query.isFetchingNextPage}
                        onPress={() => void query.fetchNextPage()}
                    />
                )}
            </Page>
        </>
    );
}
