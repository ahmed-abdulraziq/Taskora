import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Archive,
    Bell,
    BellOff,
    Compass,
    Hash,
    Info,
    Lock,
    MessageSquarePlus,
    MessagesSquare,
    Pin,
    Plus,
    Search,
    Settings2,
    Users,
    X,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Composer } from '@/components/chat/composer';
import {
    ChatDetailsDialog,
    ChatSettingsDialog,
    MessageTaskDialog,
    NewChatDialog,
    NewRoomDialog,
} from '@/components/chat/dialogs';
import {
    ChatAvatar,
    MessageFeed,
    MessageItem,
} from '@/components/chat/message-item';
import { PictureViewer } from '@/components/chat/pictures';
import { AvatarStack } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/hooks/use-locale';
import { formatMessageTime } from '@/lib/chat';
import { picturesOf } from '@/lib/chat-pictures';
import { moveReceipts } from '@/lib/chat-receipts';
import type { ReceiptMove } from '@/lib/chat-receipts';
import { liveUpdates } from '@/lib/echo';
import { cn } from '@/lib/utils';
import { dashboard as companyDashboard } from '@/routes/company';
import { index, join, mute } from '@/routes/chat';
import { index as olderMessages } from '@/routes/chat/messages';
import type {
    ActiveConversation,
    BrowseRoom,
    ChatMessage,
    ChatProjectOption,
    ChatReceipt,
    ChatSearchResult,
    ChatSettings,
    ConversationListItem,
    ConversationSummary,
    Person,
} from '@/types';

type Props = {
    conversations: ConversationListItem[];
    active: ActiveConversation | null;
    people: Person[];
    search: { q: string; results: ChatSearchResult[] } | null;
    browse: BrowseRoom[] | null;
    canCreateRoom: boolean;
    canManageChat: boolean;
    settings: ChatSettings | null;
    retentionChoices: number[];
    emojis: string[];
    projects: ChatProjectOption[];
    companyId: number;
};

type Query = { c?: number; thread?: number; q?: string; browse?: number };

const RELOAD_PROPS = ['conversations', 'active', 'chatUnread'];
const POLL_MS = 20_000;
const TYPING_MS = 4_000;
const TYPING_EVENT = 'typing';
const UPDATE_EVENT = '.chat.updated';
const RECEIPTS_EVENT = '.chat.receipts';
const UNSEEN = { 'X-Chat-Unseen': '1' };
const MAX_BADGE = 99;
const FEED_CLASS =
    '@container min-h-0 flex-1 overflow-x-hidden overflow-y-auto bg-muted/40 px-4 py-6 [scrollbar-width:thin] dark:bg-transparent';
const NAME_JOINER = '، ';
const DOT = ' · ';
const NAME_COLON = ': ';

function go(query: Query, replace = false) {
    router.get(
        index.url(undefined, { query }),
        {},
        { preserveScroll: true, preserveState: true, replace },
    );
}

/**
 * Keeps the page fresh: live over the socket when Reverb is set up, or
 * by polling every 20 seconds while the tab is visible when it isn't.
 * Also tracks who is online and who is typing in the open chat.
 */
