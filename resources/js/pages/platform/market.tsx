import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Facts, Field, Panel } from '@/components/erp/bits';
import { ACT, FormDialog, KEEP } from '@/components/erp/dialogs';
import { Pager, useDates } from '@/components/platform/bits';
import type { Pagination } from '@/components/platform/bits';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { show as showCompany } from '@/routes/platform/companies';
import {
    close,
    index,
    verification,
    visibility,
} from '@/routes/platform/market';
import { index as users } from '@/routes/platform/users';

type Person = { name: string; email: string };
type Report = {
    id: number;
    type: 'profile' | 'project' | 'offer';
    reason: string;
    body: string | null;
    note: string | null;
    reporter: Person | null;
    created_at: string;
    subject: {
        name: string;
        url?: string;
        email?: string;
        hidden?: boolean;
        verified?: boolean;
        person?: Person;
        company?: { id: number; name: string } | null;
        by?: 'freelancer' | 'company';
    } | null;
    subject_id: number;
};
type Verification = Person & {
    id: number;
    url: string;
    kind: string;
    number: string;
};
type Hidden = { type: 'profile' | 'project'; id: number; name: string };
type Asking =
    | { do: 'hide'; type: string; id: number; name: string }
    | { do: 'close'; id: number; name: string };

function FindPerson({ email }: { email: string }) {
    return (
        <Link
            href={users({ query: { q: email } })}
            className="text-primary hover:underline"
        >
            <bdi>{email}</bdi>
        </Link>
    );
}

/**
 * The marketplace for platform admins: what people reported, who asked
 * for the verified badge, and what's taken down.
 */
