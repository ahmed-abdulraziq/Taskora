import { CalendarDays } from 'lucide-react-native';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import type { Meeting } from '@/api/types';
import { MeetingRows } from '@/features/meetings';
import { todayIn, useFormat } from '@/lib/format';
import { useApi } from '@/lib/query';
import { useSession } from '@/lib/session';
import { Empty, Page, Section, Segments } from '@/ui/kit';

export default function Meetings() {
    const { t } = useTranslation();
    const format = useFormat();
    const { company } = useSession();
    const [view, setView] = useState<'upcoming' | 'past'>('upcoming');
    const query = useApi<{ data: Meeting[] }>(
        view === 'past' ? 'meetings?view=past' : 'meetings',
    );
    const days = new Map<string, Meeting[]>();

    for (const meeting of query.data?.data ?? []) {
        const day = todayIn(company?.timezone, new Date(meeting.starts_at));
        days.set(day, [...(days.get(day) ?? []), meeting]);
    }

    return (
        <Page of={query}>
            <Segments
                value={view}
                onChange={setView}
                options={[
                    { value: 'upcoming', label: t('meetings.tabs.upcoming') },
                    { value: 'past', label: t('meetings.tabs.past') },
                ]}
            />
            {days.size === 0 && (
                <Empty icon={CalendarDays} text={t(`meetings.empty.${view}`)} />
            )}
            {[...days].map(([day, meetings]) => (
                <Section key={day} title={format.longDay(day)}>
                    <MeetingRows meetings={meetings} timeOnly />
                </Section>
            ))}
        </Page>
    );
}
