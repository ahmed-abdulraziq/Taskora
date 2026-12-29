import { Check, CheckCheck } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import {
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { useLocale } from '@/hooks/use-locale';
import type { Reach } from '@/lib/chat-receipts';
import { cn } from '@/lib/utils';
import type { Person } from '@/types';

/**
 * The mark beside the time on the viewer's own messages: one tick when
 * sent, two when everyone got it, two bright ones when everyone saw it.
 */
export function ReachMark({ reach }: { reach: Reach }) {
    const { t } = useTranslation();
    const label = t(`chat.receipts.${reach.status}`);
    const Icon = reach.status === 'sent' ? Check : CheckCheck;

    return (
        <span role="img" aria-label={label} title={label}>
            <Icon
                aria-hidden="true"
                className={cn(
                    'size-4',
                    reach.status === 'seen' && 'text-cyan-300',
                )}
            />
        </span>
    );
}

/** Who saw a message and who only got it, on top of its menu. */
export function ReachPeople({
    reach,
    people,
}: {
    reach: Reach;
    people: Person[];
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const waiting = reach.delivered.filter((id) => !reach.seen.includes(id));
    const names = (ids: number[]) =>
        new Intl.ListFormat(locale, { type: 'unit', style: 'short' }).format(
            people.filter((p) => ids.includes(p.id)).map((p) => p.name),
        );

    const line = (title: string, ids: number[]) => (
        <div className="grid gap-0.5">
            <span className="font-medium">{title}</span>
            {ids.length > 0 && (
                <span className="line-clamp-4 text-muted-foreground" dir="auto">
                    {names(ids)}
                </span>
            )}
        </div>
    );

    return (
        <>
            <DropdownMenuLabel className="grid max-w-60 gap-2 text-xs font-normal">
                {line(
                    t('chat.receipts.seenBy', {
                        seen: reach.seen.length,
                        total: reach.total,
                    }),
                    reach.seen,
                )}
                {waiting.length > 0 &&
                    line(
                        t('chat.receipts.deliveredTo', {
                            delivered: reach.delivered.length,
                            total: reach.total,
                        }),
                        waiting,
                    )}
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
        </>
    );
}
