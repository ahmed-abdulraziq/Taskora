import { useRouter } from 'expo-router';
import { Video } from 'lucide-react-native';
import { useTranslation } from 'react-i18next';
import { Linking } from 'react-native';
import { formatWhen } from '@web/lib/meetings';
import type { Answer, Meeting } from '@/api/types';
import { useFormat } from '@/lib/format';
import { useLocale } from '@/lib/locale';
import { useNow } from '@/lib/now';
import { useSession } from '@/lib/session';
import { Badge, Button, Row, Rows } from '@/ui/kit';

export const ANSWER_COLORS: Record<Answer | 'pending', string> = {
    accepted: 'green',
    tentative: 'amber',
    declined: 'red',
    pending: 'gray',
};

/** Joining makes sense from a little before the start until the end. */
const EARLY = 15 * 60 * 1000;

export function canJoin(meeting: Meeting, now: number): boolean {
    return (
        meeting.join_url !== null &&
        meeting.status === 'scheduled' &&
        now >= new Date(meeting.starts_at).getTime() - EARLY &&
        now <= new Date(meeting.ends_at).getTime()
    );
}

/** Opens Teams, Meet or the browser, whichever the phone gives the link. */
export function JoinButton({ url }: { url: string }) {
    const { t } = useTranslation();

    return (
        <Button
            icon={Video}
            label={t('meetings.join')}
            onPress={() => void Linking.openURL(url)}
        />
    );
}

/** Times are the company's, like on the web. */
export function useMeetingTime() {
    const format = useFormat();
    const { company } = useSession();
    const { locale } = useLocale();
    const zone = company?.timezone ?? 'UTC';

    return (meeting: Meeting, timeOnly = false) =>
        `${
            timeOnly
                ? format.time(meeting.starts_at, zone)
                : formatWhen(meeting.starts_at, zone, locale)
        } – ${format.time(meeting.ends_at, zone)}`;
}

export function MeetingRows({
    meetings,
    timeOnly,
}: {
    meetings: Meeting[];
    timeOnly?: boolean;
}) {
    const { t } = useTranslation();
    const router = useRouter();
    const when = useMeetingTime();
    const now = useNow();

    return (
        <Rows>
            {meetings.map((meeting, i) => (
                <Row
                    key={meeting.id}
                    first={i === 0}
                    title={meeting.title}
                    detail={when(meeting, timeOnly)}
                    onPress={() => router.push(`/meeting/${meeting.id}`)}
                    end={
                        meeting.status === 'cancelled' ? (
                            <Badge
                                color="red"
                                label={t('meetings.cancelledBadge')}
                            />
                        ) : canJoin(meeting, now) && meeting.join_url ? (
                            <JoinButton url={meeting.join_url} />
                        ) : meeting.my_response ? (
                            <Badge
                                color={ANSWER_COLORS[meeting.my_response]}
                                label={t(
                                    `meetings.responses.${meeting.my_response}`,
                                )}
                            />
                        ) : undefined
                    }
                />
            ))}
        </Rows>
    );
}
