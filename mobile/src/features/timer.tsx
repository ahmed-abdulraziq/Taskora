import { useRouter } from 'expo-router';
import { Play, Square } from 'lucide-react-native';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { View } from 'react-native';
import { formatClock } from '@web/lib/duration';
import { api } from '@/api/client';
import type { Timer } from '@/api/types';
import { usePolling } from '@/lib/live';
import { useNow } from '@/lib/now';
import { useAction, useApi } from '@/lib/query';
import { Card, Dot, IconButton, Text } from '@/ui/kit';

/** The timer kept on the server: the same one the web app shows (T-704). */
export function useTimer() {
    const polling = usePolling();
    const query = useApi<{ data: Timer | null }>('timer', {
        // The server announces no timer changes: ask, but not too often.
        every: polling === false ? 60 * 1000 : polling,
    });

    return { ...query, data: query.data?.data };
}

const TOUCHES = ['timer', 'timesheet', 'time-entries'];

export function useTimerActions() {
    const start = useAction(
        (taskId: number) =>
            api('timer', { method: 'POST', body: { task_id: taskId } }),
        { touches: TOUCHES },
    );
    const stop = useAction(() => api('timer', { method: 'DELETE' }), {
        touches: TOUCHES,
    });

    return { start, stop };
}

/**
 * Seconds on the timer, counted from the server's start time and
 * corrected for a phone whose clock is wrong.
 */
export function useClock(timer: Timer | null | undefined): number {
    const now = useNow(1, Boolean(timer));
    const [sync, setSync] = useState({ at: '', offset: 0 });

    if (timer && timer.server_time !== sync.at) {
        setSync({
            at: timer.server_time,
            offset: new Date(timer.server_time).getTime() - now,
        });
    }

    return timer
        ? Math.max(
              0,
              (now + sync.offset - new Date(timer.started_at).getTime()) / 1000,
          )
        : 0;
}

/** The running timer, with a stop button. */
export function TimerCard({ timer }: { timer: Timer }) {
    const { t } = useTranslation();
    const router = useRouter();
    const seconds = useClock(timer);
    const { stop } = useTimerActions();

    return (
        <Card>
            <View
                style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}
            >
                <View style={{ flex: 1, gap: 2 }}>
                    <Text
                        size="title"
                        weight="bold"
                        color="primary"
                        tabular
                        accessibilityLabel={`${t('time.running')} ${formatClock(seconds)}`}
                    >
                        {formatClock(seconds)}
                    </Text>
                    <View
                        style={{
                            flexDirection: 'row',
                            alignItems: 'center',
                            gap: 6,
                        }}
                    >
                        <Dot color={timer.task.project.color} size={8} />
                        <Text
                            size="small"
                            color="muted"
                            numberOfLines={1}
                            style={{ flex: 1 }}
                            onPress={() =>
                                router.push(`/task/${timer.task.ref}`)
                            }
                        >
                            {timer.task.ref} · {timer.task.title}
                        </Text>
                    </View>
                </View>
                <IconButton
                    icon={Square}
                    label={t('time.stopTimer')}
                    color="danger"
                    filled
                    disabled={stop.isPending}
                    onPress={() => stop.mutate()}
                />
            </View>
        </Card>
    );
}

/** Starts the timer on a task, or stops it there. */
export function TimerButton({ taskId }: { taskId: number }) {
    const { t } = useTranslation();
    const { data: timer } = useTimer();
    const { start, stop } = useTimerActions();
    const here = timer?.task.id === taskId;

    return (
        <IconButton
            icon={here ? Square : Play}
            label={t(here ? 'time.stopTimer' : 'time.startTimer')}
            color={here ? 'danger' : 'primary'}
            filled
            disabled={start.isPending || stop.isPending}
            onPress={() => (here ? stop.mutate() : start.mutate(taskId))}
        />
    );
}
