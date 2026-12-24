import * as DialogPrimitive from '@radix-ui/react-dialog';
import { ChevronLeft, ChevronRight, Download, ImageOff, X } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Dialog, DialogOverlay, DialogPortal } from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { useLocale } from '@/hooks/use-locale';
import { formatMessageTime } from '@/lib/chat';
import type { ChatPicture } from '@/lib/chat-pictures';
import { cn } from '@/lib/utils';
import { download } from '@/routes/files/items';
import type { FileItem } from '@/types';

const SWIPE_PX = 50;
const VIEWER_BUTTON =
    'text-white hover:bg-white/15 hover:text-white dark:hover:bg-white/15';

/** The version is only there so a new one isn't taken from the cache. */
const pictureUrl = (file: FileItem) =>
    download.url(
        { file: file.id },
        { query: { inline: 1, v: file.version ?? 0 } },
    );

/**
 * A message's pictures. Their boxes have a fixed shape, so the messages
 * around them stay where they are while they load.
 */
export function PictureTiles({
    pictures,
    onOpen,
}: {
    pictures: FileItem[];
    onOpen: (picture: FileItem) => void;
}) {
    const single = pictures.length === 1;

    return (
        <ul
            className={cn(
                '-mx-1.5 my-0.5 grid w-72 max-w-[calc(100%+0.75rem)] gap-1',
                single ? 'grid-cols-1' : 'grid-cols-2',
            )}
        >
            {pictures.map((file, i) => {
                // The last of an odd number takes the whole row.
                const wide =
                    !single &&
                    pictures.length % 2 === 1 &&
                    i === pictures.length - 1;

                return (
                    <li
                        key={file.id}
                        className={cn('min-w-0', wide && 'col-span-2')}
                    >
                        <PictureTile
                            file={file}
                            onOpen={() => onOpen(file)}
                            className={
                                single
                                    ? 'aspect-4/3'
                                    : wide
                                      ? 'aspect-2/1'
                                      : 'aspect-square'
                            }
                        />
                    </li>
                );
            })}
        </ul>
    );
}

function PictureTile({
    file,
    onOpen,
    className,
}: {
    file: FileItem;
    onOpen: () => void;
    className: string;
}) {
    const [broken, setBroken] = useState(false);

    return (
        <button
            type="button"
            onClick={onOpen}
            aria-label={file.name}
            title={file.name}
            className={cn(
                'flex w-full cursor-zoom-in items-center justify-center overflow-hidden rounded-xl bg-muted text-muted-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2',
                className,
            )}
        >
            {broken ? (
                <ImageOff className="size-6" />
            ) : (
                <img
                    src={pictureUrl(file)}
                    alt=""
                    loading="lazy"
                    decoding="async"
                    className="size-full object-cover"
                    onError={() => setBroken(true)}
                />
            )}
        </button>
    );
}

/**
 * One picture over the whole screen, with the chat's others a button, an
 * arrow key or a swipe away.
 */
