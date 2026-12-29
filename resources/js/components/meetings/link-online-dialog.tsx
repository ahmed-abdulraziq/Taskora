import { router, useForm, usePage } from '@inertiajs/react';
import { Video } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useLocale } from '@/hooks/use-locale';
import { formatWhen } from '@/lib/meetings';
import { cn } from '@/lib/utils';
import { link } from '@/routes/meetings/online';
import type { OnlineCandidate, OnlineProvider } from '@/types';

// What each service's join links look like.
const LINK_HINTS: Record<OnlineProvider, string> = {
    teams: 'https://teams.microsoft.com/l/meetup-join/…',
    google_meet: 'https://meet.google.com/abc-mnop-xyz',
};

const FALLBACK: OnlineProvider = 'teams';

/**
 * Links a meeting already made in Teams or Google Meet (T-309): pick one
 * of the organizer accounts' meetings that day, or paste its join link.
 * The link says which service it is on.
 */
export function LinkOnlineDialog({
    meetingId,
    services,
    timezone,
    open,
    onOpenChange,
}: {
    meetingId: number;
    services: OnlineProvider[];
    timezone: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const candidates = usePage<{ onlineCandidates?: OnlineCandidate[] }>().props
        .onlineCandidates;
    const [loading, setLoading] = useState(false);
    const form = useForm({ join_url: '' });
    const names = services
        .map((service) => t(`meetings.providers.${service}`))
        .join(' / ');

    useEffect(() => {
        if (!open) {
            return;
        }

        setLoading(true);
        router.reload({
            only: ['onlineCandidates'],
            onFinish: () => setLoading(false),
        });
    }, [open]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(link.url({ meeting: meetingId }), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onOpenChange(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>
                            {t('meetings.online.linkTitle')}
                        </DialogTitle>
                        <DialogDescription>
                            {t('meetings.online.linkIntro', {
                                services: names,
                            })}
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-2">
                        <p className="text-sm font-medium">
                            {t('meetings.online.thatDay')}
                        </p>
                        {loading ? (
                            <Spinner />
                        ) : candidates && candidates.length > 0 ? (
                            <ul className="grid gap-1.5">
                                {candidates.map((c) => (
                                    <li key={`${c.provider}-${c.join_url}`}>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                form.setData(
                                                    'join_url',
                                                    c.join_url,
                                                )
                                            }
                                            aria-pressed={
                                                form.data.join_url ===
                                                c.join_url
                                            }
                                            className={cn(
                                                'flex w-full items-center gap-2 rounded-lg border px-3 py-2 text-start text-sm hover:bg-muted',
                                                form.data.join_url ===
                                                    c.join_url &&
                                                    'border-primary bg-primary/5',
                                            )}
                                        >
                                            <Video className="size-4 shrink-0 text-muted-foreground" />
                                            <span
                                                className="min-w-0 flex-1 truncate"
                                                dir="auto"
                                            >
                                                {c.title ||
                                                    t(
                                                        'meetings.online.untitled',
                                                    )}
                                            </span>
                                            {services.length > 1 && (
                                                <span className="rounded bg-muted px-1.5 py-0.5 text-xs text-muted-foreground">
                                                    {t(
                                                        `meetings.providers.${c.provider}`,
                                                    )}
                                                </span>
                                            )}
                                            {c.starts_at && (
                                                <span className="text-xs text-muted-foreground">
                                                    {formatWhen(
                                                        c.starts_at,
                                                        timezone,
                                                        locale,
                                                        false,
                                                    )}
                                                </span>
                                            )}
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                {t('meetings.online.noneThatDay')}
                            </p>
                        )}
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="online-link">
                            {t('meetings.online.pasteLink')}
                        </Label>
                        <Input
                            id="online-link"
                            dir="ltr"
                            type="url"
                            value={form.data.join_url}
                            onChange={(e) =>
                                form.setData('join_url', e.target.value)
                            }
                            placeholder={LINK_HINTS[services[0] ?? FALLBACK]}
                        />
                        <InputError message={form.errors.join_url} />
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            {t('common.cancel')}
                        </Button>
                        <Button
                            type="submit"
                            disabled={
                                form.processing || form.data.join_url === ''
                            }
                        >
                            {form.processing && <Spinner />}
                            {t('meetings.online.link')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
