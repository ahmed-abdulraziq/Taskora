import { Link, router } from '@inertiajs/react';
import {
    CheckCircle2,
    Circle,
    Download,
    ListPlus,
    MessageSquareReply,
    MoreHorizontal,
    Pencil,
    Pin,
    PinOff,
    SmilePlus,
    Trash2,
} from 'lucide-react';
import { Fragment, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { PictureTiles } from '@/components/chat/pictures';
import { ReachMark, ReachPeople } from '@/components/chat/reach';
import { ItemIcon } from '@/components/files/file-icon';
import { ColorDot, PersonAvatar } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Textarea } from '@/components/ui/textarea';
import { useLocale } from '@/hooks/use-locale';
import {
    formatClock,
    formatDay,
    formatMessageTime,
    personColor,
    placeMessage,
    splitMentions,
} from '@/lib/chat';
import { isPicture } from '@/lib/chat-pictures';
import { reachOf } from '@/lib/chat-receipts';
import { colorOf } from '@/lib/colors';
import { formatBytes } from '@/lib/files';
import { cn } from '@/lib/utils';
import { destroy, pin, react, update } from '@/routes/chat/messages';
import { download } from '@/routes/files/items';
import { index as myTasks } from '@/routes/my-tasks';
import type {
    ChatMessage,
    ChatReceipt,
    ChatTaskCard,
    FileItem,
    Person,
} from '@/types';

type Props = {
    message: ChatMessage;
    people: Person[];
    emojis: string[];
    canPin: boolean;
    canModerate: boolean;
    canPost: boolean;
    canMakeTask: boolean;
    /** Hidden inside a thread, where replies don't take replies. */
    onReply?: (message: ChatMessage) => void;
    onMakeTask: (message: ChatMessage) => void;
    /** Opens one of the message's pictures over the whole screen. */
    onPicture: (picture: FileItem) => void;
    /** How far the others got, where messages show who saw them. */
    receipts?: ChatReceipt[];
    /** Carries on the same person's messages: no avatar or name again. */
    grouped?: boolean;
    /** Off in one-to-one chats, where the sides already tell who it is. */
    showName?: boolean;
    /** Shows the day too, where no day separator sits above. */
    fullTime?: boolean;
};

/**
 * A chat's avatar: the person's picture, or their initials in their own
 * colour.
 */
export function ChatAvatar({
    person,
    className,
}: {
    person: Person;
    className?: string;
}) {
    return (
        <PersonAvatar
            person={person}
            className={cn('size-8 ring-0', className)}
            fallbackClassName={cn(
                'text-[11px] font-medium',
                colorOf(personColor(person.id)).soft,
            )}
        />
    );
}

/**
 * A run of messages: a separator above each day, and one avatar and name
 * for messages the same person sent in a row.
 */
export function MessageFeed({
    messages,
    ...item
}: { messages: ChatMessage[] } & Omit<Props, 'message' | 'grouped'>) {
    const { locale } = useLocale();

    return messages.map((message, i) => {
        const { newDay, grouped } = placeMessage(message, messages[i - 1]);

        return (
            <Fragment key={message.id}>
                {newDay && (
                    <div className="flex justify-center pt-4 pb-1 first:pt-0">
                        <time
                            dateTime={message.created_at}
                            className="rounded-full border bg-background px-3 py-0.5 text-xs text-muted-foreground"
                        >
                            {formatDay(message.created_at, locale)}
                        </time>
                    </div>
                )}
                <MessageItem {...item} message={message} grouped={grouped} />
            </Fragment>
        );
    });
}

/**
 * One chat message (T-410, T-412), as a bubble: the viewer's own on the
 * end side in the brand colour, everyone else's on the start side. Holds
 * the text with mentions picked out, its files, task cards for references
 * like VTX-124 and the time; reactions and the thread's reply count sit
 * under it, and a menu of what the viewer may do shows beside it.
 */
