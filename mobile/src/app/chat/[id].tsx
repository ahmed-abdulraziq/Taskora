import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { SmilePlus, Trash2 } from 'lucide-react-native';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    ActivityIndicator,
    FlatList,
    Pressable,
    StyleSheet,
    View,
} from 'react-native';
import {
    formatClock,
    formatDay,
    mentionsRoom,
    personColor,
    placeMessage,
} from '@web/lib/chat';
import { api } from '@/api/client';
import type { ChatDetail, Message, MessagePage } from '@/api/types';
import { Attachments } from '@/features/attachments';
import { Mentions } from '@/features/comments';
import { Composer, type Draft } from '@/features/composer';
import { toForm } from '@/features/files';
import { useLocale } from '@/lib/locale';
import { useLive, usePolling } from '@/lib/live';
import { refresh, useAction, useApi, useApiPages } from '@/lib/query';
import { useSession } from '@/lib/session';
import { useTheme } from '@/lib/theme';
import { confirm } from '@/ui/confirm';
import {
    Avatar,
    Empty,
    Failed,
    Loading,
    Row,
    Rows,
    Sheet,
    Shell,
    Text,
} from '@/ui/kit';

/** The ones the server takes (MessageReaction::EMOJIS). */
const REACTIONS = ['👍', '❤️', '😂', '🎉', '👀', '✅', '🙏', '🔥'];

