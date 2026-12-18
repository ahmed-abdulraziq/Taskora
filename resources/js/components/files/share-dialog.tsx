import { router, useForm } from '@inertiajs/react';
import { Copy, KeyRound, Lock, LockOpen, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { PersonAvatar } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useClipboard } from '@/hooks/use-clipboard';
import { useShortDate } from '@/components/files/use-short-date';
import { ACCESS_LEVELS, GUEST_LEVELS } from '@/lib/files';
import { restrict } from '@/routes/files';
import {
    destroy as revokeShare,
    store as storeShare,
} from '@/routes/files/shares';
import type { AccessLevel, ItemDetails, ShareCandidate } from '@/types';

const KEEP = { preserveScroll: true, preserveState: true } as const;

type ShareForm = {
    who: 'member' | 'email';
    user_id: string;
    email: string;
    level: AccessLevel;
    expires_at: string;
    allow_download: boolean;
};

/**
 * "Share and change access" (T-407, T-408): who reaches this folder or
 * file and how, sharing with a member, a Guest or an outside email (with
 * an end date and no-download option), and locking it.
 */
export function ShareDialog({
    details,
    members,
    externalSharing,
    open,
    onOpenChange,
}: {
    details: ItemDetails;
    members: ShareCandidate[];
    externalSharing: boolean;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();
    const shortDate = useShortDate();
    const { item, access } = details;
    const [link, setLink] = useState<string | null>(null);
    const [copied, copy] = useClipboard();
    const form = useForm<ShareForm>({
        who: 'member',
        user_id: '',
        email: '',
        level: 'view',
        expires_at: '',
        allow_download: true,
    });

    // A link for an outside email is shown once, right after sharing.
    useEffect(
        () =>
            router.on('flash', (event) => {
                const flash = (event as CustomEvent).detail?.flash as
                    | { shareLink?: string }
                    | undefined;

                if (flash?.shareLink) {
                    setLink(flash.shareLink);
                }
            }),
        [],
    );

    const chosen = members.find((m) => String(m.id) === form.data.user_id);
    const guestOnly = form.data.who === 'email' || chosen?.role === 'guest';
    const levels = guestOnly ? GUEST_LEVELS : ACCESS_LEVELS;
    const target = { type: item.type, id: item.id };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            user_id:
                data.who === 'member' ? Number(data.user_id) || null : null,
            email: data.who === 'email' ? data.email : null,
            level:
                guestOnly && !GUEST_LEVELS.includes(data.level)
                    ? 'view'
                    : data.level,
            expires_at: data.expires_at || null,
            allow_download: data.allow_download,
        }));
        form.post(storeShare.url(target), {
            ...KEEP,
            onSuccess: () => form.reset('user_id', 'email', 'expires_at'),
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    setLink(null);
                }

                onOpenChange(next);
            }}
        >
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('files.share.title')}</DialogTitle>
                    <DialogDescription dir="auto">
                        {item.name}
                    </DialogDescription>
                </DialogHeader>

                {access && (
                    <section className="flex flex-col gap-2">
                        <h3 className="text-sm font-medium">
                            {t('files.share.whoHasAccess')}
                        </h3>
                        <p className="text-xs text-muted-foreground">
                            {access.locked
                                ? t('files.share.lockedNote')
                                : access.default
                                  ? t(
                                        `files.share.default.${access.default.kind}`,
                                        {
                                            name: access.default.name,
                                        },
                                    )
                                  : null}
                        </p>
                        <ul className="flex flex-col divide-y rounded-lg border">
                            {access.grants.length === 0 && (
                                <li className="p-3 text-sm text-muted-foreground">
                                    {t('files.share.noShares')}
                                </li>
                            )}
                            {access.grants.map((grant) => (
                                <li
                                    key={grant.id}
                                    className="flex items-center gap-2 p-2.5 text-sm"
                                >
                                    {grant.person ? (
                                        <PersonAvatar person={grant.person} />
                                    ) : (
                                        <KeyRound className="size-4 text-muted-foreground" />
                                    )}
                                    <div className="flex min-w-0 flex-1 flex-col">
                                        <span className="truncate" dir="auto">
                                            {grant.person?.name ?? grant.email}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            {[
                                                grant.inherited_from &&
                                                    t('files.share.from', {
                                                        name: grant
                                                            .inherited_from
                                                            .name,
                                                    }),
                                                grant.expires_at &&
                                                    t('files.share.until', {
                                                        date: shortDate(
                                                            grant.expires_at,
                                                        ),
                                                    }),
                                                !grant.allow_download &&
                                                    t('files.share.noDownload'),
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                    </div>
                                    <span className="text-xs font-medium">
                                        {t(`files.levels.${grant.level}`)}
                                    </span>
                                    {!grant.inherited_from && (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="size-7"
                                            aria-label={t('files.share.remove')}
                                            onClick={() =>
                                                router.delete(
                                                    revokeShare.url({
                                                        grant: grant.id,
                                                    }),
                                                    KEEP,
                                                )
                                            }
                                        >
                                            <Trash2 className="size-3.5" />
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <form onSubmit={submit} className="flex flex-col gap-3">
                    <h3 className="text-sm font-medium">
                        {t('files.share.add')}
                    </h3>
                    <div className="grid grid-cols-2 gap-2">
                        <Button
                            type="button"
                            variant={
                                form.data.who === 'member'
                                    ? 'secondary'
                                    : 'ghost'
                            }
                            onClick={() => form.setData('who', 'member')}
                        >
                            {t('files.share.member')}
                        </Button>
                        <Button
                            type="button"
                            variant={
                                form.data.who === 'email'
                                    ? 'secondary'
                                    : 'ghost'
                            }
                            disabled={!externalSharing}
                            title={
                                externalSharing
                                    ? undefined
                                    : t('files.share.externalOff')
                            }
                            onClick={() => form.setData('who', 'email')}
                        >
                            {t('files.share.outside')}
                        </Button>
                    </div>

                    {form.data.who === 'member' ? (
                        <div className="grid gap-1.5">
                            <Label htmlFor="share-user">
                                {t('files.share.person')}
                            </Label>
                            <NativeSelect
                                id="share-user"
                                value={form.data.user_id}
                                onChange={(e) =>
                                    form.setData('user_id', e.target.value)
                                }
                                required
                            >
                                <option value="">
                                    {t('files.share.pickPerson')}
                                </option>
                                {members.map((m) => (
                                    <option key={m.id} value={m.id}>
                                        {m.role === 'guest'
                                            ? t('files.share.guestName', {
                                                  name: m.name,
                                              })
                                            : m.name}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={form.errors.user_id} />
                        </div>
                    ) : (
                        <div className="grid gap-1.5">
                            <Label htmlFor="share-email">
                                {t('common.email')}
                            </Label>
                            <Input
                                id="share-email"
                                type="email"
                                dir="ltr"
                                value={form.data.email}
                                onChange={(e) =>
                                    form.setData('email', e.target.value)
                                }
                                placeholder={t('common.emailPlaceholder')}
                                required
                            />
                            <p className="text-xs text-muted-foreground">
                                {t('files.share.outsideHint')}
                            </p>
                            <InputError message={form.errors.email} />
                        </div>
                    )}

                    <div className="grid grid-cols-2 gap-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="share-level">
                                {t('files.share.level')}
                            </Label>
                            <NativeSelect
                                id="share-level"
                                value={
                                    levels.includes(form.data.level)
                                        ? form.data.level
                                        : 'view'
                                }
                                onChange={(e) =>
                                    form.setData(
                                        'level',
                                        e.target.value as AccessLevel,
                                    )
                                }
                            >
                                {levels.map((level) => (
                                    <option key={level} value={level}>
                                        {t(`files.levels.${level}`)}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={form.errors.level} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="share-expires">
                                {t('files.share.expires')}
                            </Label>
                            <Input
                                id="share-expires"
                                type="date"
                                value={form.data.expires_at}
                                onChange={(e) =>
                                    form.setData('expires_at', e.target.value)
                                }
                            />
                            <InputError message={form.errors.expires_at} />
                        </div>
                    </div>
                    <Label className="flex items-center gap-2 font-normal">
                        <Checkbox
                            checked={form.data.allow_download}
                            onCheckedChange={(checked) =>
                                form.setData('allow_download', checked === true)
                            }
                        />
                        {t('files.share.allowDownload')}
                    </Label>
                    <Button
                        type="submit"
                        disabled={form.processing}
                        className="self-end"
                    >
                        {form.processing && <Spinner />}
                        {t('files.share.submit')}
                    </Button>
                </form>

                {link && (
                    <div className="flex flex-col gap-2 rounded-lg border bg-muted/40 p-3">
                        <p className="text-sm">{t('files.share.linkReady')}</p>
                        <div className="flex gap-2">
                            <Input
                                readOnly
                                value={link}
                                dir="ltr"
                                className="font-mono text-xs"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => void copy(link)}
                            >
                                <Copy className="size-4" />
                                {copied
                                    ? t('files.share.copied')
                                    : t('files.share.copy')}
                            </Button>
                        </div>
                    </div>
                )}

                {!(item.type === 'folder' && item.is_root) && (
                    <div className="flex flex-wrap items-center gap-2 border-t pt-3">
                        <p className="me-auto text-xs text-muted-foreground">
                            {item.restricted
                                ? t('files.share.lockedHint')
                                : t('files.share.lockHint')}
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                router.post(
                                    restrict.url(target),
                                    { restricted: !item.restricted },
                                    KEEP,
                                )
                            }
                        >
                            {item.restricted ? (
                                <LockOpen className="size-4" />
                            ) : (
                                <Lock className="size-4" />
                            )}
                            {item.restricted
                                ? t('files.share.unlock')
                                : t('files.share.lock')}
                        </Button>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