export function PictureViewer({
    pictures,
    current,
    onChange,
    onOlder,
    loading = false,
}: {
    /** Oldest first. */
    pictures: ChatPicture[];
    /** The open picture's file, or null when closed. */
    current: number | null;
    onChange: (id: number | null) => void;
    /** Brings pictures from before the first one, while there may be some. */
    onOlder?: () => void;
    loading?: boolean;
}) {
    const { t } = useTranslation();
    const { locale, direction } = useLocale();
    const swipeFrom = useRef<number | null>(null);
    const index = pictures.findIndex((p) => p.file.id === current);
    const shot = pictures[index];

    const previous =
        index > 0
            ? () => onChange(pictures[index - 1].file.id)
            : loading
              ? undefined
              : onOlder;
    const next =
        index >= 0 && index < pictures.length - 1
            ? () => onChange(pictures[index + 1].file.id)
            : undefined;
    // What lies to the left: earlier in English, later in Arabic.
    const [left, right] =
        direction === 'rtl' ? [next, previous] : [previous, next];

    return (
        <Dialog
            open={shot !== undefined}
            onOpenChange={(open) => !open && onChange(null)}
        >
            <DialogPortal>
                <DialogOverlay className="bg-black/90" />
                {shot && (
                    <DialogPrimitive.Content
                        aria-describedby={undefined}
                        className="fixed inset-0 z-50 flex flex-col text-white outline-none"
                        onKeyDown={(e) => {
                            if (e.key === 'ArrowLeft') {
                                left?.();
                            }

                            if (e.key === 'ArrowRight') {
                                right?.();
                            }
                        }}
                        onTouchStart={(e) => {
                            // Two fingers zoom the page instead.
                            swipeFrom.current =
                                e.touches.length === 1
                                    ? e.touches[0].clientX
                                    : null;
                        }}
                        onTouchEnd={(e) => {
                            const from = swipeFrom.current;
                            swipeFrom.current = null;

                            if (from === null) {
                                return;
                            }

                            const moved = e.changedTouches[0].clientX - from;

                            if (moved > SWIPE_PX) {
                                left?.();
                            } else if (moved < -SWIPE_PX) {
                                right?.();
                            }
                        }}
                    >
                        <header className="flex items-center gap-1 p-3">
                            <div className="me-auto min-w-0 ps-1">
                                <DialogPrimitive.Title className="truncate text-sm font-medium">
                                    <bdi>
                                        {shot.user?.name ??
                                            t('chat.formerMember')}
                                    </bdi>
                                </DialogPrimitive.Title>
                                <p className="truncate text-xs text-white/70">
                                    <time dateTime={shot.at}>
                                        {formatMessageTime(shot.at, locale)}
                                    </time>
                                    {' · '}
                                    <bdi>{shot.file.name}</bdi>
                                </p>
                            </div>
                            {shot.file.can.download && (
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className={VIEWER_BUTTON}
                                    asChild
                                >
                                    <a
                                        href={download.url({
                                            file: shot.file.id,
                                        })}
                                        aria-label={t('files.download')}
                                    >
                                        <Download className="size-5" />
                                    </a>
                                </Button>
                            )}
                            <DialogPrimitive.Close asChild>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className={VIEWER_BUTTON}
                                    aria-label={t('common.close')}
                                >
                                    <X className="size-5" />
                                </Button>
                            </DialogPrimitive.Close>
                        </header>
                        <div className="relative min-h-0 flex-1">
                            <Picture key={shot.file.id} file={shot.file} />
                            <Turn
                                label={t('chat.previousPicture')}
                                className="start-3"
                                onClick={previous}
                                loading={loading && index === 0}
                            >
                                <ChevronLeft className="size-6 rtl:-scale-x-100" />
                            </Turn>
                            <Turn
                                label={t('chat.nextPicture')}
                                className="end-3"
                                onClick={next}
                            >
                                <ChevronRight className="size-6 rtl:-scale-x-100" />
                            </Turn>
                        </div>
                    </DialogPrimitive.Content>
                )}
            </DialogPortal>
        </Dialog>
    );
}

function Picture({ file }: { file: FileItem }) {
    const [state, setState] = useState<'loading' | 'ready' | 'broken'>(
        'loading',
    );

    return (
        <div className="absolute inset-0 flex items-center justify-center px-2 pb-4 sm:px-16">
            {state === 'loading' && <Spinner className="absolute size-6" />}
            {state === 'broken' ? (
                <ImageOff className="size-10 text-white/60" />
            ) : (
                <img
                    src={pictureUrl(file)}
                    alt={file.name}
                    onLoad={() => setState('ready')}
                    onError={() => setState('broken')}
                    className="max-h-full max-w-full object-contain"
                />
            )}
        </div>
    );
}

/** Kept in place when there is nowhere to go, so the focus stays put. */
function Turn({
    label,
    className,
    onClick,
    loading = false,
    children,
}: {
    label: string;
    className: string;
    onClick?: () => void;
    loading?: boolean;
    children: ReactNode;
}) {
    return (
        <Button
            variant="ghost"
            size="icon"
            aria-label={label}
            aria-disabled={!onClick}
            onClick={onClick}
            className={cn(
                'absolute top-1/2 size-11 -translate-y-1/2 rounded-full bg-black/50',
                VIEWER_BUTTON,
                !onClick && !loading && 'pointer-events-none opacity-0',
                className,
            )}
        >
            {loading ? <Spinner className="size-5" /> : children}
        </Button>
    );
}
