import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { View } from 'react-native';
import { api } from '@/api/client';
import type { Answer, MeetingDetail } from '@/api/types';
import { ANSWER_COLORS, JoinButton, useMeetingTime } from '@/features/meetings';
import { useFormat } from '@/lib/format';
import { useNow } from '@/lib/now';
import { useAction, useApi } from '@/lib/query';
import {
    Avatar,
    Badge,
    Button,
    Card,
    Dot,
    Page,
    Row,
    Rows,
    Section,
    Text,
} from '@/ui/kit';

const ANSWERS: Answer[] = ['accepted', 'tentative', 'declined'];

export default function MeetingScreen() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const { t } = useTranslation();
    const router = useRouter();
    const format = useFormat();
    const when = useMeetingTime();
    const now = useNow();
    const query = useApi<{ data: MeetingDetail }>(`meetings/${id}`);
    const meeting = query.data?.data;
    const respond = useAction(
        (response: Answer) =>
            api(`meetings/${id}/respond`, {
                method: 'POST',
                body: { response },
            }),
        { touches: ['meetings'] },
    );
    const over = meeting && new Date(meeting.ends_at).getTime() < now;
    const open = meeting?.status === 'scheduled' && !over;

    return (
        <>
            <Stack.Screen options={{ title: t('nav.meetings') }} />
            <Page of={query}>
                {meeting && (
                    <>
                        <Card>
                            <Text size="heading">{meeting.title}</Text>
                            <Text>{when(meeting)}</Text>
                            <Text size="small" color="muted">
                                {meeting.location ??
                                    t(`meetings.providers.${meeting.provider}`)}
                            </Text>
                            {meeting.project && (
                                <View
                                    style={{
                                        flexDirection: 'row',
                                        alignItems: 'center',
                                        gap: 6,
                                    }}
                                >
                                    <Dot
                                        color={meeting.project.color}
                                        size={8}
                                    />
                                    <Text size="small" color="muted">
                                        {meeting.project.name}
                                    </Text>
                                </View>
                            )}
                            {meeting.status === 'cancelled' && (
                                <Badge
                                    color="red"
                                    label={t('meetings.cancelledBadge')}
                                />
                            )}
                            {meeting.description && (
                                <Text selectable>{meeting.description}</Text>
                            )}
                            {open && meeting.join_url && (
                                <JoinButton url={meeting.join_url} />
                            )}
                        </Card>

                        {open && meeting.my_response && (
                            <Section title={t('meetings.willYouAttend')}>
                                <View style={{ flexDirection: 'row', gap: 8 }}>
                                    {ANSWERS.map((answer) => (
                                        <Button
                                            key={answer}
                                            kind={
                                                meeting.my_response === answer
                                                    ? 'primary'
                                                    : 'outline'
                                            }
                                            label={t(
                                                `meetings.answers.${answer}`,
                                            )}
                                            style={{ flex: 1 }}
                                            disabled={respond.isPending}
                                            onPress={() =>
                                                respond.mutate(answer)
                                            }
                                        />
                                    ))}
                                </View>
                            </Section>
                        )}

                        {meeting.agenda.length > 0 && (
                            <Section title={t('meetings.fields.agenda')}>
                                <Rows>
                                    {meeting.agenda.map((item, i) => (
                                        <Row
                                            key={item.id}
                                            first={i === 0}
                                            title={item.title}
                                            end={
                                                item.duration_minutes ? (
                                                    <Text
                                                        size="small"
                                                        color="muted"
                                                    >
                                                        {t(
                                                            'meetings.minutesCount',
                                                            {
                                                                count: item.duration_minutes,
                                                            },
                                                        )}
                                                    </Text>
                                                ) : undefined
                                            }
                                        />
                                    ))}
                                </Rows>
                            </Section>
                        )}

                        {meeting.minutes && (
                            <Section title={t('meetings.minutes')}>
                                <Card>
                                    <Text selectable>{meeting.minutes}</Text>
                                </Card>
                            </Section>
                        )}
                        {meeting.decisions && (
                            <Section title={t('meetings.decisions')}>
                                <Card>
                                    <Text selectable>{meeting.decisions}</Text>
                                </Card>
                            </Section>
                        )}

                        {meeting.action_items.length > 0 && (
                            <Section title={t('meetings.actionItems')}>
                                <Rows>
                                    {meeting.action_items.map((item, i) => (
                                        <Row
                                            key={item.id}
                                            first={i === 0}
                                            title={item.title}
                                            detail={[
                                                item.assignee?.name,
                                                item.due_on &&
                                                    format.day(item.due_on),
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                            chevron={item.task !== null}
                                            onPress={
                                                item.task
                                                    ? () =>
                                                          router.push(
                                                              `/task/${item.task?.ref}`,
                                                          )
                                                    : undefined
                                            }
                                        />
                                    ))}
                                </Rows>
                            </Section>
                        )}

                        <Section
                            title={`${t('meetings.fields.attendees')} · ${t('meetings.acceptedOf', { accepted: meeting.accepted_count, count: meeting.attendee_count })}`}
                        >
                            <Rows>
                                {meeting.attendees.map((attendee, i) => (
                                    <Row
                                        key={attendee.id}
                                        first={i === 0}
                                        lead={
                                            <Avatar
                                                person={
                                                    attendee.person ?? {
                                                        name:
                                                            attendee.email ??
                                                            '?',
                                                        avatar_url: null,
                                                    }
                                                }
                                                size={30}
                                            />
                                        }
                                        title={
                                            attendee.person?.name ??
                                            attendee.email ??
                                            t('chat.formerMember')
                                        }
                                        detail={
                                            attendee.is_organizer
                                                ? t('meetings.organizer')
                                                : undefined
                                        }
                                        end={
                                            <Badge
                                                color={
                                                    ANSWER_COLORS[
                                                        attendee.response
                                                    ]
                                                }
                                                label={t(
                                                    `meetings.responses.${attendee.response}`,
                                                )}
                                            />
                                        }
                                    />
                                ))}
                            </Rows>
                        </Section>
                    </>
                )}
            </Page>
        </>
    );
}
