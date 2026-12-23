import { useRouter } from 'expo-router';
import { Tabs } from 'expo-router/js-tabs';
import {
    Bell,
    CalendarDays,
    House,
    ListTodo,
    Menu,
    MessageCircle,
} from 'lucide-react-native';
import { useTranslation } from 'react-i18next';
import { View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import type { Chat, NoticePage } from '@/api/types';
import { usePolling } from '@/lib/live';
import { useApi } from '@/lib/query';
import { useSession } from '@/lib/session';
import { useTheme } from '@/lib/theme';
import { IconButton } from '@/ui/kit';
import { FONT } from '@/ui/text';

export default function TabsLayout() {
    const { t } = useTranslation();
    const { colors } = useTheme();
    const { company } = useSession();
    const insets = useSafeAreaInsets();
    const polling = usePolling();
    const chats = useApi<{ data: Chat[] }>('chat', { every: polling });
    const unread =
        chats.data?.data.reduce(
            (sum, chat) => sum + (chat.muted ? 0 : chat.unread),
            0,
        ) ?? 0;

    return (
        <Tabs
            screenOptions={{
                headerTitleAlign: 'left',
                headerTitleStyle: { fontFamily: FONT.bold, fontSize: 20 },
                headerShadowVisible: false,
                headerRight: () => <BellButton />,
                tabBarLabelStyle: {
                    fontFamily: FONT.medium,
                    fontSize: 11,
                    lineHeight: 18,
                },
                tabBarStyle: { height: 60 + insets.bottom },
                tabBarActiveTintColor: colors.primary,
                tabBarInactiveTintColor: colors.muted,
                tabBarBadgeStyle: {
                    backgroundColor: colors.primary,
                    color: colors.onPrimary,
                },
            }}
        >
            <Tabs.Screen
                name="index"
                options={{
                    title: company?.name,
                    tabBarLabel: t('mobile.tabs.today'),
                    tabBarIcon: ({ color, size }) => (
                        <House color={color} size={size} />
                    ),
                }}
            />
            <Tabs.Screen
                name="tasks"
                options={{
                    title: t('mobile.tabs.tasks'),
                    tabBarIcon: ({ color, size }) => (
                        <ListTodo color={color} size={size} />
                    ),
                }}
            />
            <Tabs.Screen
                name="chat"
                options={{
                    title: t('nav.chat'),
                    tabBarBadge: unread > 0 ? unread : undefined,
                    tabBarIcon: ({ color, size }) => (
                        <MessageCircle color={color} size={size} />
                    ),
                }}
            />
            <Tabs.Screen
                name="meetings"
                options={{
                    title: t('nav.meetings'),
                    tabBarIcon: ({ color, size }) => (
                        <CalendarDays color={color} size={size} />
                    ),
                }}
            />
            <Tabs.Screen
                name="more"
                options={{
                    title: t('common.more'),
                    tabBarIcon: ({ color, size }) => (
                        <Menu color={color} size={size} />
                    ),
                }}
            />
        </Tabs>
    );
}

function BellButton() {
    const { t } = useTranslation();
    const router = useRouter();
    const { colors } = useTheme();
    const polling = usePolling();
    const { data } = useApi<NoticePage>('notifications', { every: polling });
    const unread = data?.unread ?? 0;

    return (
        <View style={{ marginHorizontal: 8 }}>
            <IconButton
                icon={Bell}
                label={
                    unread > 0
                        ? t('collaboration.notifications.openUnread', {
                              count: unread,
                          })
                        : t('collaboration.notifications.open')
                }
                onPress={() => router.push('/notifications')}
            />
            {unread > 0 && (
                <View
                    style={{
                        position: 'absolute',
                        top: 6,
                        end: 6,
                        width: 10,
                        height: 10,
                        borderRadius: 5,
                        borderWidth: 2,
                        borderColor: colors.background,
                        backgroundColor: colors.danger,
                    }}
                />
            )}
        </View>
    );
}
