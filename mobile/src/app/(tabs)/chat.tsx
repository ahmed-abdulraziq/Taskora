import { useRouter } from 'expo-router';
import { Hash, MessageCircle, Plus } from 'lucide-react-native';
import { useTranslation } from 'react-i18next';
import { View } from 'react-native';
import type { Chat } from '@/api/types';
import { useFormat } from '@/lib/format';
import { usePolling } from '@/lib/live';
import { useApi } from '@/lib/query';
import { useTheme } from '@/lib/theme';
import { Avatar, Button, Count, Empty, Page, Row, Rows, Text } from '@/ui/kit';

export default function Chats() {
    const { t } = useTranslation();
    const router = useRouter();
    const query = useApi<{ data: Chat[] }>('chat', { every: usePolling() });
    const chats = query.data?.data ?? [];

    return (
        <Page of={query}>
            <Button
                kind="outline"
                icon={Plus}
                label={t('chat.newDirect')}
                onPress={() => router.push('/chat/new')}
            />
            {chats.length === 0 ? (
                <Empty icon={MessageCircle} text={t('mobile.noChats')} />
            ) : (
                <Rows>
                    {chats.map((chat, i) => (
                        <ChatRow key={chat.id} chat={chat} first={i === 0} />
                    ))}
                </Rows>
            )}
        </Page>
    );
}

function ChatRow({ chat, first }: { chat: Chat; first: boolean }) {
    const { t } = useTranslation();
    const router = useRouter();
    const format = useFormat();
    const { colors } = useTheme();
    const last = chat.last_message;
    const [person] = chat.people;

    return (
        <Row
            first={first}
            lines={1}
            lead={
                chat.type === 'direct' && person ? (
                    <Avatar person={person} size={42} />
                ) : (
                    <View
                        style={{
                            width: 42,
                            height: 42,
                            borderRadius: 14,
                            alignItems: 'center',
                            justifyContent: 'center',
                            backgroundColor: colors.accent,
                        }}
                    >
                        <Hash size={20} color={colors.onAccent} />
                    </View>
                )
            }
            title={chat.name}
            detail={
                last ? (
                    <Text
                        size="small"
                        color={chat.unread > 0 ? 'text' : 'muted'}
                        numberOfLines={1}
                    >
                        {last.mine
                            ? t('chat.you')
                            : chat.type !== 'direct' && last.from
                              ? `${last.from}: `
                              : ''}
                        {last.text ??
                            t(
                                last.has_files
                                    ? 'chat.sentFiles'
                                    : 'chat.deleted',
                            )}
                    </Text>
                ) : undefined
            }
            end={
                <View style={{ alignItems: 'flex-end', gap: 4 }}>
                    {last && (
                        <Text size="tiny" color="muted">
                            {format.recent(last.at)}
                        </Text>
                    )}
                    <Count n={chat.unread} />
                </View>
            }
            onPress={() => router.push(`/chat/${chat.id}`)}
        />
    );
}
