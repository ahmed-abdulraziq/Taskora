import { CalendarX } from 'lucide-react-native';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { View } from 'react-native';
import { formatDuration } from '@web/lib/duration';
import type { AttendanceDay, AttendanceTotals } from '@/api/types';
import { ClockCard } from '@/features/attendance';
import { useMyErp } from '@/features/erp';
import { shiftMonth, todayIn, useFormat } from '@/lib/format';
import { useApi } from '@/lib/query';
import { useSession } from '@/lib/session';
import { Badge, Card, Empty, Page, Row, Rows, Text } from '@/ui/kit';
import { Stepper } from '@/ui/stepper';

const COLORS: Record<AttendanceDay['status'], string> = {
    present: 'green',
    late: 'amber',
    absent: 'red',
    leave: 'blue',
    holiday: 'purple',
    off: 'gray',
    upcoming: 'gray',
    untracked: 'gray',
};

type Month = {
    month: string;
    days: AttendanceDay[];
    totals: AttendanceTotals;
};

export default function Attendance() {
    const { t } = useTranslation();
    const format = useFormat();
    const { company } = useSession();
    const today = todayIn(company?.timezone);
    const thisMonth = today.slice(0, 7);
    const [month, setMonth] = useState(thisMonth);
    const mine = useMyErp();
    const query = useApi<{ data: Month }>(`erp/attendance?month=${month}`);
    const attendance = mine.data?.data.attendance;
    const totals = query.data?.data.totals;
    // The latest day first; days still to come say nothing yet.
    const days = (query.data?.data.days ?? [])
        .filter(
            (d) =>
                d.day <= today && !['upcoming', 'untracked'].includes(d.status),
        )
        .reverse();

    if (attendance && !attendance.enabled) {
        return (
            <Page of={mine}>
                <Empty
                    icon={CalendarX}
                    text={t('erp.attendance.offTextMember')}
                />
            </Page>
        );
    }

    return (
        <Page of={[mine, query]}>
            {attendance && <ClockCard attendance={attendance} />}
            <Stepper
                label={format.month(month)}
                back={t('mobile.previousMonth')}
                next={t('mobile.nextMonth')}
                onBack={() => setMonth(shiftMonth(month, -1))}
                onNext={
                    month < thisMonth
                        ? () => setMonth(shiftMonth(month, 1))
                        : undefined
                }
            />
            {totals && (
                <Card style={{ flexDirection: 'row' }}>
                    <Total
                        label={t('erp.attendance.present')}
                        value={format.number(totals.present)}
                    />
                    <Total
                        label={t('erp.attendance.late')}
                        value={format.number(totals.late)}
                    />
                    <Total
                        label={t('erp.attendance.absent')}
                        value={format.number(totals.absent)}
                    />
                    <Total
                        label={t('erp.attendance.hours')}
                        value={formatDuration(totals.seconds)}
                    />
                </Card>
            )}
            {days.length === 0 ? (
                <Empty icon={CalendarX} text={t('erp.attendance.empty')} />
            ) : (
                <Rows>
                    {days.map((day, i) => (
                        <Row
                            key={day.day}
                            first={i === 0}
                            title={format.longDay(day.day)}
                            detail={day.entries
                                .map((e) =>
                                    t('erp.attendance.times', {
                                        in: e.in,
                                        out:
                                            e.out ??
                                            t(
                                                e.forgotten
                                                    ? 'erp.attendance.noOut'
                                                    : 'erp.attendance.now',
                                            ),
                                    }),
                                )
                                .join('، ')}
                            end={
                                <View
                                    style={{ alignItems: 'flex-end', gap: 4 }}
                                >
                                    <Badge
                                        color={COLORS[day.status]}
                                        label={t(
                                            `erp.attendance.states.${day.status}`,
                                        )}
                                    />
                                    {day.seconds > 0 && (
                                        <Text size="tiny" color="muted">
                                            {formatDuration(day.seconds)}
                                        </Text>
                                    )}
                                </View>
                            }
                        />
                    ))}
                </Rows>
            )}
        </Page>
    );
}

function Total({ label, value }: { label: string; value: string }) {
    return (
        <View style={{ flex: 1, gap: 2 }}>
            <Text weight="semibold">{value}</Text>
            <Text size="tiny" color="muted">
                {label}
            </Text>
        </View>
    );
}
