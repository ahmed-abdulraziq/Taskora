import { useRouter } from 'expo-router';
import { Clock, Send } from 'lucide-react-native';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { View } from 'react-native';
import { formatDuration } from '@web/lib/duration';
import { api } from '@/api/client';
import type { Timesheet } from '@/api/types';
import { TimerCard, useTimer } from '@/features/timer';
import { useFormat } from '@/lib/format';
import { useAction, useApi } from '@/lib/query';
import { confirm } from '@/ui/confirm';
import {
    Badge,
    Button,
    Card,
    Dot,
    Empty,
    Page,
    Progress,
    Row,
    Rows,
    Section,
    Text,
} from '@/ui/kit';
import { Stepper } from '@/ui/stepper';

const STATUS_COLORS: Record<Timesheet['status'], string> = {
    draft: 'gray',
    submitted: 'amber',
    approved: 'green',
    rejected: 'red',
};

/** My week, as the server's timesheet has it. */
export default function Time() {
    const { t } = useTranslation();
    const router = useRouter();
    const format = useFormat();
    const [week, setWeek] = useState<string | null>(null);
    const timer = useTimer();
    const query = useApi<{ data: Timesheet }>(
        week ? `timesheet?week=${week}` : 'timesheet',
    );
    const sheet = query.data?.data;
    const submit = useAction(
        () =>
            api('timesheet/submit', {
                method: 'POST',
                body: { week: sheet?.week_start },
            }),
        { touches: ['timesheet'] },
    );
    const most = Math.max(...(sheet?.day_totals ?? []), 1);
    const last = sheet?.days.at(-1);

    return (
        <Page of={query}>
            {timer.data && <TimerCard timer={timer.data} />}
            {sheet && last && (
                <>
                    <Stepper
                        label={`${format.day(sheet.week_start)} – ${format.day(last)}`}
                        back={t('time.previousWeek')}
                        next={t('time.nextWeek')}
                        onBack={() => setWeek(sheet.previous_week)}
                        onNext={
                            sheet.today > last
                                ? () => setWeek(sheet.next_week)
                                : undefined
                        }
                    />
                    <Card>
                        <View
                            style={{
                                flexDirection: 'row',
                                alignItems: 'center',
                                justifyContent: 'space-between',
                            }}
                        >
                            <Text size="title">
                                {formatDuration(sheet.total * 60)}
                            </Text>
                            <Badge
                                color={STATUS_COLORS[sheet.status]}
                                label={t(`time.status.${sheet.status}`)}
                            />
                        </View>
                        {sheet.status === 'rejected' && sheet.review_note && (
                            <Text size="small" color="danger">
                                {t('time.sentBack', {
                                    name: sheet.reviewer?.name,
                                })}{' '}
                                {sheet.review_note}
                            </Text>
                        )}
                        {sheet.days.map((day, i) => {
                            const minutes = sheet.day_totals[i] ?? 0;

                            return (
                                <View
                                    key={day}
                                    style={{
                                        flexDirection: 'row',
                                        alignItems: 'center',
                                        gap: 10,
                                    }}
                                >
                                    <Text
                                        size="small"
                                        color={
                                            day === sheet.today
                                                ? 'primary'
                                                : 'muted'
                                        }
                                        style={{ width: 64 }}
                                        numberOfLines={1}
                                    >
                                        {format.weekday(day)}
                                    </Text>
                                    <View style={{ flex: 1 }}>
                                        <View
                                            style={{
                                                width: `${(minutes / most) * 100}%`,
                                            }}
                                        >
                                            {minutes > 0 && (
                                                <Progress
                                                    percent={100}
                                                    color="indigo"
                                                />
                                            )}
                                        </View>
                                    </View>
                                    <Text size="small" style={{ minWidth: 60 }}>
                                        {minutes > 0
                                            ? formatDuration(minutes * 60)
                                            : t('common.none')}
                                    </Text>
                                </View>
                            );
                        })}
                    </Card>

                    {sheet.rows.length === 0 ? (
                        <Empty icon={Clock} text={t('mobile.emptyWeek')} />
                    ) : (
                        <Section title={t('time.entries')}>
                            <Rows>
                                {sheet.rows.map((row, i) => (
                                    <Row
                                        key={row.task.id}
                                        first={i === 0}
                                        lead={
                                            <Dot
                                                color={row.task.project.color}
                                            />
                                        }
                                        title={row.task.title}
                                        detail={`${row.task.ref} · ${row.task.project.name}`}
                                        end={
                                            <Text size="small" weight="medium">
                                                {formatDuration(row.total * 60)}
                                            </Text>
                                        }
                                        onPress={() =>
                                            router.push(`/task/${row.task.ref}`)
                                        }
                                    />
                                ))}
                            </Rows>
                        </Section>
                    )}

                    {sheet.status === 'submitted' ||
                    sheet.status === 'approved' ? (
                        <Text center size="small" color="muted">
                            {t(`time.lockedNote.${sheet.status}`)}
                        </Text>
                    ) : (
                        sheet.total > 0 && (
                            <Button
                                icon={Send}
                                label={t('time.submit')}
                                busy={submit.isPending}
                                onPress={() =>
                                    confirm(
                                        t('time.confirmSubmit'),
                                        t('time.submit'),
                                        () => submit.mutate(),
                                    )
                                }
                            />
                        )
                    )}
                </>
            )}
        </Page>
    );
}
