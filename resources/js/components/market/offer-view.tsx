import { Link, router, useForm } from '@inertiajs/react';
import { Handshake, Paperclip, Send, X } from 'lucide-react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Facts, Money, Panel, useErpFormat } from '@/components/erp/bits';
import { ACT, KEEP } from '@/components/erp/dialogs';
import { useShortDate } from '@/components/files/use-short-date';
import InputError from '@/components/input-error';
import {
    AgreementDialog,
    AgreementPanel,
    FileLink,
} from '@/components/market/agreement-panel';
import type { OfferUrls } from '@/components/market/agreement-panel';
import {
    Budget,
    Face,
    OfferPill,
    ReportButton,
    ReputationLine,
    VerifiedBadge,
} from '@/components/market/bits';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import { show as showProject } from '@/routes/freelance/projects';
import { show as showPerson } from '@/routes/freelance/people';
import type { OfferPageProps } from '@/types';

/**
 * One offer, from its first message to its last review, for either of
 * its sides.
 */
export function OfferView({
    page,
    urls,
}: {
    page: OfferPageProps;
    urls: OfferUrls;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const { side, offer, project, agreement, can } = page;
    const [choosing, setChoosing] = useState(false);
    const mine = side === 'freelancer';
    const { freelancer } = offer;

    return (
        <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <div className="grid gap-5 lg:order-2">
                {agreement ? (
                    <AgreementPanel
                        side={side}
                        agreement={agreement}
                        page={page}
                        urls={urls}
                    />
                ) : (
                    can.propose && (
                        <Panel title={t('market.decide')}>
                            <div className="grid gap-3 text-sm">
                                <p className="text-muted-foreground">
                                    {t('market.decideText')}
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    <Button onClick={() => setChoosing(true)}>
                                        <Handshake />
                                        {t('market.pick')}
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        onClick={() => {
                                            if (
                                                urls.decline &&
                                                window.confirm(
                                                    t('market.confirmDecline'),
                                                )
                                            ) {
                                                router.post(
                                                    urls.decline,
                                                    {},
                                                    ACT,
                                                );
                                            }
                                        }}
                                    >
                                        {t('market.decline')}
                                    </Button>
                                </div>
                            </div>
                        </Panel>
                    )
                )}
                <Panel title={t('market.project')}>
                    <div className="grid gap-2 text-sm">
                        <Link
                            href={showProject({ project: project.id })}
                            className="font-medium hover:underline"
                            dir="auto"
                        >
                            {project.title}
                        </Link>
                        <p>
                            <Budget
                                min={project.budget_min}
                                max={project.budget_max}
                                currency={project.currency}
                            />
                        </p>
                        {mine && (
                            <>
                                <p dir="auto">{project.company.name}</p>
                                <ReputationLine of={project.company} />
                            </>
                        )}
                        <div className="-ms-2">
                            <ReportButton subject="offer" id={offer.id} />
                        </div>
                    </div>
                </Panel>
            </div>

            <div className="grid min-w-0 gap-5">
                <Panel>
                    <div className="grid gap-4">
                        <div className="flex items-start gap-3">
                            <Face
                                name={freelancer.name}
                                url={freelancer.avatar_url}
                            />
                            <div className="me-auto min-w-0">
                                <p className="flex flex-wrap items-center gap-2 font-medium">
                                    {freelancer.slug ? (
                                        <Link
                                            href={showPerson({
                                                slug: freelancer.slug,
                                            })}
                                            className="hover:underline"
                                            dir="auto"
                                        >
                                            {freelancer.name}
                                        </Link>
                                    ) : (
                                        <bdi>{freelancer.name}</bdi>
                                    )}
                                    {freelancer.verified && <VerifiedBadge />}
                                </p>
                                {freelancer.headline && (
                                    <p
                                        className="text-sm text-muted-foreground"
                                        dir="auto"
                                    >
                                        {freelancer.headline}
                                    </p>
                                )}
                                {!mine && <ReputationLine of={freelancer} />}
                            </div>
                            <OfferPill
                                status={offer.status}
                                lost={offer.lost}
                            />
                        </div>
                        <p className="text-lg font-semibold">
                            <Money
                                amount={offer.amount}
                                currency={project.currency}
                            />{' '}
                            <span className="text-sm font-normal text-muted-foreground">
                                <Facts
                                    of={[
                                        t('market.inDays', { n: offer.days }),
                                        date(offer.created_at),
                                    ]}
                                />
                            </span>
                        </p>
                        <p className="text-sm whitespace-pre-line" dir="auto">
                            {offer.message}
                        </p>
                        {can.edit_offer && (
                            <div className="flex flex-wrap gap-2">
                                <Button variant="outline" size="sm" asChild>
                                    <Link
                                        href={showProject({
                                            project: project.id,
                                        })}
                                    >
                                        {t('market.editOffer')}
                                    </Link>
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => {
                                        if (
                                            urls.withdraw &&
                                            window.confirm(
                                                t('market.confirmWithdraw'),
                                            )
                                        ) {
                                            router.delete(urls.withdraw, ACT);
                                        }
                                    }}
                                >
                                    {t('market.withdraw')}
                                </Button>
                            </div>
                        )}
                    </div>
                </Panel>
                <Messages page={page} urls={urls} />
            </div>

            {choosing && urls.propose && (
                <AgreementDialog
                    page={page}
                    url={urls.propose}
                    onClose={() => setChoosing(false)}
                />
            )}
        </div>
    );
}

