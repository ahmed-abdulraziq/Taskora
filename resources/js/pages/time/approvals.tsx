import { Head, Link, router, useForm } from '@inertiajs/react';
import { Check, Eye, FolderOpen, RotateCcw, X } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { ItemIcon } from '@/components/files/file-icon';
import InputError from '@/components/input-error';
import { PersonAvatar } from '@/components/projects/bits';
import { TimesheetStatusBadge } from '@/components/time/status-badge';
import { TimesheetTable } from '@/components/time/timesheet-grid';
import { useDayFormat } from '@/components/time/week-label';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { formatDuration } from '@/lib/duration';
import { dashboard as companyDashboard } from '@/routes/company';
import { index } from '@/routes/approvals';
import { index as filesIndex } from '@/routes/files';
import {
    approve as approveAccess,
    reject as rejectAccess,
} from '@/routes/files/requests';
import { approve, reject, reopen } from '@/routes/timesheets';
import type {
    AccessRequestRow,
    Person,
    TimesheetGrid,
    TimesheetSummary,
} from '@/types';

type Detail = TimesheetGrid & { id: number; user: Person };

type Props = {
    pending: TimesheetSummary[];
    recent: TimesheetSummary[];
    canReopen: boolean;
    reviewsTime: boolean;
    accessRequests: AccessRequestRow[];
    detail?: Detail | null;
};

const KEEP = { preserveScroll: true, preserveState: true } as const;

/**
 * Timesheet approval (T-210): the weeks waiting for this reviewer, a look
 * at one week's grid, and the weeks reviewed in the last 30 days. File
 * access requests this person can decide show first (T-408).
 */
export default function Approvals({
    pending,
    recent,
    canReopen,
    reviewsTime,
    accessRequests,
    detail,
}: Props) {
    const { t } = useTranslation();
    const [rejecting, setRejecting] = useState<TimesheetSummary | null>(null);
    const [reopening, setReopening] = useState<TimesheetSummary | null>(null);

    const view = (sheet: TimesheetSummary | null) =>
        router.get(
            index.url(undefined, {
                query: sheet ? { timesheet: sheet.id } : {},
            }),
            {},
            { ...KEEP, only: ['detail'] },
        );

    return (
        <>
            <Head title={t('approvals.title')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="space-y-1">
                    <h1 className="text-2xl font-semibold">
                        {t('approvals.title')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t('approvals.intro')}
                    </p>
                </div>

                {accessRequests.length > 0 && (
                    <AccessRequests requests={accessRequests} />
                )}

                {reviewsTime && (
                    <>
                        <SheetList
                            title={t('approvals.pending', {
                                count: pending.length,
                            })}
                            empty={t('approvals.nothingPending')}
                            sheets={pending}
                            actions={(sheet) => (
                                <>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => view(sheet)}
                                    >
                                        <Eye className="size-4" />
                                        {t('approvals.view')}
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => setRejecting(sheet)}
                                    >
                                        <X className="size-4" />
                                        {t('approvals.reject')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            router.post(
                                                approve.url({
                                                    timesheet: sheet.id,
                                                }),
                                                {},
                                                KEEP,
                                            )
                                        }
                                    >
                                        <Check className="size-4" />
                                        {t('approvals.approve')}
                                    </Button>
                                </>
                            )}
                        />

                        {detail && (
                            <section className="flex flex-col gap-3 rounded-2xl border bg-card p-5">
                                <div className="flex flex-wrap items-center gap-2">
                                    <PersonAvatar person={detail.user} />
                                    <strong className="me-auto">
                                        {detail.user.name}
                                    </strong>
                                    <TimesheetStatusBadge
                                        status={detail.status}
                                    />
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => view(null)}
                                    >
                                        {t('common.close')}
                                    </Button>
                                </div>
                                <TimesheetTable sheet={detail} readOnly />
                            </section>
                        )}

                        <SheetList
                            title={t('approvals.recent')}
                            empty={t('approvals.nothingRecent')}
                            sheets={recent}
                            actions={(sheet) => (
                                <>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => view(sheet)}
                                    >
                                        <Eye className="size-4" />
                                        {t('approvals.view')}
                                    </Button>
                                    {canReopen && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => setReopening(sheet)}
                                        >
                                            <RotateCcw className="size-4" />
                                            {t('approvals.reopen')}
                                        </Button>
                                    )}
                                </>
                            )}
                        />
                    </>
                )}
            </div>

            <NoteDialog
                sheet={rejecting}
                onClose={() => setRejecting(null)}
                field="note"
                required
                title={t('approvals.rejectTitle')}
                description={t('approvals.rejectHint')}
                submitLabel={t('approvals.reject')}
                url={(id) => reject.url({ timesheet: id })}
            />
            <NoteDialog
                sheet={reopening}
                onClose={() => setReopening(null)}
                field="reason"
                title={t('approvals.reopenTitle')}
                description={t('approvals.reopenHint')}
                submitLabel={t('approvals.reopen')}
                url={(id) => reopen.url({ timesheet: id })}
            />
        </>
    );
}