function useLiveChat(companyId: number, userId: number, chatId: number | null) {
    const [online, setOnline] = useState<number[]>([]);
    const [typing, setTyping] = useState<
        Record<number, { name: string; at: number }>
    >({});
    const [moved, setMoved] = useState<ReceiptMove[]>([]);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
    const missed = useRef(false);

    const reload = useCallback(() => {
        if (timer.current) {
            clearTimeout(timer.current);
        }

        timer.current = setTimeout(() => {
            // In a background tab the messages come in, but aren't seen
            // until the person is back.
            const unseen = document.visibilityState !== 'visible';
            missed.current = unseen;
            router.reload({
                only: RELOAD_PROPS,
                headers: unseen ? UNSEEN : {},
            });
        }, 250);
    }, []);

    useEffect(() => {
        const back = () => {
            if (missed.current && document.visibilityState === 'visible') {
                reload();
            }
        };
        document.addEventListener('visibilitychange', back);

        return () => document.removeEventListener('visibilitychange', back);
    }, [reload]);

    useEffect(() => {
        const echo = liveUpdates();

        if (!echo) {
            const id = setInterval(() => {
                if (document.visibilityState === 'visible') {
                    router.reload({ only: RELOAD_PROPS });
                }
            }, POLL_MS);

            return () => clearInterval(id);
        }

        const mine = `company.${companyId}.user.${userId}`;
        const presence = `company.${companyId}.online`;
        echo.private(mine).listen(UPDATE_EVENT, reload);
        echo.join(presence)
            .here((users: Person[]) => setOnline(users.map((u) => u.id)))
            .joining((user: Person) =>
                setOnline((ids) => [...new Set([...ids, user.id])]),
            )
            .leaving((user: Person) =>
                setOnline((ids) => ids.filter((id) => id !== user.id)),
            );

        return () => {
            // The bell listens on the same channel: stop listening here,
            // without leaving it.
            echo.private(mine).stopListening(UPDATE_EVENT, reload);
            echo.leave(presence);
        };
    }, [companyId, userId, reload]);

    useEffect(() => {
        const echo = liveUpdates();
        setTyping({});
        setMoved([]);

        if (!echo || chatId === null) {
            return;
        }

        const name = `company.${companyId}.chat.${chatId}`;
        echo.private(name).listen(RECEIPTS_EVENT, (move: ReceiptMove) =>
            setMoved((list) => [
                ...list.filter((m) => m.user_id !== move.user_id),
                move,
            ]),
        );
        echo.private(name).listenForWhisper(
            TYPING_EVENT,
            (e: { id: number; name: string }) =>
                setTyping((list) => ({
                    ...list,
                    [e.id]: { name: e.name, at: Date.now() },
                })),
        );

        return () => echo.leave(name);
    }, [companyId, chatId]);

    useEffect(() => {
        const id = setInterval(() => {
            setTyping((list) => {
                const now = Date.now();
                const kept = Object.entries(list).filter(
                    ([, v]) => now - v.at < TYPING_MS,
                );

                return kept.length === Object.keys(list).length
                    ? list
                    : Object.fromEntries(kept);
            });
        }, 1000);

        return () => clearInterval(id);
    }, []);

    const lastSent = useRef(0);
    const sendTyping = useCallback(
        (me: Person) => {
            const echo = liveUpdates();

            if (
                !echo ||
                chatId === null ||
                Date.now() - lastSent.current < 2000
            ) {
                return;
            }

            lastSent.current = Date.now();
            echo.private(`company.${companyId}.chat.${chatId}`).whisper(
                TYPING_EVENT,
                { id: me.id, name: me.name },
            );
        },
        [companyId, chatId],
    );

    return {
        online,
        typing: Object.values(typing).map((v) => v.name),
        sendTyping,
        moved,
    };
}

/**
 * Chat (T-410 to T-414): direct messages, small groups and rooms, with
 * threads, mentions, reactions, pinned messages, files, task cards and
 * search. The open chat lives in the URL (?c=12&thread=34).
 */