export function MessageItem({
    message,
    people,
    emojis,
    canPin,
    canModerate,
    canPost,
    canMakeTask,
    onReply,
    onMakeTask,
    onPicture,
    receipts,
    grouped = false,
    showName = true,
    fullTime = false,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [editing, setEditing] = useState(false);
    const [draft, setDraft] = useState(message.body ?? '');

    const options = { preserveScroll: true, preserveState: true };
    const toggleReaction = (emoji: string) =>
        router.post(react.url({ message: message.id }), { emoji }, options);

    const save = () => {
        router.patch(
            update.url({ message: message.id }),
            { body: draft },
            { ...options, onSuccess: () => setEditing(false) },
        );
    };

    const names = people
        .filter((p) => message.mentions.includes(p.id))
        .map((p) => p.name);

    const canEdit = message.mine && !message.deleted && canPost;
    const canDelete = (message.mine || canModerate) && !message.deleted;

    const mine = message.mine;
    const name = message.user?.name ?? t('chat.formerMember');
    const solid = mine && !message.deleted;
    const pictures = message.files.filter(isPicture);
    const files = message.files.filter((file) => !isPicture(file));
    const reach = solid && receipts ? reachOf(message, receipts) : null;

    return (
        <div
            id={`message-${message.id}`}
            className={cn(
                'group/message relative flex gap-2',
                grouped ? 'mt-0.5' : 'mt-3 first:mt-0',
                mine && 'justify-end',
            )}
        >
            {!mine &&
                (grouped ? (
                    <span className="w-8 shrink-0" />
                ) : message.user ? (
                    <ChatAvatar person={message.user} />
                ) : (
                    <span className="size-8 shrink-0 rounded-full bg-muted" />
                ))}
            <div
                className={cn(
                    'flex max-w-[85%] min-w-0 flex-col @2xl:max-w-[70%]',
                    mine ? 'items-end' : 'items-start',
                    editing && 'w-full',
                )}
            >
                {!mine && !grouped && showName ? (
                    <span
                        className={cn(
                            'mb-0.5 max-w-full truncate rounded px-1 text-xs font-medium',
                            message.user
                                ? colorOf(personColor(message.user.id)).soft
                                : 'text-muted-foreground',
                            'bg-transparent',
                        )}
                    >
                        <bdi>{name}</bdi>
                    </span>
                ) : (
                    <span className="sr-only">{name}</span>
                )}

                {editing ? (
                    <div className="grid w-full gap-2">
                        <Textarea
                            value={draft}
                            dir="auto"
                            autoFocus
                            className="bg-background"
                            onChange={(e) => setDraft(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter' && !e.shiftKey) {
                                    e.preventDefault();
                                    save();
                                }

                                if (e.key === 'Escape') {
                                    setEditing(false);
                                }
                            }}
                        />
                        <div className="flex gap-2">
                            <Button size="sm" onClick={save}>
                                {t('common.save')}
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() => setEditing(false)}
                            >
                                {t('common.cancel')}
                            </Button>
                        </div>
                    </div>
                ) : (
                    // Focusable, so a tap on a touch screen shows the menu.
                    <div
                        tabIndex={-1}
                        className={cn(
                            'relative max-w-full rounded-2xl px-3 py-1.5 text-sm outline-none',
                            message.deleted
                                ? 'border border-dashed text-muted-foreground'
                                : mine
                                  ? 'bg-primary text-primary-foreground'
                                  : 'border bg-background dark:bg-muted',
                            !grouped &&
                                (mine ? 'rounded-se-sm' : 'rounded-ss-sm'),
                        )}
                    >
                        {pictures.length > 0 && (
                            <PictureTiles
                                pictures={pictures}
                                onOpen={onPicture}
                            />
                        )}

                        {files.length > 0 && (
                            <ul className="my-1 grid w-72 max-w-full grid-cols-1 gap-1">
                                {files.map((file) => (
                                    <li key={file.id} className="min-w-0">
                                        <FileCard file={file} />
                                    </li>
                                ))}
                            </ul>
                        )}

                        <div className="flex flex-wrap items-end gap-x-3">
                            {message.deleted ? (
                                <p className="italic">{t('chat.deleted')}</p>
                            ) : (
                                message.body && (
                                    <p
                                        className="min-w-0 leading-relaxed wrap-anywhere whitespace-pre-wrap"
                                        dir="auto"
                                    >
                                        {splitMentions(message.body, names).map(
                                            (segment, i) =>
                                                segment.kind === 'mention' ? (
                                                    // Isolated, so a Latin name doesn't turn an Arabic message around.
                                                    <bdi
                                                        key={i}
                                                        className={cn(
                                                            'rounded px-0.5 font-medium',
                                                            mine
                                                                ? 'bg-white/20'
                                                                : 'bg-primary/10 text-primary dark:text-indigo-300',
                                                        )}
                                                    >
                                                        {segment.text}
                                                    </bdi>
                                                ) : (
                                                    <span key={i}>
                                                        {segment.text}
                                                    </span>
                                                ),
                                        )}
                                    </p>
                                )
                            )}
                            <span
                                className={cn(
                                    'ms-auto flex shrink-0 items-center gap-1 text-[11px]',
                                    solid
                                        ? 'text-primary-foreground/85'
                                        : 'text-muted-foreground',
                                )}
                            >
                                {message.pinned && (
                                    <Pin
                                        className={cn(
                                            'size-3',
                                            !solid && 'text-amber-600',
                                        )}
                                    />
                                )}
                                {message.edited && (
                                    <span>{t('chat.edited')}</span>
                                )}
                                <time dateTime={message.created_at}>
                                    {fullTime
                                        ? formatMessageTime(
                                              message.created_at,
                                              locale,
                                          )
                                        : formatClock(
                                              message.created_at,
                                              locale,
                                          )}
                                </time>
                                {reach && <ReachMark reach={reach} />}
                            </span>
                        </div>

                        {message.tasks.length > 0 && (
                            <div className="my-1 grid w-96 max-w-full grid-cols-1 gap-1">
                                {message.tasks.map((task) => (
                                    <TaskCard key={task.ref} task={task} />
                                ))}
                            </div>
                        )}

                        {message.task && (
                            <Link
                                href={myTasks.url(undefined, {
                                    query: { task: message.task.ref },
                                })}
                                className={cn(
                                    'my-0.5 flex w-fit items-center gap-1 text-xs hover:underline',
                                    !solid &&
                                        'text-primary dark:text-indigo-300',
                                )}
                            >
                                <ListPlus className="size-3.5" />
                                {t('chat.taskCreated', {
                                    ref: message.task.ref,
                                })}
                            </Link>
                        )}

                        {!message.deleted && (
                            <div
                                className={cn(
                                    'pointer-events-none absolute -top-6 z-10 flex items-center rounded-md border bg-background text-foreground opacity-0 shadow-sm transition-opacity @2xl:-top-px',
                                    'group-focus-within/message:pointer-events-auto group-focus-within/message:opacity-100 group-hover/message:pointer-events-auto group-hover/message:opacity-100 has-data-[state=open]:pointer-events-auto has-data-[state=open]:opacity-100',
                                    mine
                                        ? 'end-0 @2xl:end-full @2xl:me-1.5'
                                        : 'start-0 @2xl:start-full @2xl:ms-1.5',
                                )}
                            >
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="size-7"
                                            aria-label={t('chat.react')}
                                        >
                                            <SmilePlus className="size-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        className="flex min-w-0 gap-0.5 p-1"
                                    >
                                        {emojis.map((emoji) => (
                                            <DropdownMenuItem
                                                key={emoji}
                                                className="px-1.5 text-base"
                                                onSelect={() =>
                                                    toggleReaction(emoji)
                                                }
                                            >
                                                {emoji}
                                            </DropdownMenuItem>
                                        ))}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                                {onReply && (
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="size-7"
                                        aria-label={t('chat.reply')}
                                        onClick={() => onReply(message)}
                                    >
                                        <MessageSquareReply className="size-4" />
                                    </Button>
                                )}
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="size-7"
                                            aria-label={t('chat.more')}
                                        >
                                            <MoreHorizontal className="size-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        {reach && showName && (
                                            <ReachPeople
                                                reach={reach}
                                                people={people}
                                            />
                                        )}
                                        {canEdit && message.body !== null && (
                                            <DropdownMenuItem
                                                onSelect={() => {
                                                    setDraft(
                                                        message.body ?? '',
                                                    );
                                                    setEditing(true);
                                                }}
                                            >
                                                <Pencil />
                                                {t('chat.edit')}
                                            </DropdownMenuItem>
                                        )}
                                        {canPin &&
                                            message.parent_id === null && (
                                                <DropdownMenuItem
                                                    onSelect={() =>
                                                        router.post(
                                                            pin.url({
                                                                message:
                                                                    message.id,
                                                            }),
                                                            {
                                                                pinned: !message.pinned,
                                                            },
                                                            options,
                                                        )
                                                    }
                                                >
                                                    {message.pinned ? (
                                                        <PinOff />
                                                    ) : (
                                                        <Pin />
                                                    )}
                                                    {message.pinned
                                                        ? t('chat.unpin')
                                                        : t('chat.pin')}
                                                </DropdownMenuItem>
                                            )}
                                        {canMakeTask && !message.task && (
                                            <DropdownMenuItem
                                                onSelect={() =>
                                                    onMakeTask(message)
                                                }
                                            >
                                                <ListPlus />
                                                {t('chat.makeTask')}
                                            </DropdownMenuItem>
                                        )}
                                        {canDelete && (
                                            <>
                                                <DropdownMenuSeparator />
                                                <DropdownMenuItem
                                                    variant="destructive"
                                                    onSelect={() => {
                                                        if (
                                                            window.confirm(
                                                                t(
                                                                    'chat.confirmDelete',
                                                                ),
                                                            )
                                                        ) {
                                                            router.delete(
                                                                destroy.url({
                                                                    message:
                                                                        message.id,
                                                                }),
                                                                options,
                                                            );
                                                        }
                                                    }}
                                                >
                                                    <Trash2 />
                                                    {t('chat.delete')}
                                                </DropdownMenuItem>
                                            </>
                                        )}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        )}
                    </div>
                )}

                {(message.reactions.length > 0 || message.reply_count > 0) && (
                    <div className="relative -mt-1 flex flex-wrap items-center gap-1 px-2">
                        {message.reactions.map((reaction) => (
                            <button
                                key={reaction.emoji}
                                type="button"
                                aria-pressed={reaction.mine}
                                onClick={() => toggleReaction(reaction.emoji)}
                                className={cn(
                                    'flex items-center gap-1 rounded-full border bg-background px-2 py-0.5 text-xs shadow-xs',
                                    reaction.mine
                                        ? 'border-primary/50 text-primary dark:text-indigo-300'
                                        : 'hover:bg-muted',
                                )}
                            >
                                <span>{reaction.emoji}</span>
                                <span>{reaction.count}</span>
                            </button>
                        ))}
                        {message.reply_count > 0 && onReply && (
                            <button
                                type="button"
                                onClick={() => onReply(message)}
                                className="flex items-center gap-1 rounded-full border bg-background px-2 py-0.5 text-xs font-medium text-primary shadow-xs hover:bg-muted dark:text-indigo-300"
                            >
                                <MessageSquareReply className="size-3.5" />
                                {t('chat.replies', {
                                    count: message.reply_count,
                                })}
                            </button>
                        )}
                    </div>
                )}
            </div>
        </div>
    );
}