function AccessRequests({ requests }: { requests: AccessRequestRow[] }) {
    const { t } = useTranslation();

    const decide = (url: string) => router.post(url, {}, KEEP);

    return (
        <section className="rounded-2xl border bg-card">
            <h2 className="border-b px-4 py-3 text-base font-semibold">
                {t('approvals.accessRequests', { count: requests.length })}
            </h2>
            <ul className="divide-y">
                {requests.map((request) => (
                    <li
                        key={request.id}
                        className="flex flex-wrap items-center gap-3 px-4 py-3"
                    >
                        <PersonAvatar person={request.person} />
                        <div className="me-auto min-w-0">
                            <p className="truncate font-medium">
                                {t('approvals.accessWants', {
                                    name: request.person.name,
                                    level: t(`files.levels.${request.level}`),
                                })}
                            </p>
                            {request.item && (
                                <p className="flex items-center gap-1.5 truncate text-sm text-muted-foreground">
                                    <ItemIcon
                                        item={request.item}
                                        className="size-4"
                                    />
                                    <span dir="auto">{request.item.name}</span>
                                </p>
                            )}
                        </div>
                        <div className="flex items-center gap-1.5">
                            {request.item && (
                                <Button variant="ghost" size="sm" asChild>
                                    <Link
                                        href={filesIndex.url(undefined, {
                                            query:
                                                request.item.type === 'folder'
                                                    ? {
                                                          folder: request.item
                                                              .id,
                                                      }
                                                    : {
                                                          folder: request.item
                                                              .folder_id,
                                                          file: request.item.id,
                                                      },
                                        })}
                                    >
                                        <FolderOpen className="size-4" />
                                        {t('files.open')}
                                    </Link>
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    decide(
                                        rejectAccess.url({
                                            accessRequest: request.id,
                                        }),
                                    )
                                }
                            >
                                <X className="size-4" />
                                {t('approvals.reject')}
                            </Button>
                            <Button
                                size="sm"
                                onClick={() =>
                                    decide(
                                        approveAccess.url({
                                            accessRequest: request.id,
                                        }),
                                    )
                                }
                            >
                                <Check className="size-4" />
                                {t('approvals.approve')}
                            </Button>
                        </div>
                        {request.message && (
                            <p
                                className="w-full text-sm text-muted-foreground"
                                dir="auto"
                            >
                                {request.message}
                            </p>
                        )}
                    </li>
                ))}
            </ul>
        </section>
    );
}

function SheetList({
    title,
    empty,
    sheets,
    actions,
}: {
    title: string;
    empty: string;
    sheets: TimesheetSummary[];
    actions: (sheet: TimesheetSummary) => React.ReactNode;
}) {
    const { t } = useTranslation();
    const format = useDayFormat();

    const weekEnd = (start: string) => {
        const [y, m, d] = start.split('-').map(Number);
        const end = new Date(y, m - 1, d + 6);
        const pad = (n: number) => String(n).padStart(2, '0');

        return `${end.getFullYear()}-${pad(end.getMonth() + 1)}-${pad(end.getDate())}`;
    };

    return (
        <section className="rounded-2xl border bg-card">
            <h2 className="border-b px-4 py-3 text-base font-semibold">
                {title}
            </h2>
            {sheets.length === 0 ? (
                <p className="p-4 text-sm text-muted-foreground">{empty}</p>
            ) : (
                <ul className="divide-y">
                    {sheets.map((sheet) => (
                        <li
                            key={sheet.id}
                            className="flex flex-wrap items-center gap-3 px-4 py-3"
                        >
                            {sheet.user && <PersonAvatar person={sheet.user} />}
                            <div className="me-auto min-w-0">
                                <p className="truncate font-medium">
                                    {sheet.user?.name}
                                </p>
                                <p className="truncate text-xs text-muted-foreground">
                                    {[
                                        sheet.user?.job_title,
                                        sheet.user?.department,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </p>
                            </div>
                            <span className="text-sm text-muted-foreground">
                                {format.range(
                                    sheet.week_start,
                                    weekEnd(sheet.week_start),
                                )}
                            </span>
                            <span className="text-sm tabular-nums" dir="ltr">
                                {formatDuration(sheet.total_seconds)}
                            </span>
                            {sheet.billable_seconds !== undefined && (
                                <span className="text-xs text-muted-foreground">
                                    {t('approvals.billable', {
                                        hours: formatDuration(
                                            sheet.billable_seconds,
                                        ),
                                    })}
                                </span>
                            )}
                            <TimesheetStatusBadge status={sheet.status} />
                            <div className="flex items-center gap-1.5">
                                {actions(sheet)}
                            </div>
                            {sheet.review_note && (
                                <p
                                    className="w-full text-sm text-muted-foreground"
                                    dir="auto"
                                >
                                    {sheet.review_note}
                                </p>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

function NoteDialog({
    sheet,
    onClose,
    field,
    required = false,
    title,
    description,
    submitLabel,
    url,
}: {
    sheet: TimesheetSummary | null;
    onClose: () => void;
    field: 'note' | 'reason';
    required?: boolean;
    title: string;
    description: string;
    submitLabel: string;
    url: (id: number) => string;
}) {
    const { t } = useTranslation();
    const form = useForm<Record<string, string>>({ [field]: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (!sheet) {
            return;
        }

        form.post(url(sheet.id), {
            ...KEEP,
            onSuccess: () => {
                form.reset();
                onClose();
            },
        });
    };

    return (
        <Dialog open={sheet !== null} onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-1.5">
                        <Label htmlFor={`approval-${field}`}>
                            {t(`approvals.${field}`)}
                        </Label>
                        <Textarea
                            id={`approval-${field}`}
                            value={form.data[field]}
                            required={required}
                            maxLength={500}
                            dir="auto"
                            onChange={(e) =>
                                form.setData(field, e.target.value)
                            }
                        />
                        <InputError message={form.errors[field]} />
                    </div>
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="ghost" onClick={onClose}>
                            {t('common.cancel')}
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {submitLabel}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

Approvals.layout = {
    breadcrumbs: [
        { title: 'nav.dashboard', href: companyDashboard() },
        { title: 'nav.approvals', href: index() },
    ],
};