export default function PlatformMarket({
    open,
    closed,
    reports,
    pagination,
    verifications,
    hidden,
}: {
    open: boolean;
    closed: boolean;
    reports: Report[];
    pagination: Pagination;
    verifications: Verification[];
    hidden: Hidden[];
}) {
    const { t } = useTranslation();
    const { dateTime } = useDates();
    const [asking, setAsking] = useState<Asking | null>(null);

    const show = (type: string, id: number) =>
        router.post(visibility.url({ type, id }), { hidden: false }, ACT);
    const decide = (id: number, approved: boolean) =>
        router.post(verification.url({ profile: id }), { approved }, ACT);

    return (
        <>
            <Head title={t('platform.nav.market')} />
            {!open && (
                <p className="rounded-lg bg-amber-500/10 px-3 py-2 text-sm text-amber-800 dark:text-amber-300">
                    {t('platform.market.closedNotice')}
                </p>
            )}

            <Panel title={t('platform.market.verifications')}>
                {verifications.length === 0 ? (
                    <Nothing>{t('platform.market.noVerifications')}</Nothing>
                ) : (
                    <ul className="grid gap-3 text-sm">
                        {verifications.map((row) => (
                            <li
                                key={row.id}
                                className="flex flex-wrap items-center gap-x-4 gap-y-2"
                            >
                                <span className="me-auto grid">
                                    <a
                                        href={row.url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="font-medium hover:underline"
                                        dir="auto"
                                    >
                                        {row.name}
                                    </a>
                                    <span className="text-muted-foreground">
                                        {t(`market.verifyKinds.${row.kind}`)}{' '}
                                        <bdi
                                            dir="ltr"
                                            className="font-medium text-foreground select-all"
                                        >
                                            {row.number}
                                        </bdi>
                                    </span>
                                </span>
                                <Button
                                    size="sm"
                                    onClick={() => decide(row.id, true)}
                                >
                                    {t('platform.market.approve')}
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => decide(row.id, false)}
                                >
                                    {t('platform.market.reject')}
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>

            <Panel
                title={t(
                    closed
                        ? 'platform.market.closedReports'
                        : 'platform.market.reports',
                )}
                action={
                    <Button size="sm" variant="ghost" asChild>
                        <Link
                            href={index(closed ? {} : { query: { closed: 1 } })}
                        >
                            {t(
                                closed
                                    ? 'platform.market.showOpen'
                                    : 'platform.market.showClosed',
                            )}
                        </Link>
                    </Button>
                }
            >
                {reports.length === 0 ? (
                    <Nothing>{t('platform.market.noReports')}</Nothing>
                ) : (
                    <ul className="grid gap-4 text-sm">
                        {reports.map((report) => (
                            <li
                                key={report.id}
                                className="grid gap-2 border-b pb-4 last:border-0 last:pb-0"
                            >
                                <p className="flex flex-wrap items-baseline gap-x-2">
                                    <span className="font-medium">
                                        {t(`market.reasons.${report.reason}`)}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        <Facts
                                            of={[
                                                t(
                                                    `platform.market.types.${report.type}`,
                                                ),
                                                dateTime(report.created_at),
                                            ]}
                                        />
                                    </span>
                                </p>
                                <p>
                                    {report.subject?.url ? (
                                        <a
                                            href={report.subject.url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="hover:underline"
                                            dir="auto"
                                        >
                                            {report.subject.name}
                                        </a>
                                    ) : (
                                        <bdi>
                                            {report.subject?.name ??
                                                t('platform.market.gone')}
                                        </bdi>
                                    )}
                                </p>
                                {report.body && (
                                    <p
                                        className="rounded-lg bg-muted p-3 whitespace-pre-line"
                                        dir="auto"
                                    >
                                        {report.body}
                                    </p>
                                )}
                                <p className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                    {report.reporter && (
                                        <span>
                                            {t('platform.market.from')}{' '}
                                            <FindPerson
                                                email={report.reporter.email}
                                            />
                                        </span>
                                    )}
                                    {(report.subject?.email ??
                                        report.subject?.person?.email) && (
                                        <span>
                                            {t('platform.market.freelancer')}{' '}
                                            <FindPerson
                                                email={
                                                    report.subject?.email ??
                                                    report.subject?.person
                                                        ?.email ??
                                                    ''
                                                }
                                            />
                                        </span>
                                    )}
                                    {report.subject?.company && (
                                        <span>
                                            {t('platform.company')}{' '}
                                            <Link
                                                href={showCompany({
                                                    platformCompany:
                                                        report.subject.company
                                                            .id,
                                                })}
                                                className="text-primary hover:underline"
                                            >
                                                <bdi>
                                                    {
                                                        report.subject.company
                                                            .name
                                                    }
                                                </bdi>
                                            </Link>
                                        </span>
                                    )}
                                </p>
                                {closed ? (
                                    report.note && (
                                        <p dir="auto">{report.note}</p>
                                    )
                                ) : (
                                    <div className="flex flex-wrap gap-2">
                                        {report.type !== 'offer' &&
                                            report.subject &&
                                            !report.subject.hidden && (
                                                <Button
                                                    size="sm"
                                                    variant="destructive"
                                                    onClick={() =>
                                                        setAsking({
                                                            do: 'hide',
                                                            type: report.type,
                                                            id: report.subject_id,
                                                            name:
                                                                report.subject
                                                                    ?.name ??
                                                                '',
                                                        })
                                                    }
                                                >
                                                    {t('platform.market.hide')}
                                                </Button>
                                            )}
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                setAsking({
                                                    do: 'close',
                                                    id: report.id,
                                                    name:
                                                        report.subject?.name ??
                                                        '',
                                                })
                                            }
                                        >
                                            {t('platform.market.close')}
                                        </Button>
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>
            <Pager pagination={pagination} />

            {hidden.length > 0 && (
                <Panel title={t('platform.market.hidden')}>
                    <ul className="grid gap-2 text-sm">
                        {hidden.map((row) => (
                            <li
                                key={`${row.type}-${row.id}`}
                                className="flex items-center gap-3"
                            >
                                <span className="me-auto">
                                    <Facts
                                        of={[
                                            row.name,
                                            t(
                                                `platform.market.types.${row.type}`,
                                            ),
                                        ]}
                                    />
                                </span>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => show(row.type, row.id)}
                                >
                                    {t('platform.market.show')}
                                </Button>
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}

            {asking && (
                <AskDialog
                    key={`${asking.do}-${asking.id}`}
                    asking={asking}
                    onClose={() => setAsking(null)}
                />
            )}
        </>
    );
}

function Nothing({ children }: { children: ReactNode }) {
    return <p className="text-sm text-muted-foreground">{children}</p>;
}

/** Why a page is taken down, or what was done about a report. */
function AskDialog({
    asking,
    onClose,
}: {
    asking: Asking;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({ text: '' });
    const errors = form.errors as Partial<Record<string, string>>;
    const hiding = asking.do === 'hide';

    const submit = () => {
        form.transform((data) =>
            hiding ? { hidden: true, reason: data.text } : { note: data.text },
        );
        form.post(
            hiding
                ? visibility.url({ type: asking.type, id: asking.id })
                : close.url({ report: asking.id }),
            { ...KEEP, onSuccess: onClose },
        );
    };

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t(hiding ? 'platform.market.hide' : 'platform.market.close')}
            description={asking.name}
            submitLabel={t(
                hiding ? 'platform.market.hide' : 'platform.market.close',
            )}
            destructive={hiding}
            processing={form.processing}
            onSubmit={submit}
        >
            <Field
                id="ask-text"
                label={t(hiding ? 'platform.reason' : 'platform.market.note')}
                error={errors.reason ?? errors.note}
            >
                <Textarea
                    id="ask-text"
                    rows={3}
                    maxLength={500}
                    required={hiding}
                    value={form.data.text}
                    onChange={(e) => form.setData('text', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}
