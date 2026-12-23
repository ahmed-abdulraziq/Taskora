import { Head, Link, router, useForm } from '@inertiajs/react';
import { Plus, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Empty,
    ErpPage,
    Facts,
    Field,
    Pager,
    Panel,
    useErpFormat,
    ViewTabs,
} from '@/components/erp/bits';
import { ACT, FormDialog, KEEP, ReasonDialog } from '@/components/erp/dialogs';
import { BalanceBar, LeavePill, useDays } from '@/components/erp/people';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { leaveDays } from '@/lib/leave';
import { index as erpHome } from '@/routes/erp';
import {
    approve,
    balances as balancesPage,
    cancel,
    index as leaveIndex,
    reject,
    store,
} from '@/routes/erp/leave';
import type {
    ErpPerson,
    LeaveBalance,
    LeavePart,
    LeaveRequest,
    LeaveStatus,
    LeaveType,
    Paginated,
} from '@/types';

const VIEWS = ['mine', 'review', 'all'] as const;
const STATUSES = ['submitted', 'approved', 'rejected', 'cancelled'] as const;
const PARTS = ['full', 'morning', 'afternoon'] as const;

type View = (typeof VIEWS)[number];
type Props = {
    requests: Paginated<LeaveRequest>;
    filters: { view: View; status: LeaveStatus | null };
    reviews: boolean;
    runs: boolean;
    waiting: number;
    types: LeaveType[];
    balances: LeaveBalance[];
    people: ErpPerson[];
    today: string;
    workWeek: number[];
    holidays: Record<string, string>;
};

/** Everyone's own leave with its balance, and what a manager decides on. */
export default function Leave(props: Props) {
    const { requests, filters, reviews, runs, waiting, types, balances } =
        props;
    const { t } = useTranslation();
    const [asking, setAsking] = useState(false);
    const [closing, setClosing] = useState<{
        request: LeaveRequest;
        how: 'reject' | 'cancel';
    } | null>(null);

    const go = (next: Partial<Props['filters']>) => {
        const query = Object.fromEntries(
            Object.entries({ ...filters, ...next }).filter(([, v]) => v),
        );
        router.get(leaveIndex.url(), query, {
            preserveScroll: true,
            preserveState: true,
        });
    };

    return (
        <>
            <Head title={t('nav.erpLeave')} />
            <ErpPage
                title={t('nav.erpLeave')}
                description={t('erp.leave.description')}
                actions={
                    <>
                        {reviews && (
                            <Button variant="outline" asChild>
                                <Link href={balancesPage()}>
                                    <UsersRound />
                                    {t('erp.leave.balancesTitle')}
                                </Link>
                            </Button>
                        )}
                        <Button onClick={() => setAsking(true)}>
                            <Plus />
                            {t(runs ? 'erp.leave.add' : 'erp.leave.ask')}
                        </Button>
                    </>
                }
            >
                {filters.view === 'mine' && (
                    <Panel title={t('erp.leave.myBalance')}>
                        <div className="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                            {balances.map((balance) => {
                                const type = types.find(
                                    (one) => one.id === balance.type_id,
                                );

                                return type && !type.archived ? (
                                    <BalanceBar
                                        key={type.id}
                                        name={type.name}
                                        balance={balance}
                                    />
                                ) : null;
                            })}
                        </div>
                    </Panel>
                )}

                <div className="flex flex-wrap items-center gap-2">
                    {reviews && (
                        <ViewTabs
                            views={VIEWS.map((value) => ({
                                value,
                                label: t(`erp.leave.views.${value}`),
                            }))}
                            value={filters.view}
                            waiting={waiting}
                            onChange={(view) => go({ view, status: null })}
                        />
                    )}
                    {filters.view !== 'review' && (
                        <NativeSelect
                            className="w-auto"
                            aria-label={t('erp.document.state')}
                            value={filters.status ?? ''}
                            onChange={(e) =>
                                go({
                                    status: (e.target.value ||
                                        null) as LeaveStatus | null,
                                })
                            }
                        >
                            <option value="">
                                {t('erp.document.allStates')}
                            </option>
                            {STATUSES.map((status) => (
                                <option key={status} value={status}>
                                    {t(`erp.leave.states.${status}`)}
                                </option>
                            ))}
                        </NativeSelect>
                    )}
                </div>

                {requests.data.length === 0 ? (
                    <Empty
                        title={t(
                            filters.view === 'review'
                                ? 'erp.leave.nothingWaiting'
                                : 'erp.leave.emptyTitle',
                        )}
                    />
                ) : (
                    <ul className="divide-y rounded-2xl border bg-card">
                        {requests.data.map((request) => (
                            <Row
                                key={request.id}
                                request={request}
                                showPerson={filters.view !== 'mine'}
                                onClose={(how) => setClosing({ request, how })}
                            />
                        ))}
                    </ul>
                )}
                <Pager page={requests} />
            </ErpPage>

            {asking && (
                <AskDialog {...props} onClose={() => setAsking(false)} />
            )}
            <ReasonDialog
                url={
                    closing
                        ? (closing.how === 'reject' ? reject : cancel).url({
                              leaveRequest: closing.request.id,
                          })
                        : ''
                }
                field="note"
                open={closing !== null}
                onClose={() => setClosing(null)}
                title={t(
                    closing?.how === 'cancel'
                        ? 'erp.leave.cancelTitle'
                        : 'erp.leave.rejectTitle',
                )}
                description={t('erp.people.noteHelp')}
                label={t('erp.people.note')}
                submitLabel={t(
                    closing?.how === 'cancel'
                        ? 'erp.leave.cancel'
                        : 'erp.people.reject',
                )}
            />
        </>
    );
}

