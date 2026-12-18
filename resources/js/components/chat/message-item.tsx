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
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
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
import { formatMessageTime, splitMentions } from '@/lib/chat';
import { formatBytes } from '@/lib/files';
import { cn } from '@/lib/utils';
import { destroy, pin, react, update } from '@/routes/chat/messages';
import { download } from '@/routes/files/items';
import { index as myTasks } from '@/routes/my-tasks';
import type { ChatMessage, ChatTaskCard, FileItem, Person } from '@/types';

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
    compact?: boolean;
};

/**
 * One chat message (T-410, T-412): who and when, the text with mentions
 * picked out, its files, task cards for references like VTX-124,
 * reactions, the thread's reply count, and a menu of what the viewer may
 * do with it.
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
    compact = false,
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

    return (
        <div
            id={`message-${message.id}`}
            className="group relative flex gap-3 rounded-lg px-2 py-1.5 hover:bg-muted/50"
        >
            {message.user ? (
                <PersonAvatar
                    person={message.user}
                    className="mt-0.5 size-8 ring-0"
                />
            ) : (
                <span className="mt-0.5 size-8 shrink-0 rounded-full bg-muted" />
            )}
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-baseline gap-x-2">
                    <span className="text-sm font-medium">
                        {message.user?.name ?? t('chat.formerMember')}
                    </span>
                    <time
                        className="text-xs text-muted-foreground"
                        dateTime={message.created_at}
                    >
                        {formatMessageTime(message.created_at, locale)}
                    </time>
                    {message.edited && (
                        <span className="text-xs text-muted-foreground">
                            {t('chat.edited')}
                        </span>
                    )}
                    {message.pinned && (
                        <Pin className="size-3 text-amber-600" />
                    )}
                </div>

                {message.deleted ? (
                    <p className="text-sm text-muted-foreground italic">
                        {t('chat.deleted')}
                    </p>
                ) : editing ? (
                    <div className="mt-1 grid gap-2">
                        <Textarea
                            value={draft}
                            dir="auto"
                            autoFocus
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
                    message.body && (
                        <p
                            className="text-sm break-words whitespace-pre-wrap"
                            dir="auto"
                        >
                            {splitMentions(message.body, names).map(
                                (segment, i) =>
                                    segment.kind === 'mention' ? (
                                        <span
                                            key={i}
                                            className="rounded bg-primary/10 px-0.5 font-medium text-primary"
                                        >
                                            {segment.text}
                                        </span>
                                    ) : (
                                        <span key={i}>{segment.text}</span>
                                    ),
                            )}
                        </p>
                    )
                )}

                {message.files.length > 0 && (
                    <ul className="mt-1.5 grid max-w-md gap-1">
                        {message.files.map((file) => (
                            <MessageFile key={file.id} file={file} />
                        ))}
                    </ul>
                )}

                {message.tasks.length > 0 && (
                    <div className="mt-1.5 grid max-w-md gap-1">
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
                        className="mt-1 inline-flex items-center gap-1 text-xs text-primary hover:underline"
                    >
                        <ListPlus className="size-3.5" />
                        {t('chat.taskCreated', { ref: message.task.ref })}
                    </Link>
                )}

                {(message.reactions.length > 0 || message.reply_count > 0) && (
                    <div className="mt-1 flex flex-wrap items-center gap-1">
                        {message.reactions.map((reaction) => (
                            <button
                                key={reaction.emoji}
                                type="button"
                                onClick={() => toggleReaction(reaction.emoji)}
                                className={cn(
                                    'flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs',
                                    reaction.mine
                                        ? 'border-primary/40 bg-primary/10'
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
                                className="flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium text-primary hover:bg-primary/10"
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

            {!message.deleted && !editing && (
                <div
                    className={cn(
                        'absolute end-2 -top-3 hidden items-center rounded-md border bg-background shadow-sm group-focus-within:flex group-hover:flex',
                        compact && 'top-0',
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
                                    onSelect={() => toggleReaction(emoji)}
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
                            {canEdit && message.body !== null && (
                                <DropdownMenuItem
                                    onSelect={() => {
                                        setDraft(message.body ?? '');
                                        setEditing(true);
                                    }}
                                >
                                    <Pencil />
                                    {t('chat.edit')}
                                </DropdownMenuItem>
                            )}
                            {canPin && message.parent_id === null && (
                                <DropdownMenuItem
                                    onSelect={() =>
                                        router.post(
                                            pin.url({ message: message.id }),
                                            { pinned: !message.pinned },
                                            options,
                                        )
                                    }
                                >
                                    {message.pinned ? <PinOff /> : <Pin />}
                                    {message.pinned
                                        ? t('chat.unpin')
                                        : t('chat.pin')}
                                </DropdownMenuItem>
                            )}
                            {canMakeTask && !message.task && (
                                <DropdownMenuItem
                                    onSelect={() => onMakeTask(message)}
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
                                                    t('chat.confirmDelete'),
                                                )
                                            ) {
                                                router.delete(
                                                    destroy.url({
                                                        message: message.id,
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
    );
}

function MessageFile({ file }: { file: FileItem }) {
    const { t } = useTranslation();

    return (
        <li className="flex items-center gap-2 rounded-lg border px-2 py-1.5">
            <ItemIcon item={file} />
            <div className="me-auto min-w-0">
                <p className="truncate text-sm" dir="auto">
                    {file.name}
                </p>
                <p className="text-xs text-muted-foreground">
                    {formatBytes(file.size)}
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
        </li>
    );
}

function TaskCard({ task }: { task: ChatTaskCard }) {
    return (
        <Link
            href={myTasks.url(undefined, { query: { task: task.ref } })}
            className="flex items-center gap-2 rounded-lg border px-2 py-1.5 text-sm hover:bg-muted"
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