function FileCard({ file }: { file: FileItem }) {
    const { t } = useTranslation();

    return (
        <div className="flex min-w-0 items-center gap-2 rounded-lg border bg-background px-2 py-1.5 text-foreground">
            <ItemIcon item={file} />
            <div className="me-auto min-w-0">
                <p className="truncate text-sm" dir="auto">
                    {file.name}
                </p>
                <p className="text-xs text-muted-foreground">
                    <bdi>{formatBytes(file.size)}</bdi>
                </p>
            </div>
            {file.can.download && (
                <Button variant="ghost" size="icon" className="size-7" asChild>
                    <a
                        href={download.url(
                            { file: file.id },
                            file.previewable
                                ? { query: { inline: 1 } }
                                : undefined,
                        )}
                        target={file.previewable ? '_blank' : undefined}
                        rel="noreferrer"
                        aria-label={t('files.download')}
                    >
                        <Download className="size-4" />
                    </a>
                </Button>
            )}
        </div>
    );
}

function TaskCard({ task }: { task: ChatTaskCard }) {
    return (
        <Link
            href={myTasks.url(undefined, { query: { task: task.ref } })}
            className="flex items-center gap-2 rounded-lg border bg-background px-2 py-1.5 text-sm text-foreground hover:bg-muted"
        >
            {task.done ? (
                <CheckCircle2 className="size-4 shrink-0 text-emerald-600" />
            ) : (
                <Circle className="size-4 shrink-0 text-muted-foreground" />
            )}
            <ColorDot color={task.project.color} />
            <span className="shrink-0 font-mono text-xs text-muted-foreground">
                {task.ref}
            </span>
            <span className="truncate" dir="auto">
                {task.title}
            </span>
            {task.status && (
                <span className="ms-auto shrink-0 text-xs text-muted-foreground">
                    {task.status}
                </span>
            )}
        </Link>
    );
}