function Row({
    request,
    showPerson,
    onClose,
}: {
    request: LeaveRequest;
    showPerson: boolean;
    onClose: (how: 'reject' | 'cancel') => void;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const days = useDays();
    const params = { leaveRequest: request.id };
    const when =
        request.starts_on === request.ends_on
            ? date(request.starts_on)
            : t('erp.leave.range', {
                  from: date(request.starts_on),
                  to: date(request.ends_on),
              });
    // Taking your own request back needs no reason; someone else's does.
    const cancelRequest = () => {
        if (showPerson) {
            onClose('cancel');
        } else if (window.confirm(t('erp.leave.confirmCancel'))) {
            router.post(cancel.url(params), {}, ACT);
        }
    };

    return (
        <li className="flex flex-wrap items-start gap-x-4 gap-y-2 p-4">
            <div className="me-auto min-w-0 flex-1 basis-60 space-y-1">
                <p className="flex flex-wrap items-center gap-2">
                    <span className="font-medium" dir="auto">
                        {showPerson && request.user ? request.user.name : when}
                    </span>
                    <LeavePill status={request.status} />
                </p>
                <p className="text-sm text-muted-foreground">
                    <Facts
                        of={[
                            showPerson && when,
                            request.type.name,
                            days(request.days),
                            request.part !== 'full' &&
                                t(`erp.leave.parts.${request.part}`),
                        ]}
                    />
                </p>
                {request.reason && (
                    <p className="text-sm" dir="auto">
                        {request.reason}
                    </p>
                )}
                {typeof request.left === 'number' && (
                    <p className="text-sm text-muted-foreground">
                        {t('erp.leave.leftAfter', { days: days(request.left) })}
                    </p>
                )}
                {request.review_note && (
                    <p className="text-sm" dir="auto">
                        {request.reviewer
                            ? `${request.reviewer.name}: ${request.review_note}`
                            : request.review_note}
                    </p>
                )}
            </div>
            <div className="flex w-full flex-wrap gap-2 empty:hidden sm:w-auto">
                {request.can.review && (
                    <>
                        <Button
                            size="sm"
                            onClick={() =>
                                router.post(approve.url(params), {}, ACT)
                            }
                        >
                            {t('erp.people.approve')}
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => onClose('reject')}
                        >
                            {t('erp.people.reject')}
                        </Button>
                    </>
                )}
                {request.can.cancel && (
                    <Button size="sm" variant="ghost" onClick={cancelRequest}>
                        {t('erp.leave.cancel')}
                    </Button>
                )}
            </div>
        </li>
    );
}

