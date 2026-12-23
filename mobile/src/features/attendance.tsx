import { useRouter } from 'expo-router';
import { LogIn, LogOut } from 'lucide-react-native';
import { useTranslation } from 'react-i18next';
import { Pressable, View } from 'react-native';
import { formatDuration } from '@web/lib/duration';
import { api } from '@/api/client';
import type { AttendanceDay, MyErp } from '@/api/types';
import { useFormat } from '@/lib/format';
import { useAction } from '@/lib/query';
import { useSession } from '@/lib/session';
import { Button, Card, Text } from '@/ui/kit';
import { ERP_TOUCHES } from './erp';

/** Clock in or out; the time is the server's. */
export function ClockCard({
    attendance: { open, today },
}: {
    attendance: Pick<MyErp['attendance'], 'open' | 'today'>;
}) {
    const { t } = useTranslation();
    const router = useRouter();
    const format = useFormat();
    const { company } = useSession();
    const clock = useAction(
        (way: 'in' | 'out') => api(`erp/attendance/${way}`, { method: 'POST' }),
        { touches: ERP_TOUCHES },
    );

    return (
        <Card>
            <View
                style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}
            >
                <Pressable
                    style={{ flex: 1, gap: 2 }}
                    accessibilityRole="link"
                    onPress={() => router.push('/attendance')}
                >
                    <Text weight="semibold">
                        {open
                            ? t('erp.attendance.inSince', {
                                  time: format.time(
                                      open.in_at,
                                      company?.timezone,
                                  ),
                              })
                            : today && today.entries.length > 0
                              ? t('erp.attendance.outNow')
                              : t('erp.attendance.notYet')}
                    </Text>
                    {today && <TodayNote today={today} />}
                </Pressable>
                <Button
                    kind={open ? 'outline' : 'primary'}
                    icon={open ? LogOut : LogIn}
                    label={t(open ? 'erp.attendance.out' : 'erp.attendance.in')}
                    busy={clock.isPending}
                    onPress={() => clock.mutate(open ? 'out' : 'in')}
                />
            </View>
        </Card>
    );
}

function TodayNote({ today }: { today: AttendanceDay }) {
    const { t } = useTranslation();
    const text =
        today.status === 'leave'
            ? t('erp.attendance.onLeaveToday')
            : today.status === 'off'
              ? t('erp.attendance.offToday')
              : today.seconds > 0
                ? t('erp.attendance.doneToday', {
                      time: formatDuration(today.seconds),
                  })
                : null;

    return (
        text && (
            <Text size="small" color="muted">
                {text}
            </Text>
        )
    );
}
