import { Head, router } from '@inertiajs/react';
import { CalendarCheck, CalendarX } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import AppLogo from '@/components/app-logo';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { AttendeeResponse } from '@/types';

type Props = {
    meeting: {
        title: string;
        organizer: string;
        when: string;
        where: string;
        cancelled: boolean;
        company: string;
    };
    response: Exclude<AttendeeResponse, 'pending'>;
    current: AttendeeResponse;
    series: boolean;
    action: string;
};

/**
 * Answering a meeting invite from the email link (T-310), without
 * signing in. Opening the link only shows this page; the answer is saved
 * when the person presses the button.
 */
export default function Rsvp({
    meeting,
    response,
    current,
    series,
    action,
}: Props) {
    const { t } = useTranslation();
    const [sending, setSending] = useState(false);
    const done = current === response;

    const answer = () =>
        router.post(
            action,
            {},
            {
                preserveScroll: true,
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
            },
        );

    return (
        <>
            <Head title={meeting.title} />
            <div className="min-h-svh bg-muted/40">
                <div className="mx-auto flex max-w-lg flex-col gap-6 p-4 md:p-10">
                    <header className="flex items-center gap-3">
                        <AppLogo />
                    </header>
                    <section className="space-y-4 rounded-2xl border bg-card p-6">
                        <div className="space-y-1">
                            <p className="text-sm text-muted-foreground">
                                {t('meetings.rsvp.from', {
                                    name: meeting.organizer,
                                    company: meeting.company,
                                })}
                            </p>
                            <h1 className="text-xl font-semibold" dir="auto">
                                {meeting.title}
                            </h1>
                            <p className="text-sm">{meeting.when}</p>
                            <p
                                className="text-sm text-muted-foreground"
                                dir="auto"
                            >
                                {meeting.where}
                            </p>
                        </div>

                        {meeting.cancelled ? (
                            <p className="flex items-center gap-2 text-sm text-destructive">
                                <CalendarX className="size-4" />
                                {t('meetings.rsvp.cancelled')}
                            </p>
                        ) : done ? (
                            <p className="flex items-center gap-2 text-sm text-emerald-700 dark:text-emerald-400">
                                <CalendarCheck className="size-4" />
                                {t('meetings.rsvp.saved', {
                                    answer: t(`meetings.responses.${response}`),
                                })}
                            </p>
                        ) : (
                            <div className="space-y-2">
                                {series && (
                                    <p className="text-sm text-muted-foreground">
                                        {t('meetings.rsvp.series')}
                                    </p>
                                )}
                                <Button
                                    className="w-full"
                                    disabled={sending}
                                    onClick={answer}
                                >
                                    {sending && <Spinner />}
                                    {t(`meetings.rsvp.confirm.${response}`)}
                                </Button>
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}