export default function ChatPage(props: Props) {
    const { t } = useTranslation();
    const { auth } = usePage().props;
    const me: Person = {
        id: auth.user.id,
        name: auth.user.name,
        avatar_url: auth.user.avatar_url ?? null,
    };
    const { active } = props;
    const live = useLiveChat(props.companyId, me.id, active?.id ?? null);

    const [newChat, setNewChat] = useState<'direct' | 'group' | null>(null);
    const [newRoom, setNewRoom] = useState(false);
    const [details, setDetails] = useState(false);
    const [chatSettings, setChatSettings] = useState(false);
    const [taskFrom, setTaskFrom] = useState<ChatMessage | null>(null);

    const openChat = (id: number, thread?: number | null) =>
        go({ c: id, ...(thread ? { thread } : {}) });

    return (
        <>
            <Head title={active ? active.name : t('chat.title')} />
            {/* The window less the top bar, which is shorter with the sidebar
                collapsed, and the frame around the page from md up. */}
            <div className="flex h-[calc(100svh-4rem)] min-h-0 overflow-hidden group-has-data-[collapsible=icon]/sidebar-wrapper:h-[calc(100svh-3rem)] md:h-[calc(100svh-5rem)] md:group-has-data-[collapsible=icon]/sidebar-wrapper:h-[calc(100svh-4rem)]">
                <aside
                    className={cn(
                        'flex w-full shrink-0 flex-col border-e md:w-72 xl:w-80',
                        active && 'hidden md:flex',
                    )}
                >
                    <ChatList
                        {...props}
                        online={live.online}
                        onNewChat={setNewChat}
                        onNewRoom={() => setNewRoom(true)}
                        onSettings={() => setChatSettings(true)}
                        onOpen={openChat}
                    />
                </aside>

                <main
                    className={cn(
                        'flex min-w-0 flex-1 flex-col',
                        !active && 'hidden md:flex',
                    )}
                >
                    {active ? (
                        <OpenChat
                            key={active.id}
                            chat={active}
                            me={me}
                            online={live.online}
                            typing={live.typing}
                            receipts={moveReceipts(active.receipts, live.moved)}
                            onTyping={() => live.sendTyping(me)}
                            emojis={props.emojis}
                            canMakeTask={props.projects.length > 0}
                            onMakeTask={setTaskFrom}
                            onDetails={() => setDetails(true)}
                        />
                    ) : (
                        <div className="flex flex-1 flex-col items-center justify-center gap-3 p-6 text-center text-muted-foreground">
                            <MessagesSquare className="size-10" />
                            <p>{t('chat.pick')}</p>
                            <Button
                                variant="outline"
                                onClick={() => setNewChat('direct')}
                            >
                                <MessageSquarePlus />
                                {t('chat.newDirect')}
                            </Button>
                        </div>
                    )}
                </main>

                {active?.thread && (
                    <ThreadPanel
                        chat={active}
                        me={me}
                        emojis={props.emojis}
                        canMakeTask={props.projects.length > 0}
                        onMakeTask={setTaskFrom}
                    />
                )}
            </div>

            <NewChatDialog
                mode={newChat}
                people={props.people}
                onClose={() => setNewChat(null)}
            />
            <NewRoomDialog
                open={newRoom}
                people={props.people}
                onClose={() => setNewRoom(false)}
            />
            {active && (
                <ChatDetailsDialog
                    key={`details-${active.id}`}
                    open={details}
                    chat={active}
                    people={props.people}
                    viewerId={me.id}
                    onClose={() => setDetails(false)}
                />
            )}
            {props.settings && (
                <ChatSettingsDialog
                    open={chatSettings}
                    current={props.settings}
                    retentionChoices={props.retentionChoices}
                    onClose={() => setChatSettings(false)}
                />
            )}
            <MessageTaskDialog
                key={taskFrom?.id ?? 0}
                message={taskFrom}
                projects={props.projects}
                people={active?.members ?? props.people}
                onClose={() => setTaskFrom(null)}
            />
            <BrowseRoomsDialog rooms={props.browse} active={active?.id} />
        </>
    );
}

function ChatIcon({
    chat,
    online,
}: {
    chat: ConversationSummary;
    online: number[];
}) {
    if (chat.type === 'direct' && chat.people[0]) {
        return (
            <span className="relative shrink-0">
                <ChatAvatar person={chat.people[0]} className="size-9" />
                {chat.direct_user_id !== null &&
                    online.includes(chat.direct_user_id) && (
                        <span className="absolute end-0 bottom-0 size-2.5 rounded-full bg-emerald-500 ring-2 ring-background" />
                    )}
            </span>
        );
    }

    const Icon =
        chat.type === 'group'
            ? Users
            : chat.visibility === 'private'
              ? Lock
              : Hash;

    return (
        <span className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary dark:bg-primary/25 dark:text-indigo-300">
            <Icon className="size-4" />
        </span>
    );
}

