import { Link, router, usePage } from '@inertiajs/react';
import { MessagesSquare } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { UnreadCount } from '@/components/collaboration/unread-count';
import { Button } from '@/components/ui/button';
import { useChatChanges } from '@/hooks/use-live-updates';
import { index } from '@/routes/chat';

/**
 * Opens the chats from the top of every company page, with how many
 * messages are unread (T-413). It refreshes live.
 */
export function ChatButton() {
    const { t } = useTranslation();
    const { component, props } = usePage();
    const { currentCompany, chatUnread } = props;

    useChatChanges(() => {
        // The chat page keeps the count fresh itself.
        if (component !== 'chat/index') {
            router.reload({ only: ['chatUnread'] });
        }
    });

    if (!currentCompany) {
        return null;
    }

    const unread = chatUnread ?? 0;
    const label =
        unread > 0 ? t('chat.openUnread', { count: unread }) : t('nav.chat');

    return (
        <Button
            variant="ghost"
            size="icon"
            className="relative"
            aria-label={label}
            title={label}
            asChild
        >
            <Link href={index()}>
                <MessagesSquare className="size-5" />
                <UnreadCount count={unread} />
            </Link>
        </Button>
    );
}
