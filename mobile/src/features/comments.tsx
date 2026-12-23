import { Lock, MessageSquare, Trash2 } from 'lucide-react-native';
import { useTranslation } from 'react-i18next';
import { View } from 'react-native';
import { splitMentions } from '@web/lib/chat';
import { api } from '@/api/client';
import type { Comment } from '@/api/types';
import { useFormat } from '@/lib/format';
import { useAction } from '@/lib/query';
import { useTheme } from '@/lib/theme';
import { confirm } from '@/ui/confirm';
import { Avatar, Card, Empty, IconButton, Section, Text } from '@/ui/kit';
import { Attachments } from './attachments';
import { toForm } from './files';
import type { Draft } from './composer';

/** Text with its @mentions standing out. */
export function Mentions({
    text,
    names,
    color,
}: {
    text: string;
    names: string[];
    color?: 'text' | 'onPrimary';
}) {
    return (
        <Text color={color} selectable>
            {splitMentions(text, names).map((part, i) =>
                part.kind === 'mention' ? (
                    <Text key={i} weight="semibold" color={color ?? 'primary'}>
                        {part.text}
                    </Text>
                ) : (
                    part.text
                ),
            )}
        </Text>
    );
}

/** Sends a comment to a task or a project, by its comments path. */
export function useSendComment(path: string) {
    const send = useAction(
        (draft: Draft) =>
            api(path, {
                method: 'POST',
                body: toForm(
                    { body: draft.body, mention_ids: draft.mentionIds },
                    draft.photos,
                ),
            }),
        { touches: [path] },
    );

    return send.mutateAsync;
}

export function Comments({
    comments,
    path,
}: {
    comments: Comment[];
    path: string;
}) {
    const { t } = useTranslation();
    const { colors } = useTheme();
    const format = useFormat();
    const remove = useAction(
        (id: number) => api(`comments/${id}`, { method: 'DELETE' }),
        { touches: [path] },
    );

    return (
        <Section title={t('collaboration.comments.title')}>
            {comments.length === 0 && (
                <Empty
                    icon={MessageSquare}
                    text={t('collaboration.comments.empty')}
                />
            )}
            {comments.map((comment) => (
                <Card key={comment.id}>
                    <View
                        style={{
                            flexDirection: 'row',
                            alignItems: 'center',
                            gap: 10,
                        }}
                    >
                        <Avatar person={comment.author} size={30} />
                        <View style={{ flex: 1 }}>
                            <Text size="small" weight="semibold">
                                {comment.author?.name ??
                                    t('collaboration.comments.deletedUser')}
                            </Text>
                            <Text size="tiny" color="muted">
                                {format.dateTime(comment.created_at)}
                                {comment.edited &&
                                    ` · ${t('collaboration.comments.edited')}`}
                            </Text>
                        </View>
                        {comment.internal && (
                            <Lock
                                size={16}
                                color={colors.muted}
                                accessibilityLabel={t(
                                    'collaboration.comments.internal',
                                )}
                            />
                        )}
                        {comment.can.delete && (
                            <IconButton
                                icon={Trash2}
                                label={t('collaboration.comments.delete')}
                                color="muted"
                                onPress={() =>
                                    confirm(
                                        t(
                                            'collaboration.comments.confirmDelete',
                                        ),
                                        t('collaboration.comments.delete'),
                                        () => remove.mutate(comment.id),
                                    )
                                }
                            />
                        )}
                    </View>
                    {comment.body !== '' && (
                        <Mentions
                            text={comment.body}
                            names={comment.mentions.map((p) => p.name)}
                        />
                    )}
                    <Attachments files={comment.files} />
                </Card>
            ))}
        </Section>
    );
}