/** A chat, or one thread in it (?thread=). */
export default function ChatScreen() {
    const { id, thread } = useLocalSearchParams<{
        id: string;
        thread?: string;
    }>();
    const { t } = useTranslation();
    const { colors } = useTheme();
    const { company, user } = useSession();
    const polling = usePolling();
    const [picked, setPicked] = useState<Message | null>(null);
    const chat = useApi<{ data: ChatDetail }>(`chat/${id}`);
    const path = `chat/${id}/messages`;
    const query = useApiPages<MessagePage>(
        // Threads are kept apart from the chat they hang on.
        thread ? `${path}?thread=${thread}` : path,
        (page) => (page.has_more ? `before=${page.messages[0]?.id}` : null),
        { every: polling },
    );
    const detail = chat.data?.data;
    // Newest first, for a list that starts at the bottom.
    const messages =
        query.data?.pages.flatMap((page) => [...page.messages].reverse()) ?? [];
    const newest = messages[0]?.id;

    useLive(company ? `company.${company.id}.chat.${id}` : null, () => {
        void refresh(company?.slug ?? null, [path]);
    });

    useEffect(() => {
        if (newest && !thread) {
            api(`chat/${id}/read`, {
                method: 'POST',
                body: { message_id: newest },
            })
                .then(() => refresh(company?.slug ?? null, ['chat']))
                .catch(() => {});
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [newest, id, thread]);

    const send = useAction(
        (draft: Draft) =>
            api(path, {
                method: 'POST',
                body: toForm(
                    {
                        body: draft.body,
                        mentions: draft.mentionIds,
                        ...(mentionsRoom(draft.body)
                            ? { mention_room: '1' }
                            : {}),
                        ...(thread ? { parent_id: thread } : {}),
                    },
                    draft.photos,
                ),
            }),
        { touches: ['chat'] },
    );
    const react = useAction(
        ({ message, emoji }: { message: Message; emoji: string }) =>
            api(`chat/messages/${message.id}/reactions`, {
                method: 'POST',
                body: { emoji },
            }),
        { touches: [path] },
    );
    const remove = useAction(
        (message: Message) =>
            api(`chat/messages/${message.id}`, { method: 'DELETE' }),
        { touches: ['chat'] },
    );

    const names = (detail?.members ?? []).map((p) => p.name);
    const others = (detail?.members ?? []).filter((p) => p.id !== user?.id);

    return (
        <Shell>
            <Stack.Screen
                options={{
                    title: thread ? t('chat.thread') : (detail?.name ?? ''),
                }}
            />
            {query.error && !query.data ? (
                <Failed error={query.error} retry={query.refetch} />
            ) : query.isPending ? (
                <Loading />
            ) : messages.length === 0 ? (
                <View style={{ flex: 1, justifyContent: 'center' }}>
                    <Empty icon={SmilePlus} text={t('chat.empty')} />
                </View>
            ) : (
                <FlatList
                    inverted
                    data={messages}
                    keyExtractor={(m) => String(m.id)}
                    keyboardShouldPersistTaps="handled"
                    contentContainerStyle={{ padding: 12 }}
                    onEndReached={() => {
                        if (query.hasNextPage && !query.isFetchingNextPage) {
                            void query.fetchNextPage();
                        }
                    }}
                    ListFooterComponent={
                        query.isFetchingNextPage ? (
                            <ActivityIndicator color={colors.primary} />
                        ) : undefined
                    }
                    renderItem={({ item, index }) => (
                        <Bubble
                            message={item}
                            previous={messages[index + 1]}
                            names={names}
                            direct={detail?.type === 'direct'}
                            onHold={() => setPicked(item)}
                            onReact={(emoji) =>
                                react.mutate({ message: item, emoji })
                            }
                        />
                    )}
                />
            )}
            {detail &&
                (detail.can.post ? (
                    <Composer
                        placeholder={
                            thread
                                ? t('chat.replyPlaceholder')
                                : t('chat.writeTo', { name: detail.name })
                        }
                        people={others}
                        onSend={send.mutateAsync}
                    />
                ) : (
                    <Text
                        center
                        size="small"
                        color="muted"
                        style={{ padding: 16 }}
                    >
                        {t(
                            detail.archived
                                ? 'chat.archivedNote'
                                : 'chat.readOnly',
                        )}
                    </Text>
                ))}
            <Sheet
                open={picked !== null}
                onClose={() => setPicked(null)}
                title={t('chat.react')}
            >
                <View style={styles.reactions}>
                    {REACTIONS.map((emoji) => (
                        <Pressable
                            key={emoji}
                            accessibilityRole="button"
                            accessibilityLabel={emoji}
                            style={styles.reaction}
                            onPress={() => {
                                if (picked) {
                                    react.mutate({ message: picked, emoji });
                                }

                                setPicked(null);
                            }}
                        >
                            <Text style={{ fontSize: 24, lineHeight: 34 }}>
                                {emoji}
                            </Text>
                        </Pressable>
                    ))}
                </View>
                {picked && (
                    <Actions
                        message={picked}
                        inThread={Boolean(thread)}
                        onClose={() => setPicked(null)}
                        onDelete={() => remove.mutate(picked)}
                    />
                )}
            </Sheet>
        </Shell>
    );
}

function Actions({
    message,
    inThread,
    onClose,
    onDelete,
}: {
    message: Message;
    inThread: boolean;
    onClose: () => void;
    onDelete: () => void;
}) {
    const { t } = useTranslation();
    const router = useRouter();

    if (inThread && !message.mine) {
        return null;
    }

    return (
        <Rows>
            {!inThread && (
                <Row
                    first
                    title={t('chat.reply')}
                    chevron
                    onPress={() => {
                        onClose();
                        router.push(
                            `/chat/${message.conversation_id}?thread=${message.id}`,
                        );
                    }}
                />
            )}
            {message.mine && (
                <Row
                    first={inThread}
                    icon={Trash2}
                    danger
                    title={t('chat.delete')}
                    onPress={() => {
                        onClose();
                        confirm(
                            t('chat.confirmDelete'),
                            t('chat.delete'),
                            onDelete,
                        );
                    }}
                />
            )}
        </Rows>
    );
}

function Bubble({
    message,
    previous,
    names,
    direct,
    onHold,
    onReact,
}: {
    message: Message;
    previous?: Message;
    names: string[];
    direct: boolean;
    onHold: () => void;
    onReact: (emoji: string) => void;
}) {
    const { t } = useTranslation();
    const router = useRouter();
    const { locale } = useLocale();
    const { colors, named } = useTheme();
    const { newDay, grouped } = placeMessage(message, previous);
    const { mine } = message;
    const showPerson = !mine && !direct;

    return (
        <View style={{ marginTop: grouped ? 2 : 10 }}>
            {newDay && (
                <Text center size="tiny" color="muted" style={styles.day}>
                    {formatDay(message.created_at, locale)}
                </Text>
            )}
            <View
                style={{
                    flexDirection: 'row',
                    justifyContent: mine ? 'flex-end' : 'flex-start',
                    gap: 8,
                }}
            >
                {showPerson &&
                    (grouped ? (
                        <View style={{ width: 30 }} />
                    ) : (
                        <Avatar person={message.user} size={30} />
                    ))}
                <View
                    style={{
                        maxWidth: '80%',
                        gap: 4,
                        alignItems: mine ? 'flex-end' : 'flex-start',
                    }}
                >
                    <Pressable
                        onLongPress={message.deleted ? undefined : onHold}
                        accessibilityHint={t('chat.react')}
                        style={[
                            styles.bubble,
                            mine
                                ? {
                                      backgroundColor: colors.primary,
                                      borderBottomEndRadius: 4,
                                  }
                                : {
                                      backgroundColor: colors.card,
                                      borderColor: colors.border,
                                      borderWidth: StyleSheet.hairlineWidth,
                                      borderBottomStartRadius: 4,
                                  },
                        ]}
                    >
                        {showPerson && !grouped && (
                            <Text
                                size="small"
                                weight="semibold"
                                style={{
                                    color: named(
                                        personColor(message.user?.id ?? 0),
                                    ).text,
                                }}
                            >
                                {message.user?.name ?? t('chat.formerMember')}
                            </Text>
                        )}
                        {message.deleted ? (
                            <Text
                                size="small"
                                color={mine ? 'onPrimary' : 'muted'}
                            >
                                {t('chat.deleted')}
                            </Text>
                        ) : (
                            message.body && (
                                <Mentions
                                    text={message.body}
                                    names={names}
                                    color={mine ? 'onPrimary' : undefined}
                                />
                            )
                        )}
                        <Attachments files={message.files} />
                        <Text
                            size="tiny"
                            color={mine ? 'onPrimary' : 'muted'}
                            style={{ opacity: 0.75 }}
                        >
                            {formatClock(message.created_at, locale)}
                            {message.edited && ` ${t('chat.edited')}`}
                        </Text>
                    </Pressable>
                    {message.tasks.map((task) => (
                        <Pressable
                            key={task.ref}
                            accessibilityRole="link"
                            onPress={() => router.push(`/task/${task.ref}`)}
                        >
                            <Text size="small" color="primary">
                                {task.ref} · {task.title}
                            </Text>
                        </Pressable>
                    ))}
                    {message.reactions.length > 0 && (
                        <View style={{ flexDirection: 'row', gap: 4 }}>
                            {message.reactions.map((r) => (
                                <Pressable
                                    key={r.emoji}
                                    accessibilityRole="button"
                                    accessibilityState={{ selected: r.mine }}
                                    onPress={() => onReact(r.emoji)}
                                    style={[
                                        styles.chip,
                                        {
                                            backgroundColor: r.mine
                                                ? colors.accent
                                                : colors.card,
                                            borderColor: r.mine
                                                ? colors.primary
                                                : colors.border,
                                        },
                                    ]}
                                >
                                    <Text size="tiny">
                                        {r.emoji} {r.count}
                                    </Text>
                                </Pressable>
                            ))}
                        </View>
                    )}
                    {message.reply_count > 0 && (
                        <Pressable
                            accessibilityRole="link"
                            onPress={() =>
                                router.push(
                                    `/chat/${message.conversation_id}?thread=${message.id}`,
                                )
                            }
                        >
                            <Text size="small" weight="medium" color="primary">
                                {t('chat.replies', {
                                    count: message.reply_count,
                                })}
                            </Text>
                        </Pressable>
                    )}
                </View>
            </View>
        </View>
    );
}

const styles = StyleSheet.create({
    day: { marginVertical: 10 },
    bubble: {
        borderRadius: 16,
        paddingHorizontal: 12,
        paddingVertical: 8,
        gap: 4,
    },
    chip: {
        borderWidth: 1,
        borderRadius: 999,
        paddingHorizontal: 8,
        paddingVertical: 2,
    },
    reactions: {
        flexDirection: 'row',
        flexWrap: 'wrap',
        justifyContent: 'space-between',
    },
    reaction: { padding: 6 },
});
