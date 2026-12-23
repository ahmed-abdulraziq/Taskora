import { useRouter } from 'expo-router';
import { CalendarDays, ListTodo, Plus } from 'lucide-react-native';
import { useTranslation } from 'react-i18next';
import { View } from 'react-native';
import type { Meeting, MyTasks } from '@/api/types';
import { ClockCard } from '@/features/attendance';
import { useMyErp } from '@/features/erp';
import { MeetingRows } from '@/features/meetings';
import { TaskRows } from '@/features/tasks';
import { TimerCard, useTimer } from '@/features/timer';
import { todayIn, useFormat } from '@/lib/format';
import { usePolling } from '@/lib/live';
import { useApi } from '@/lib/query';
import { useSession } from '@/lib/session';
import { Button, Empty, Page, Section, Text } from '@/ui/kit';

/** The day at a glance: the timer, clocking in, what is due, and meetings. */
export default function Today() {
    const { t } = useTranslation();
    const router = useRouter();
    const format = useFormat();
    const { user, company } = useSession();
    const polling = usePolling();
    const tasks = useApi<{ data: MyTasks }>('my-tasks', { every: polling });
    const meetings = useApi<{ data: Meeting[] }>('meetings');
    const timer = useTimer();
    const erp = useMyErp();
    const today = todayIn(company?.timezone);
    const due = [
        ...(tasks.data?.data.overdue ?? []),
        ...(tasks.data?.data.today ?? []),
    ];
    const todays = (meetings.data?.data ?? []).filter(
        (m) =>
            m.status === 'scheduled' &&
            todayIn(company?.timezone, new Date(m.starts_at)) === today,
    );

    return (
        <Page of={[tasks, meetings]}>
            <View style={{ gap: 2 }}>
                <Text size="title">
                    {t('mobile.hello', { name: user?.name.split(' ')[0] })}
                </Text>
                <Text color="muted">{format.longDay(today)}</Text>
            </View>

            {timer.data && <TimerCard timer={timer.data} />}
            {erp.data?.data.attendance.enabled && (
                <ClockCard attendance={erp.data.data.attendance} />
            )}

            <Section
                title={t('mobile.dueTasks')}
                action={
                    <Button
                        kind="ghost"
                        icon={Plus}
                        label={t('tasks.new')}
                        style={{ minHeight: 32, paddingHorizontal: 4 }}
                        onPress={() => router.push('/task/new')}
                    />
                }
            >
                {due.length > 0 ? (
                    <TaskRows tasks={due} />
                ) : (
                    <Empty icon={ListTodo} text={t('myTasks.empty.today')} />
                )}
            </Section>

            <Section title={t('mobile.todaysMeetings')}>
                {todays.length > 0 ? (
                    <MeetingRows meetings={todays} timeOnly />
                ) : (
                    <Empty
                        icon={CalendarDays}
                        text={t('mobile.noMeetingsToday')}
                    />
                )}
            </Section>
        </Page>
    );
}
