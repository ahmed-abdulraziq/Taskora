import { Head, router, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Empty,
    ErpPage,
    Facts,
    Field,
    Pager,
    useErpFormat,
    ViewTabs,
} from '@/components/erp/bits';
import { ACT, FormDialog, KEEP, ReasonDialog } from '@/components/erp/dialogs';
import { LeavePill } from '@/components/erp/people';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { index as erpHome } from '@/routes/erp';
import { index as attendanceIndex } from '@/routes/erp/attendance';
import {
    approve,
    cancel,
    index as homeIndex,
    reject,
    store,
} from '@/routes/erp/home';
import type { ErpPerson, HomeRequest, Paginated } from '@/types';

const VIEWS = ['mine', 'review', 'all'] as const;
const LENGTHS = ['day', 'range', 'open'] as const;

type Props = {
    requests: Paginated<HomeRequest>;
    view: (typeof VIEWS)[number];
    reviews: boolean;
    waiting: number;
    people: ErpPerson[];
    today: string;
    workWeek: number[];
};

/** Asking to work from home, and what a manager decides on. */
export default function HomeWork(props: Props) {
    const { requests, view, reviews, waiting } = props;
    const { t } = useTranslation();
    const [asking, setAsking] = useState(false);
    const [closing, setClosing] = useState<{
        request: HomeRequest;
        how: 'reject' | 'cancel';
    } | null>(null);

    return (
        <>
            <Head title={t('erp.home.title')} />
            <ErpPage
                title={t('erp.home.title')}
                description={t('erp.home.description')}
                actions={
                    <Button onClick={() => setAsking(true)}>
                        <Plus />
                        {t('erp.home.ask')}
                    </Button>
                }
            >
                {reviews && (
                    <div className="flex">
                        <ViewTabs
                            views={VIEWS.map((value) => ({
                                value,
                                label: t(`erp.home.views.${value}`),
                            }))}
                            value={view}
                            waiting={waiting}
                            onChange={(next) =>
                                router.get(
                                    homeIndex.url(),
                                    { view: next },
                                    { preserveScroll: true },
                                )
                            }
                        />
                    </div>
                )}

                {requests.data.length === 0 ? (
                    <Empty
                        title={t(
                            view === 'review'
                                ? 'erp.leave.nothingWaiting'
                                : 'erp.home.empty',
                        )}
                    />
                ) : (
                    <ul className="divide-y rounded-2xl border bg-card">
                        {requests.data.map((request) => (
                            <Row
                                key={request.id}
                                request={request}
                                showPerson={view !== 'mine'}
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
                              homeRequest: closing.request.id,
                          })
                        : ''
                }
                field="note"
                open={closing !== null}
                onClose={() => setClosing(null)}
                title={t(
                    closing?.how === 'cancel'
                        ? 'erp.home.cancel'
                        : 'erp.home.reject',
                )}
                description={t('erp.people.noteHelp')}
                label={t('erp.people.note')}
                submitLabel={t(
                    closing?.how === 'cancel'
                        ? 'erp.home.cancel'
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
    request: HomeRequest;
    showPerson: boolean;
    onClose: (how: 'reject' | 'cancel') => void;
}) {
    const { t } = useTranslation();
    const { date, dayName } = useErpFormat();
    const params = { homeRequest: request.id };
    const when =
        request.ends_on === null
            ? t('erp.home.since', { from: date(request.starts_on) })
            : request.starts_on === request.ends_on
              ? date(request.starts_on)
              : t('erp.leave.range', {
                    from: date(request.starts_on),
                    to: date(request.ends_on),
                });
    // Taking your own request back needs no reason; someone else's does.
    const cancelRequest = () => {
        if (showPerson) {
            onClose('cancel');
        } else if (window.confirm(t('erp.home.confirmCancel'))) {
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
                <p className="text-sm text-muted-foreground empty:hidden">
                    <Facts
                        of={[
                            showPerson && when,
                            request.weekdays
                                ?.map(dayName)
                                .join(t('erp.home.and')),
                        ]}
                    />
                </p>
                {request.reason && (
                    <p className="text-sm" dir="auto">
                        {request.reason}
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
                        {t('erp.home.cancel')}
                    </Button>
                )}
            </div>
        </li>
    );
}

function AskDialog({
    people,
    today,
    workWeek,
    onClose,
}: Props & { onClose: () => void }) {
    const { t } = useTranslation();
    const { dayName } = useErpFormat();
    const [length, setLength] = useState<(typeof LENGTHS)[number]>('day');
    const form = useForm({
        user_id: '',
        starts_on: today,
        ends_on: today,
        weekdays: [] as number[],
        reason: '',
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const { data } = form;
    const mine = data.user_id === '';

    const send = () => {
        form.transform((all) => ({
            ...all,
            ends_on: { day: all.starts_on, range: all.ends_on, open: null }[
                length
            ],
            weekdays: length === 'day' ? [] : all.weekdays,
        }));
        form.post(store.url(), { ...KEEP, onSuccess: onClose });
    };

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('erp.home.ask')}
            description={t(mine ? 'erp.home.askHelp' : 'erp.leave.recordHelp')}
            submitLabel={t(mine ? 'erp.people.send' : 'common.save')}
            processing={form.processing}
            onSubmit={send}
        >
            {people.length > 0 && (
                <Field
                    id="hw-person"
                    label={t('erp.people.person')}
                    error={errors.user_id}
                >
                    <NativeSelect
                        id="hw-person"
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
            <Field id="hw-length" label={t('erp.leave.part')}>
                <NativeSelect
                    id="hw-length"
                    value={length}
                    onChange={(e) => setLength(e.target.value as typeof length)}
                >
                    {LENGTHS.map((one) => (
                        <option key={one} value={one}>
                            {t(`erp.home.lengths.${one}`)}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <div className="grid grid-cols-2 gap-4">
                <Field
                    id="hw-from"
                    label={t(
                        length === 'day' ? 'erp.leave.day' : 'erp.leave.from',
                    )}
                    error={errors.starts_on}
                >
                    <Input
                        id="hw-from"
                        type="date"
                        required
                        min={today}
                        value={data.starts_on}
                        onChange={(e) =>
                            form.setData({
                                ...data,
                                starts_on: e.target.value,
                                ends_on:
                                    data.ends_on < e.target.value
                                        ? e.target.value
                                        : data.ends_on,
                            })
                        }
                    />
                </Field>
                {length === 'range' && (
                    <Field
                        id="hw-to"
                        label={t('erp.leave.to')}
                        error={errors.ends_on}
                    >
                        <Input
                            id="hw-to"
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
            {length !== 'day' && (
                <Field
                    id="hw-days"
                    label={t('erp.home.weekdays')}
                    hint={t('erp.home.weekdaysHint')}
                    error={errors.weekdays}
                >
                    <ToggleGroup
                        id="hw-days"
                        type="multiple"
                        variant="outline"
                        className="flex-wrap justify-start"
                        value={data.weekdays.map(String)}
                        onValueChange={(days) =>
                            form.setData('weekdays', days.map(Number))
                        }
                    >
                        {workWeek.map((day) => (
                            <ToggleGroupItem
                                key={day}
                                value={String(day)}
                                className="flex-none px-3"
                            >
                                {dayName(day)}
                            </ToggleGroupItem>
                        ))}
                    </ToggleGroup>
                </Field>
            )}
            <Field
                id="hw-reason"
                label={t('erp.leave.reason')}
                error={errors.reason}
                hint={t('erp.leave.reasonHint')}
            >
                <Textarea
                    id="hw-reason"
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

HomeWork.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpAttendance', href: attendanceIndex() },
        { title: 'erp.home.title', href: homeIndex() },
    ],
};
