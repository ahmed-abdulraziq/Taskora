import { useRouter } from 'expo-router';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { api, ApiError } from '@/api/client';
import type { Leave, LeaveType } from '@/api/types';
import { ERP_TOUCHES } from '@/features/erp';
import { todayIn, useFormat } from '@/lib/format';
import { useAction, useApi, useErrorText } from '@/lib/query';
import { useSession } from '@/lib/session';
import { DateField } from '@/ui/date-field';
import { Button, Field, Page, Picker, Segments, Select, Text } from '@/ui/kit';
import { useToast } from '@/ui/toast';

const PARTS = ['full', 'morning', 'afternoon'] as const;

export default function NewLeave() {
    const { t } = useTranslation();
    const router = useRouter();
    const toast = useToast();
    const format = useFormat();
    const errorText = useErrorText();
    const { company } = useSession();
    const today = todayIn(company?.timezone);
    const query = useApi<{ data: LeaveType[] }>('erp/leave/types');
    const types = (query.data?.data ?? []).filter((type) => !type.archived);
    const [picking, setPicking] = useState(false);
    const [typeId, setTypeId] = useState<number | null>(null);
    const [part, setPart] = useState<Leave['part']>('full');
    const [from, setFrom] = useState(today);
    const [to, setTo] = useState(today);
    const [reason, setReason] = useState('');
    const type = types.find((x) => x.id === typeId) ?? types[0];

    const save = useAction(
        () =>
            api<{ data: Leave }>('erp/leave', {
                method: 'POST',
                body: {
                    leave_type_id: type?.id,
                    starts_on: from,
                    // Half a day is one day's.
                    ends_on: part === 'full' ? to : from,
                    part,
                    reason: reason.trim() || null,
                },
            }),
        {
            touches: ERP_TOUCHES,
            silent: true,
            onDone: ({ data }) => {
                toast(t('mobile.leaveSent', { days: format.days(data.days) }));
                router.back();
            },
        },
    );
    const error = save.error instanceof ApiError ? save.error : null;
    const dayError =
        error?.field('starts_on') ??
        error?.field('ends_on') ??
        error?.field('part');

    return (
        <Page of={query} contentStyle={{ gap: 16 }}>
            <Text size="small" color="muted">
                {t('erp.leave.askHelp')}
            </Text>
            <Select
                label={t('erp.leave.type')}
                value={type?.name ?? t('common.none')}
                error={error?.field('leave_type_id')}
                onPress={() => setPicking(true)}
            />
            <Segments
                value={part}
                onChange={setPart}
                options={PARTS.map((value) => ({
                    value,
                    label: t(`erp.leave.parts.${value}`),
                }))}
            />
            <DateField
                label={t(part === 'full' ? 'erp.leave.from' : 'erp.leave.day')}
                value={from}
                onChange={(day) => {
                    if (day) {
                        setFrom(day);

                        if (to < day) {
                            setTo(day);
                        }
                    }
                }}
                error={dayError}
            />
            {part === 'full' && (
                <DateField
                    label={t('erp.leave.to')}
                    value={to}
                    min={from}
                    onChange={(day) => day && setTo(day)}
                />
            )}
            <Field
                label={t('erp.leave.reason')}
                hint={t('erp.leave.reasonHint')}
                value={reason}
                onChangeText={setReason}
                multiline
                error={error?.field('reason')}
            />
            {save.error && error?.status !== 422 && (
                <Text size="small" color="danger">
                    {errorText(save.error)}
                </Text>
            )}
            <Button
                label={t('erp.people.send')}
                busy={save.isPending}
                disabled={!type}
                onPress={() => save.mutate()}
            />
            <Picker
                open={picking}
                onClose={() => setPicking(false)}
                title={t('erp.leave.type')}
                value={type?.id}
                options={types.map((x) => ({ value: x.id, label: x.name }))}
                onPick={(id) => {
                    setTypeId(id);
                    setPicking(false);
                }}
            />
        </Page>
    );
}