function ChatList(
    props: Props & {
        online: number[];
        onNewChat: (mode: 'direct' | 'group') => void;
        onNewRoom: () => void;
        onSettings: () => void;
        onOpen: (id: number, thread?: number | null) => void;
    },
) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [q, setQ] = useState(props.search?.q ?? '');
    const activeId = props.active?.id;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        go({
            ...(activeId ? { c: activeId } : {}),
            ...(q.trim() ? { q: q.trim() } : {}),
        });
    };

    const rooms = props.conversations.filter((c) => c.type === 'room');
    const chats = props.conversations.filter((c) => c.type !== 'room');

    const section = (title: string, list: ConversationListItem[]) =>
        list.length > 0 && (
            <div className="grid grid-cols-1 gap-0.5 px-2">
                <h2 className="px-2 pt-3 pb-1 text-xs font-medium text-muted-foreground">
                    {title}
                </h2>
                {list.map((chat) => (
                    <button
                        key={chat.id}
                        type="button"
                        onClick={() => props.onOpen(chat.id)}
                        aria-current={chat.id === activeId || undefined}
                        className={cn(
                            'flex min-w-0 items-center gap-3 rounded-xl p-2 text-start',
                            chat.id === activeId
                                ? 'bg-accent'
                                : 'hover:bg-muted',
                            chat.archived && 'opacity-60',
                        )}
                    >
                        <ChatIcon chat={chat} online={props.online} />
                        <span className="grid min-w-0 flex-1 grid-cols-1 gap-0.5">
                            <span className="flex items-center gap-1">
                                <span
                                    className={cn(
                                        'truncate text-sm',
                                        chat.unread > 0
                                            ? 'font-semibold'
                                            : 'font-medium',
                                    )}
                                >
                                    <bdi>{chat.name}</bdi>
                                </span>
                                {chat.muted && (
                                    <BellOff className="size-3 shrink-0 text-muted-foreground" />
                                )}
                                {chat.archived && (
                                    <Archive className="size-3 shrink-0 text-muted-foreground" />
                                )}
                                {chat.last_message && (
                                    <span
                                        className={cn(
                                            'ms-auto shrink-0 ps-2 text-[11px]',
                                            chat.unread > 0
                                                ? 'font-medium text-primary dark:text-indigo-300'
                                                : 'text-muted-foreground',
                                        )}
                                    >
                                        {formatMessageTime(
                                            chat.last_message.at,
                                            locale,
                                        )}
                                    </span>
                                )}
                            </span>
                            {chat.last_message && (
                                <span className="flex items-center gap-2">
                                    <span className="min-w-0 flex-1 truncate text-xs text-muted-foreground">
                                        {chat.last_message.mine ? (
                                            t('chat.you')
                                        ) : chat.type !== 'direct' &&
                                          chat.last_message.from ? (
                                            <>
                                                <bdi>
                                                    {chat.last_message.from}
                                                </bdi>
                                                {NAME_COLON}
                                            </>
                                        ) : null}
                                        <bdi>
                                            {chat.last_message.text ??
                                                t('chat.sentFiles')}
                                        </bdi>
                                    </span>
                                    {chat.unread > 0 && (
                                        <span className="min-w-5 shrink-0 rounded-full bg-primary px-1.5 text-center text-[11px] leading-5 font-medium text-primary-foreground">
                                            {Math.min(chat.unread, MAX_BADGE)}
                                        </span>
                                    )}
                                </span>
                            )}
                        </span>
                    </button>
                ))}
            </div>
        );

    return (
        <>
            <div className="flex items-center gap-2 border-b p-3">
                <h1 className="me-auto text-lg font-semibold">
                    {t('chat.title')}
                </h1>
                {props.canManageChat && (
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        aria-label={t('chat.settings')}
                        onClick={props.onSettings}
                    >
                        <Settings2 className="size-4" />
                    </Button>
                )}
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button
                            size="icon"
                            className="size-8"
                            aria-label={t('chat.new')}
                        >
                            <Plus className="size-4" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem
                            onSelect={() => props.onNewChat('direct')}
                        >
                            <MessageSquarePlus />
                            {t('chat.newDirect')}
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            onSelect={() => props.onNewChat('group')}
                        >
                            <Users />
                            {t('chat.newGroup')}
                        </DropdownMenuItem>
                        {props.canCreateRoom && (
                            <DropdownMenuItem onSelect={props.onNewRoom}>
                                <Hash />
                                {t('chat.newRoom')}
                            </DropdownMenuItem>
                        )}
                        <DropdownMenuItem
                            onSelect={() =>
                                go({
                                    ...(activeId ? { c: activeId } : {}),
                                    browse: 1,
                                })
                            }
                        >
                            <Compass />
                            {t('chat.browseRooms')}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
            <form onSubmit={submit} className="relative p-3 pb-1">
                <Search className="absolute start-6 top-5.5 size-4 text-muted-foreground" />
                <Input
                    value={q}
                    onChange={(e) => setQ(e.target.value)}
                    placeholder={t('chat.searchPlaceholder')}
                    className="h-9 rounded-xl ps-9"
                    type="search"
                />
            </form>
            <div className="min-h-0 flex-1 [scrollbar-width:thin] overflow-y-auto pb-3">
                {props.search ? (
                    <SearchResults
                        search={props.search}
                        onOpen={props.onOpen}
                        onClear={() => {
                            setQ('');
                            go(activeId ? { c: activeId } : {});
                        }}
                    />
                ) : props.conversations.length === 0 ? (
                    <p className="p-4 text-sm text-muted-foreground">
                        {t('chat.noChats')}
                    </p>
                ) : (
                    <>
                        {section(t('chat.rooms'), rooms)}
                        {section(t('chat.directMessages'), chats)}
                    </>
                )}
            </div>
        </>
    );
}

