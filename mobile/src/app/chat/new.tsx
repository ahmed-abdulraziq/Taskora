import { useRouter } from 'expo-router';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { matchPeople } from '@web/lib/chat';
import { api } from '@/api/client';
import type { ChatDetail, Member } from '@/api/types';
import { useAction, useApiPages } from '@/lib/query';
import { useSession } from '@/lib/session';
import { Avatar, Button, Field, Page, Row, Rows, Text } from '@/ui/kit';

type MemberPage = { data: Member[]; meta: { next_cursor: string | null } };

export default function NewChat() {
    const { t } = useTranslation();
    const router = useRouter();
    const { user } = useSession();
    const [search, setSearch] = useState('');
    const query = useApiPages<MemberPage>('members', (page) =>
        page.meta.next_cursor ? `cursor=${page.meta.next_cursor}` : null,
    );
    const members = (query.data?.pages ?? [])
        .flatMap((page) => page.data)
        .filter((m) => m.status === 'active' && m.user.id !== user?.id)
        .map((m) => ({ ...m.user, job: m.job_title }));
    const people = matchPeople(members, search.trim(), members.length);
    const start = useAction(
        (id: number) =>
            api<{ data: ChatDetail }>('chat/direct', {
                method: 'POST',
                body: { user_id: id },
            }),
        {
            touches: ['chat'],
            onDone: ({ data }) => {
                router.back();
                router.push(`/chat/${data.id}`);
            },
        },
    );

    return (
        <Page of={query}>
            <Field
                value={search}
                onChangeText={setSearch}
                placeholder={t('chat.findPeople')}
                accessibilityLabel={t('chat.findPeople')}
                autoCorrect={false}
            />
            {people.length === 0 ? (
                <Text center color="muted">
                    {t('chat.noPeople')}
                </Text>
            ) : (
                <Rows>
                    {people.map((person, i) => (
                        <Row
                            key={person.id}
                            first={i === 0}
                            lead={<Avatar person={person} size={36} />}
                            title={person.name}
                            detail={person.job ?? undefined}
                            onPress={
                                start.isPending
                                    ? undefined
                                    : () => start.mutate(person.id)
                            }
                        />
                    ))}
                </Rows>
            )}
            {query.hasNextPage && (
                <Button
                    kind="outline"
                    label={t('mobile.more')}
                    busy={query.isFetchingNextPage}
                    onPress={() => void query.fetchNextPage()}
                />
            )}
        </Page>
    );
}