function AskDialog({
    types,
    balances,
    people,
    runs,
    today,
    workWeek,
    holidays,
    onClose,
}: Props & { onClose: () => void }) {
    const { t } = useTranslation();
    const say = useDays();
    const open = types.filter((type) => !type.archived);
    const form = useForm({
        user_id: '',
        leave_type_id: String(open[0]?.id ?? ''),
        starts_on: today,
        ends_on: today,
        part: 'full' as LeavePart,
        reason: '',
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const { data } = form;
    const type = open.find((one) => String(one.id) === data.leave_type_id);
    const half = data.part !== 'full';
    const days = leaveDays({
        from: data.starts_on,
        to: data.ends_on,
        part: data.part,
        countsWeekends: type?.counts_weekends ?? false,
        workWeek,
        holidays,
    });
    const left =
        data.user_id === ''
            ? balances.find((one) => one.type_id === type?.id)?.left
            : null;

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t(runs ? 'erp.leave.add' : 'erp.leave.ask')}
            description={t(
                data.user_id === ''
                    ? 'erp.leave.askHelp'
                    : 'erp.leave.recordHelp',
            )}
            submitLabel={t(
                data.user_id === '' ? 'erp.people.send' : 'common.save',
            )}
            processing={form.processing}
            onSubmit={() =>
                form.post(store.url(), { ...KEEP, onSuccess: onClose })
            }
            error={errors.leave}
        >
            {runs && (
                <Field
                    id="lv-person"
                    label={t('erp.people.person')}
                    error={errors.user_id}
                >
                    <NativeSelect
                        id="lv-person"
                        value={data.user_id}
                        onChange={(e) =>
                            form.setData('user_id', e.target.value)
                        }
                    >
                        <option value="">{t('erp.people.forMe')}</option>
                        {people.map((person) => (
                            <option key={person.id} value={person.id}>
                                {person.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            )}
            <div className="grid grid-cols-2 gap-4">
                <Field
                    id="lv-type"
                    label={t('erp.leave.type')}
                    error={errors.leave_type_id}
                    hint={
                        typeof left === 'number'
                            ? t('erp.leave.leftNow', { days: say(left) })
                            : undefined
                    }
                >
                    <NativeSelect
                        id="lv-type"
                        value={data.leave_type_id}
                        onChange={(e) =>
                            form.setData('leave_type_id', e.target.value)
                        }
                    >
                        {open.map((one) => (
                            <option key={one.id} value={one.id}>
                                {one.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="lv-part"
                    label={t('erp.leave.part')}
                    error={errors.part}
                >
                    <NativeSelect
                        id="lv-part"
                        value={data.part}
                        onChange={(e) =>
                            form.setData('part', e.target.value as LeavePart)
                        }
                    >
                        {PARTS.map((part) => (
                            <option key={part} value={part}>
                                {t(`erp.leave.parts.${part}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="lv-from"
                    label={t(half ? 'erp.leave.day' : 'erp.leave.from')}
                    error={errors.starts_on}
                >
                    <Input
                        id="lv-from"
                        type="date"
                        required
                        value={data.starts_on}
                        onChange={(e) =>
                            form.setData({
                                ...data,
                                starts_on: e.target.value,
                                ends_on:
                                    half || data.ends_on < e.target.value
                                        ? e.target.value
                                        : data.ends_on,
                            })
                        }
                    />
                </Field>
                {!half && (
                    <Field
                        id="lv-to"
                        label={t('erp.leave.to')}
                        error={errors.ends_on}
                    >
                        <Input
                            id="lv-to"
                            type="date"
                            required
                            min={data.starts_on}
                            value={data.ends_on}
                            onChange={(e) =>
                                form.setData('ends_on', e.target.value)
                            }
                        />
                    </Field>
                )}
            </div>
            <p className="rounded-lg bg-muted px-3 py-2 text-sm" role="status">
                {days > 0
                    ? t('erp.leave.takes', { days: say(days) })
                    : t('erp.leave.takesNone')}
            </p>
            <Field
                id="lv-reason"
                label={t('erp.leave.reason')}
                error={errors.reason}
                hint={t('erp.leave.reasonHint')}
            >
                <Textarea
                    id="lv-reason"
                    rows={2}
                    maxLength={500}
                    dir="auto"
                    value={data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

Leave.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpLeave', href: leaveIndex() },
    ],
};