function SearchResults({
    search,
    onOpen,
    onClear,
}: {
    search: { q: string; results: ChatSearchResult[] };
    onOpen: (id: number, thread?: number | null) => void;
    onClear: () => void;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();

    return (
        <div className="grid gap-1 px-1">
            <div className="flex items-center justify-between px-2 pt-1">
                <span className="text-xs text-muted-foreground">
                    {t('chat.results', { count: search.results.length })}
                </span>
                <Button
                    variant="ghost"
                    size="sm"
                    className="h-7"
                    onClick={onClear}
                >
                    <X className="size-3.5" />
                    {t('chat.clearSearch')}
                </Button>
            </div>
            {search.results.map((result) => (
                <button
                    key={result.id}
                    type="button"
                    onClick={() =>
                        onOpen(result.conversation.id, result.parent_id)
                    }
                    className="grid gap-0.5 rounded-md px-2 py-1.5 text-start hover:bg-muted"
                >
                    <span className="flex items-center gap-1 text-xs text-muted-foreground">
                        <span className="truncate font-medium">
                            {result.conversation.name}
                        </span>
                        <span aria-hidden="true">{DOT}</span>
                        <span className="truncate">{result.user?.name}</span>
                        <span className="ms-auto shrink-0">
                            {formatMessageTime(result.created_at, locale)}
                        </span>
                    </span>
                    <span className="line-clamp-2 text-sm" dir="auto">
                        {result.body}
                    </span>
                </button>
            ))}
        </div>
    );
}

function useOlderMessages(chat: ActiveConversation, threadId?: number) {
    const [older, setOlder] = useState<ChatMessage[]>([]);
    const [hasMore, setHasMore] = useState(threadId ? false : chat.has_more);
    const [loading, setLoading] = useState(false);

    /** Brings the page before a message, or null when it couldn't. */
    const load = async (before: number) => {
        setLoading(true);

        try {
            const response = await fetch(
                olderMessages.url(
                    { conversation: chat.id },
                    {
                        query: {
                            before,
                            ...(threadId ? { thread: threadId } : {}),
                        },
                    },
                ),
                {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                },
            );

            if (!response.ok) {
                return null;
            }

            const page = (await response.json()) as {
                messages: ChatMessage[];
                has_more: boolean;
            };
            setOlder((list) => [...page.messages, ...list]);
            setHasMore(page.has_more);

            return page;
        } catch {
            return null; // Offline: the button stays, to try again.
        } finally {
            setLoading(false);
        }
    };

    return { older, hasMore, loading, load };
}

function OpenChat({
    chat,
    me,
    online,
    typing,
    receipts,
    onTyping,
    emojis,
    canMakeTask,
    onMakeTask,
    onDetails,
}: {
    chat: ActiveConversation;
    me: Person;
    online: number[];
    typing: string[];
    receipts: ChatReceipt[];
    onTyping: () => void;
    emojis: string[];
    canMakeTask: boolean;
    onMakeTask: (message: ChatMessage) => void;
    onDetails: () => void;
}) {
    const { t } = useTranslation();
    const { older, hasMore, loading, load } = useOlderMessages(chat);
    const [showPinned, setShowPinned] = useState(false);
    const [picture, setPicture] = useState<number | null>(null);
    const [pinnedPicture, setPinnedPicture] = useState<number | null>(null);
    const list = useRef<HTMLDivElement>(null);
    const messages = [
        ...older.filter((m) => !chat.messages.some((n) => n.id === m.id)),
        ...chat.messages,
    ];
    const lastId = chat.messages.at(-1)?.id ?? 0;
    const others = chat.members.filter((m) => m.id !== me.id);
    const directOnline =
        chat.direct_user_id !== null && online.includes(chat.direct_user_id);

    useEffect(() => {
        const el = list.current;

        if (el) {
            el.scrollTop = el.scrollHeight;
        }
    }, [lastId]);

    /** Goes on to the last picture before the ones already here. */
    const showOlderPicture = async () => {
        const from = picture;
        let before: number | undefined = messages[0]?.id;

        while (before !== undefined) {
            const page = await load(before);
            const found = page && picturesOf(page.messages).at(-1);

            if (found) {
                // Unless the viewer was closed or moved on meanwhile.
                setPicture((now) => (now === from ? found.file.id : now));

                return;
            }

            before = page?.has_more ? page.messages[0]?.id : undefined;
        }
    };

    const openThread = (message: ChatMessage) =>
        go({ c: chat.id, thread: message.id });

    return (
        <>
            <header className="flex items-center gap-3 border-b px-4 py-2.5">
                <Button
                    variant="ghost"
                    size="icon"
                    className="size-8 md:hidden"
                    asChild
                >
                    <Link href={index.url()} aria-label={t('common.back')}>
                        <ArrowLeft className="size-4 rtl:-scale-x-100" />
                    </Link>
                </Button>
                <ChatIcon chat={chat} online={online} />
                <button
                    type="button"
                    onClick={onDetails}
                    className="min-w-0 text-start"
                >
                    <span className="block truncate font-medium" dir="auto">
                        {chat.name}
                    </span>
                    <span className="block truncate text-xs text-muted-foreground">
                        {chat.type === 'direct'
                            ? directOnline
                                ? t('chat.online')
                                : t('chat.directMessage')
                            : chat.description ||
                              t('chat.peopleCount', {
                                  count: chat.member_count,
                              })}
                    </span>
                </button>
                <div className="ms-auto flex items-center gap-1">
                    {chat.type !== 'direct' && (
                        <span className="hidden sm:block">
                            <AvatarStack people={chat.members} max={4} />
                        </span>
                    )}
                    {chat.can.join && (
                        <Button
                            size="sm"
                            onClick={() =>
                                router.post(join.url({ conversation: chat.id }))
                            }
                        >
                            {t('chat.join')}
                        </Button>
                    )}
                    {chat.pinned.length > 0 && (
                        <Button
                            variant={showPinned ? 'secondary' : 'ghost'}
                            size="icon"
                            className="size-8"
                            aria-label={t('chat.pinned')}
                            onClick={() => setShowPinned((v) => !v)}
                        >
                            <Pin className="size-4" />
                        </Button>
                    )}
                    {chat.joined && (
                        <Button
                            variant="ghost"
                            size="icon"
                            className="size-8"
                            aria-label={
                                chat.muted ? t('chat.unmute') : t('chat.mute')
                            }
                            title={
                                chat.muted ? t('chat.unmute') : t('chat.mute')
                            }
                            onClick={() =>
                                router.post(
                                    mute.url({ conversation: chat.id }),
                                    { muted: !chat.muted },
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {chat.muted ? (
                                <BellOff className="size-4" />
                            ) : (
                                <Bell className="size-4" />
                            )}
                        </Button>
                    )}
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        aria-label={t('chat.details')}
                        onClick={onDetails}
                    >
                        <Info className="size-4" />
                    </Button>
                </div>
            </header>

            {showPinned && (
                <div className="@container max-h-64 [scrollbar-width:thin] overflow-y-auto border-b bg-amber-500/5 px-4 py-3">
                    <h2 className="pb-2 text-xs font-medium text-muted-foreground">
                        {t('chat.pinned')}
                    </h2>
                    {chat.pinned.map((message) => (
                        <MessageItem
                            key={message.id}
                            message={message}
                            people={chat.members}
                            emojis={emojis}
                            canPin={chat.can.pin}
                            canModerate={chat.can.manage}
                            canPost={chat.can.post}
                            canMakeTask={canMakeTask}
                            onMakeTask={onMakeTask}
                            onPicture={(file) => setPinnedPicture(file.id)}
                            fullTime
                        />
                    ))}
                </div>
            )}

            <div ref={list} className={FEED_CLASS}>
                {hasMore && (
                    <div className="flex justify-center pb-2">
                        <Button
                            variant="ghost"
                            size="sm"
                            disabled={loading}
                            onClick={() => {
                                if (messages[0]) {
                                    void load(messages[0].id);
                                }
                            }}
                        >
                            {t('chat.loadOlder')}
                        </Button>
                    </div>
                )}
                {messages.length === 0 && (
                    <p className="py-10 text-center text-sm text-muted-foreground">
                        {t('chat.empty')}
                    </p>
                )}
                <MessageFeed
                    messages={messages}
                    people={chat.members}
                    emojis={emojis}
                    canPin={chat.can.pin}
                    canModerate={chat.can.manage}
                    canPost={chat.can.post}
                    canMakeTask={canMakeTask}
                    onReply={openThread}
                    onMakeTask={onMakeTask}
                    onPicture={(file) => setPicture(file.id)}
                    receipts={receipts}
                    showName={chat.type !== 'direct'}
                />
            </div>

            <PictureViewer
                pictures={picturesOf(messages)}
                current={picture}
                onChange={setPicture}
                loading={loading}
                onOlder={hasMore ? () => void showOlderPicture() : undefined}
            />
            <PictureViewer
                pictures={picturesOf(chat.pinned)}
                current={pinnedPicture}
                onChange={setPinnedPicture}
            />

            <footer className="relative border-t p-3">
                {typing.length > 0 && (
                    <p className="absolute start-4 bottom-full mb-1 max-w-[80%] truncate rounded-full border bg-background px-3 py-0.5 text-xs text-muted-foreground">
                        {t('chat.typing', {
                            names: typing.join(NAME_JOINER),
                            count: typing.length,
                        })}
                    </p>
                )}
                {chat.archived ? (
                    <p className="rounded-md bg-muted p-2 text-center text-sm text-muted-foreground">
                        {t('chat.archivedNote')}
                    </p>
                ) : chat.can.post ? (
                    <Composer
                        conversationId={chat.id}
                        people={others}
                        allowRoomMention={chat.type !== 'direct'}
                        placeholder={t('chat.writeTo', { name: chat.name })}
                        onTyping={onTyping}
                    />
                ) : (
                    <p className="rounded-md bg-muted p-2 text-center text-sm text-muted-foreground">
                        {t('chat.readOnly')}
                    </p>
                )}
            </footer>
        </>
    );
}

function ThreadPanel({
    chat,
    me,
    emojis,
    canMakeTask,
    onMakeTask,
}: {
    chat: ActiveConversation;
    me: Person;
    emojis: string[];
    canMakeTask: boolean;
    onMakeTask: (message: ChatMessage) => void;
}) {
    const { t } = useTranslation();
    const thread = chat.thread!;
    const [picture, setPicture] = useState<number | null>(null);
    const list = useRef<HTMLDivElement>(null);
    const lastId = thread.replies.at(-1)?.id ?? 0;

    useEffect(() => {
        const el = list.current;

        if (el) {
            el.scrollTop = el.scrollHeight;
        }
    }, [lastId]);

    const feed = (messages: ChatMessage[]) => (
        <MessageFeed
            messages={messages}
            people={chat.members}
            emojis={emojis}
            canPin={chat.can.pin}
            canModerate={chat.can.manage}
            canPost={chat.can.post}
            canMakeTask={canMakeTask}
            onMakeTask={onMakeTask}
            onPicture={(file) => setPicture(file.id)}
            showName={chat.type !== 'direct'}
        />
    );

    return (
        <aside className="fixed inset-0 z-30 flex flex-col bg-background lg:static lg:z-auto lg:w-96 lg:shrink-0 lg:border-s">
            <header className="flex items-center gap-2 border-b px-3 py-2">
                <span className="me-auto font-medium">{t('chat.thread')}</span>
                <Button
                    variant="ghost"
                    size="icon"
                    className="size-8"
                    aria-label={t('common.close')}
                    onClick={() => go({ c: chat.id }, true)}
                >
                    <X className="size-4" />
                </Button>
            </header>
            <div ref={list} className={FEED_CLASS}>
                {feed([thread.root])}
                <div className="my-4 flex items-center gap-2 text-xs text-muted-foreground">
                    <span>
                        {t('chat.replies', { count: thread.replies.length })}
                    </span>
                    <span className="h-px flex-1 bg-border" />
                </div>
                {feed(thread.replies)}
            </div>
            <PictureViewer
                pictures={picturesOf([thread.root, ...thread.replies])}
                current={picture}
                onChange={setPicture}
            />
            {chat.can.post && !thread.root.deleted && (
                <footer className="border-t p-3">
                    <Composer
                        conversationId={chat.id}
                        parentId={thread.root.id}
                        people={chat.members.filter((m) => m.id !== me.id)}
                        allowRoomMention={false}
                        placeholder={t('chat.replyPlaceholder')}
                    />
                </footer>
            )}
        </aside>
    );
}

function BrowseRoomsDialog({
    rooms,
    active,
}: {
    rooms: BrowseRoom[] | null;
    active?: number;
}) {
    const { t } = useTranslation();
    const close = () => go(active ? { c: active } : {}, true);

    return (
        <Dialog open={rooms !== null} onOpenChange={(o) => !o && close()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('chat.browseRooms')}</DialogTitle>
                    <DialogDescription>
                        {t('chat.browseHint')}
                    </DialogDescription>
                </DialogHeader>
                <ul className="grid max-h-96 gap-1 overflow-y-auto">
                    {rooms?.length === 0 && (
                        <li className="p-2 text-sm text-muted-foreground">
                            {t('chat.noRooms')}
                        </li>
                    )}
                    {rooms?.map((room) => (
                        <li
                            key={room.id}
                            className={cn(
                                'flex items-center gap-3 rounded-md border p-2',
                                room.archived && 'opacity-60',
                            )}
                        >
                            <Hash className="size-4 shrink-0 text-muted-foreground" />
                            <div className="min-w-0 flex-1">
                                <p
                                    className="truncate text-sm font-medium"
                                    dir="auto"
                                >
                                    {room.name}
                                </p>
                                <p
                                    className="truncate text-xs text-muted-foreground"
                                    dir="auto"
                                >
                                    {t('chat.peopleCount', {
                                        count: room.members,
                                    })}
                                    {room.description
                                        ? `${DOT}${room.description}`
                                        : ''}
                                </p>
                            </div>
                            {room.joined || room.archived ? (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => go({ c: room.id })}
                                >
                                    {t('chat.open')}
                                </Button>
                            ) : (
                                <Button
                                    size="sm"
                                    onClick={() =>
                                        router.post(
                                            join.url({ conversation: room.id }),
                                        )
                                    }
                                >
                                    {t('chat.join')}
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            </DialogContent>
        </Dialog>
    );
}

ChatPage.layout = {
    breadcrumbs: [
        { title: 'nav.dashboard', href: companyDashboard() },
        { title: 'nav.chat', href: index() },
    ],
};
