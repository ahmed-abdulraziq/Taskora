import { router } from '@inertiajs/react';
import { Download, Eye, KeyRound, RotateCcw, Share2, X } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ItemIcon } from '@/components/files/file-icon';
import { RequestAccessDialog } from '@/components/files/request-access-dialog';
import { ShareDialog } from '@/components/files/share-dialog';
import { useShortDate } from '@/components/files/use-short-date';
import { PersonAvatar } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { formatBytes } from '@/lib/files';
import { download } from '@/routes/files/items';
import { restore as restoreVersion } from '@/routes/files/versions';
import type { ItemDetails, ShareCandidate } from '@/types';

/**
 * The side panel for one file or folder: what it is, your access, its
 * versions, and for managers who has access and what happened to it.
 */
export function DetailsPanel({
    details,
    members,
    externalSharing,
    onClose,
}: {
    details: ItemDetails;
    members: ShareCandidate[];
    externalSharing: boolean;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const shortDate = useShortDate();
    const longDate = useShortDate(true);
    const [sharing, setSharing] = useState(false);
    const [requesting, setRequesting] = useState(false);
    const { item, versions, activity } = details;
    const file = item.type === 'file' ? item : null;

    return (
        <aside className="flex w-full shrink-0 flex-col gap-4 rounded-2xl border bg-card p-4 lg:w-80">
            <div className="flex items-start gap-3">
                <ItemIcon item={item} />
                <div className="flex min-w-0 flex-1 flex-col">
                    <strong className="break-words" dir="auto">
                        {item.name}
                    </strong>
                    {file && (
                        <span className="text-xs text-muted-foreground">
                            {formatBytes(file.size)}
                            {file.version &&
                                ` · ${t('files.versionN', { number: file.version })}`}
                        </span>
                    )}
                </div>
                <Button
                    variant="ghost"
                    size="icon"
                    className="size-7"
                    aria-label={t('common.close')}
                    onClick={onClose}
                >
                    <X className="size-4" />
                </Button>
            </div>

            <div className="flex items-center justify-between rounded-lg bg-muted/50 px-3 py-2 text-sm">
                <span className="text-muted-foreground">
                    {t('files.yourAccess')}
                </span>
                <span className="font-medium">
                    {item.level
                        ? t(`files.levels.${item.level}`)
                        : t('common.none')}
                </span>
            </div>

            <div className="flex flex-wrap gap-2">
                {file?.previewable && (
                    <Button variant="outline" size="sm" asChild>
                        <a
                            href={download.url(
                                { file: file.id },
                                { query: { inline: 1 } },
                            )}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <Eye className="size-4" />
                            {t('files.preview')}
                        </a>
                    </Button>
                )}
                {file?.can.download && (
                    <Button variant="outline" size="sm" asChild>
                        <a href={download.url({ file: file.id })}>
                            <Download className="size-4" />
                            {t('files.download')}
                        </a>
                    </Button>
                )}
                {item.can.manage ? (
                    <Button size="sm" onClick={() => setSharing(true)}>
                        <Share2 className="size-4" />
                        {t('files.share.open')}
                    </Button>
                ) : (
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => setRequesting(true)}
                    >
                        <KeyRound className="size-4" />
                        {t('files.request.more')}
                    </Button>
                )}
            </div>

            {file?.task && (
                <p className="text-xs text-muted-foreground">
                    {t('files.attachedTo', { ref: file.task.ref })}
                </p>
            )}

            {versions.length > 0 && (
                <section className="flex flex-col gap-2">
                    <h3 className="text-sm font-medium">
                        {t('files.versions')}
                    </h3>
                    <ul className="flex flex-col gap-1.5">
                        {versions.map((version) => (
                            <li
                                key={version.id}
                                className="flex items-center gap-2 text-xs"
                            >
                                <span className="font-medium tabular-nums">
                                    {t('files.versionN', {
                                        number: version.number,
                                    })}
                                </span>
                                <span className="text-muted-foreground">
                                    {shortDate(version.created_at)} ·{' '}
                                    {formatBytes(version.size)}
                                </span>
                                <span className="ms-auto flex items-center gap-1">
                                    {version.current ? (
                                        <span className="rounded bg-muted px-1.5 py-0.5">
                                            {t('files.current')}
                                        </span>
                                    ) : (
                                        <>
                                            {file?.can.download && (
                                                <a
                                                    className="underline-offset-2 hover:underline"
                                                    href={download.url(
                                                        { file: item.id },
                                                        {
                                                            query: {
                                                                version:
                                                                    version.id,
                                                            },
                                                        },
                                                    )}
                                                >
                                                    {t('files.download')}
                                                </a>
                                            )}
                                            {item.can.edit && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    className="h-6 px-1.5 text-xs"
                                                    onClick={() =>
                                                        router.post(
                                                            restoreVersion.url({
                                                                file: item.id,
                                                                version:
                                                                    version.id,
                                                            }),
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                                preserveState: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    <RotateCcw className="size-3" />
                                                    {t('files.restoreVersion')}
                                                </Button>
                                            )}
                                        </>
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {activity && (
                <section className="flex flex-col gap-2">
                    <h3 className="text-sm font-medium">
                        {t('files.activity')}
                    </h3>
                    {activity.length === 0 && (
                        <p className="text-xs text-muted-foreground">
                            {t('files.noActivity')}
                        </p>
                    )}
                    <ul className="flex max-h-72 flex-col gap-2 overflow-y-auto">
                        {activity.map((row) => (
                            <li
                                key={row.id}
                                className="flex items-start gap-2 text-xs"
                            >
                                {row.person && (
                                    <PersonAvatar
                                        person={row.person}
                                        className="size-5"
                                    />
                                )}
                                <div className="flex flex-col">
                                    <span>
                                        <span
                                            className="font-medium"
                                            dir="auto"
                                        >
                                            {row.person?.name ??
                                                row.email ??
                                                t('files.system')}
                                        </span>{' '}
                                        {t(`files.actions.${row.action}`)}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {longDate(row.created_at)}
                                    </span>
                                </div>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {item.can.manage && (
                <ShareDialog
                    details={details}
                    members={members}
                    externalSharing={externalSharing}
                    open={sharing}
                    onOpenChange={setSharing}
                />
            )}
            <RequestAccessDialog
                target={{ type: item.type, id: item.id }}
                current={item.level}
                open={requesting}
                onOpenChange={setRequesting}
            />
        </aside>
    );
}
