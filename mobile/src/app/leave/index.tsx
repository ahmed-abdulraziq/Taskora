import { useRouter } from 'expo-router';
import { CalendarCheck, Plus } from 'lucide-react-native';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { View } from 'react-native';
import { api } from '@/api/client';
import type { Leave } from '@/api/types';
import { ERP_TOUCHES, useMyErp } from '@/features/erp';
import { useFormat } from '@/lib/format';
import { useAction, useApi } from '@/lib/query';
import { confirm } from '@/ui/confirm';
import {
    Avatar,
    Badge,
    Button,
    Card,
    Empty,
    Field,
    Page,
    Section,
    Segments,
    Sheet,
    Text,
} from '@/ui/kit';

const COLORS: Record<Leave['status'], string> = {
    submitted: 'amber',
    approved: 'green',
    rejected: 'red',
    cancelled: 'gray',
};

export default function LeaveScreen() {
    const { t } = useTranslation();
    const router = useRouter();
    const format = useFormat();
    const [view, setView] = useState<'mine' | 'review'>('mine');
    const mine = useMyErp();
    const query = useApi<{ data: Leave[] }>(`erp/leave?view=${view}`);
    const erp = mine.data?.data;
    const waiting = erp?.review.leave ?? 0;
    const leaves = query.data?.data ?? [];

    return (
        <Page of={[mine, query]}>
            {(waiting > 0 || view === 'review') && (
                <Segments
                    value={view}
                    onChange={setView}
                    options={[
                        { value: 'mine', label: t('erp.leave.views.mine') },
                        {
                            value: 'review',
                            label: `${t('erp.leave.views.review')} (${format.number(waiting)})`,
                        },
                    ]}
                />
            )}
            {view === 'mine' && (
                <>
                    <Section title={t('erp.leave.myBalance')}>
                        <Card>
                            {erp?.leave.balances.map((b) => (
                                <View
                                    key={b.type_id}
                                    style={{
                                        flexDirection: 'row',
                                        justifyContent: 'space-between',
                                        gap: 12,
                                    }}
                                >
                                    <Text weight="medium">{b.name}</Text>
                                    <Text size="small" color="muted">
                                        {b.total === null || b.left === null
                                            ? t('erp.leave.noLimit')
                                            : t('erp.leave.leftOf', {
                                                  left: format.days(b.left),
                                                  total: format.number(b.total),
                                              })}
                                    </Text>
                                </View>
                            ))}
                        </Card>
                    </Section>
                    <Button
                        icon={Plus}
                        label={t('erp.leave.ask')}
                        onPress={() => router.push('/leave/new')}
                    />
                </>
            )}
            {leaves.length === 0 ? (
                <Empty
                    icon={CalendarCheck}
                    text={t(
                        view === 'mine'
                            ? 'erp.leave.emptyTitle'
                            : 'erp.leave.nothingWaiting',
                    )}
                />
            ) : (
                leaves.map((leave) => (
                    <LeaveCard
                        key={leave.id}
                        leave={leave}
                        named={view === 'review'}
                    />
                ))
            )}
        </Page>
    );
}

function LeaveCard({ leave, named }: { leave: Leave; named: boolean }) {
    const { t } = useTranslation();
    const format = useFormat();
    const [rejecting, setRejecting] = useState(false);
    const [note, setNote] = useState('');
    const act = useAction(
        (what: 'approve' | 'reject' | 'cancel') =>
            api(`erp/leave/${leave.id}/${what}`, {
                method: 'POST',
                body: what === 'reject' ? { note: note.trim() } : {},
            }),
        { touches: ERP_TOUCHES, onDone: () => setRejecting(false) },
    );

    return (
        <Card>
            <View
                style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}
            >
                {named && <Avatar person={leave.user} size={32} />}
                <View style={{ flex: 1 }}>
                    {named && <Text weight="semibold">{leave.user?.name}</Text>}
                    <Text weight={named ? 'regular' : 'semibold'}>
                        {leave.type.name} · {format.days(leave.days)}
                    </Text>
                    <Text size="small" color="muted">
                        {leave.starts_on === leave.ends_on
                            ? format.longDay(leave.starts_on)
                            : t('erp.leave.range', {
                                  from: format.day(leave.starts_on),
                                  to: format.day(leave.ends_on),
                              })}
                        {leave.part !== 'full' &&
                            ` · ${t(`erp.leave.parts.${leave.part}`)}`}
                    </Text>
                </View>
                <Badge
                    color={COLORS[leave.status]}
                    label={t(`erp.leave.states.${leave.status}`)}
                />
            </View>
            {leave.reason && <Text size="small">{leave.reason}</Text>}
            {leave.review_note && (
                <Text size="small" color="danger">
                    {leave.review_note}
                </Text>
            )}
            {leave.can.review && (
                <View style={{ flexDirection: 'row', gap: 8 }}>
                    <Button
                        style={{ flex: 1 }}
                        label={t('erp.people.approve')}
                        busy={act.isPending && act.variables === 'approve'}
                        disabled={act.isPending}
                        onPress={() => act.mutate('approve')}
                    />
                    <Button
                        style={{ flex: 1 }}
                        kind="outline"
                        label={t('erp.people.reject')}
                        disabled={act.isPending}
                        onPress={() => setRejecting(true)}
                    />
                </View>
            )}
            {leave.can.cancel && !named && (
                <Button
                    kind="ghost"
                    label={t('erp.leave.cancel')}
                    busy={act.isPending}
                    onPress={() =>
                        confirm(
                            t('erp.leave.confirmCancel'),
                            t('erp.leave.cancel'),
                            () => act.mutate('cancel'),
                        )
                    }
                />
            )}
            <Sheet
                open={rejecting}
                onClose={() => setRejecting(false)}
                title={t('erp.leave.rejectTitle')}
            >
                <Field
                    label={t('erp.people.note')}
                    hint={t('erp.people.noteHelp')}
                    value={note}
                    onChangeText={setNote}
                    multiline
                />
                <Button
                    kind="danger"
                    label={t('erp.people.reject')}
                    busy={act.isPending}
                    disabled={note.trim() === ''}
                    onPress={() => act.mutate('reject')}
                />
            </Sheet>
        </Card>
    );
}