function Messages({ page, urls }: { page: OfferPageProps; urls: OfferUrls }) {
    const { t } = useTranslation();
    const when = useShortDate(true);
    const input = useRef<HTMLInputElement>(null);
    const form = useForm<{ body: string; file: File | null }>({
        body: '',
        file: null,
    });

    const send = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...(data.body.trim() ? { body: data.body } : {}),
            ...(data.file ? { file: data.file } : {}),
        }));
        form.post(urls.message, { ...KEEP, onSuccess: () => form.reset() });
    };

    return (
        <Panel title={t('market.messages')}>
            <div className="grid gap-4">
                {page.messages.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        {t('market.noMessages')}
                    </p>
                )}
                <ul className="grid gap-3">
                    {page.messages.map((message) => (
                        <li
                            key={message.id}
                            className={cn(
                                'grid max-w-[85%] gap-1.5 rounded-2xl px-3.5 py-2.5 text-sm',
                                message.mine
                                    ? 'justify-self-end bg-primary/10'
                                    : 'justify-self-start bg-muted',
                            )}
                        >
                            <p className="text-xs text-muted-foreground">
                                <Facts
                                    of={[
                                        message.author ??
                                            t('market.deletedUser'),
                                        when(message.created_at),
                                    ]}
                                />
                            </p>
                            {message.body && (
                                <p
                                    className="break-words whitespace-pre-line"
                                    dir="auto"
                                >
                                    {message.body}
                                </p>
                            )}
                            {message.file && (
                                <FileLink
                                    file={message.file}
                                    href={urls.file('messages', message.id)}
                                />
                            )}
                        </li>
                    ))}
                </ul>
                {page.can.talk ? (
                    <form onSubmit={send} className="grid gap-2">
                        <Textarea
                            rows={3}
                            maxLength={5000}
                            value={form.data.body}
                            onChange={(e) =>
                                form.setData('body', e.target.value)
                            }
                            placeholder={t('market.writeMessage')}
                            aria-label={t('market.writeMessage')}
                        />
                        <InputError
                            message={form.errors.body ?? form.errors.file}
                        />
                        <div className="flex flex-wrap items-center gap-2">
                            <input
                                ref={input}
                                type="file"
                                className="hidden"
                                aria-label={t('market.file')}
                                onChange={(e) => {
                                    form.setData(
                                        'file',
                                        e.target.files?.[0] ?? null,
                                    );
                                    e.target.value = '';
                                }}
                            />
                            {form.data.file ? (
                                <span className="flex min-w-0 items-center gap-1 rounded-lg border px-2 py-1 text-xs">
                                    <bdi className="truncate">
                                        {form.data.file.name}
                                    </bdi>
                                    <button
                                        type="button"
                                        aria-label={t('market.removeFile')}
                                        onClick={() =>
                                            form.setData('file', null)
                                        }
                                    >
                                        <X className="size-3.5" />
                                    </button>
                                </span>
                            ) : (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => input.current?.click()}
                                >
                                    <Paperclip />
                                    {t('market.addFile', {
                                        n: page.max_file_mb,
                                    })}
                                </Button>
                            )}
                            <Button
                                type="submit"
                                size="sm"
                                className="ms-auto"
                                disabled={
                                    form.processing ||
                                    (!form.data.body.trim() && !form.data.file)
                                }
                            >
                                <Send className="rtl:-scale-x-100" />
                                {t('market.send')}
                            </Button>
                        </div>
                    </form>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        {t('market.talkOver')}
                    </p>
                )}
            </div>
        </Panel>
    );
}
