import { Head, router, setLayoutProps, usePage } from '@inertiajs/react';
import { Check, Pencil, Plus, Settings2, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Empty,
    ErpPage,
    Pager,
    Pill,
    useErpFormat,
    ViewTabs,
} from '@/components/erp/bits';
import { ACT, confirmDelete } from '@/components/erp/dialogs';
import { NativeSelect } from '@/components/native-select';
import { PersonAvatar } from '@/components/projects/bits';
import {
    AskDialog,
    DecideDialog,
    RequestTypeDialog,
} from '@/components/requests/dialogs';
import { Button } from '@/components/ui/button';
import { cancel, index } from '@/routes/requests';
import { destroy as destroyType, start } from '@/routes/requests/types';
import type {
    Paginated,
    RequestStatus,
    RequestType,
    RequestView,
    StaffRequest,
} from '@/types';

const TONES = {
    pending: 'warn',
    approved: 'good',
    rejected: 'bad',
    cancelled: 'neutral',
} as const;
const STATUSES = Object.keys(TONES) as RequestStatus[];

type Props = {
    view: RequestView;
    status: RequestStatus | null;
    requests: Paginated<StaffRequest>;
    types: RequestType[];
    runs: boolean;
    people: { id: number; name: string }[];
};

/** What people ask the company for, other than leave and money. */
export default function Requests({
    view,
    status,
    requests,
    types,
    runs,
    people,
}: Props) {
    const { t } = useTranslation();
    const { requestsWaiting } = usePage().props;
    const [asking, setAsking] = useState(false);
    const [kinds, setKinds] = useState(false);
    const [deciding, setDeciding] = useState<{
        request: StaffRequest;
        approving: boolean;
    } | null>(null);
    const open = types.filter((type) => type.open);

    setLayoutProps({
        breadcrumbs: [{ title: t('requests.title'), href: index() }],
    });

    const show = (next: RequestView, by: string = '') =>
        router.get(
            index.url(undefined, {
                query: { view: next, ...(by && { status: by }) },
            }),
            {},
            { preserveScroll: true },
        );
    const views: RequestView[] = [
        'mine',
        'review',
        ...(runs ? ['all' as const] : []),
    ];

    return (
        <>
            <Head title={t('requests.title')} />
            <ErpPage
                title={t('requests.title')}
                description={t('requests.description')}
                actions={
                    <>
                        {runs && (
                            <Button
                                variant="outline"
                                aria-pressed={kinds}
                                onClick={() => setKinds(!kinds)}
                            >
                                <Settings2 />
                                {t(
                                    kinds
                                        ? 'requests.backToList'
                                        : 'requests.types',
                                )}
                            </Button>
                        )}
                        {open.length > 0 && (
                            <Button onClick={() => setAsking(true)}>
                                <Plus />
                                {t('requests.new')}
                            </Button>
                        )}
                    </>
                }
            >
                {kinds ? (
                    <Kinds types={types} people={people} />
                ) : (
                    <>
                        <div className="flex flex-wrap items-center gap-2">
                            <ViewTabs
                                views={views.map((value) => ({
                                    value,
                                    label: t(`requests.views.${value}`),
                                }))}
                                value={view}
                                waiting={requestsWaiting}
                                onChange={(next) => show(next)}
                            />
                            {view !== 'review' && (
                                <NativeSelect
                                    className="w-auto"
                                    aria-label={t('requests.anyStatus')}
                                    value={status ?? ''}
                                    onChange={(e) => show(view, e.target.value)}
                                >
                                    <option value="">
                                        {t('requests.anyStatus')}
                                    </option>
                                    {STATUSES.map((one) => (
                                        <option key={one} value={one}>
                                            {t(`requests.statuses.${one}`)}
                                        </option>
                                    ))}
                                </NativeSelect>
                            )}
                        </div>
                        {requests.data.length === 0 ? (
                            <Empty
                                title={t(`requests.empty.${view}`)}
                                text={t(
                                    types.length === 0
                                        ? runs
                                            ? 'requests.empty.noTypesRuns'
                                            : 'requests.empty.noTypes'
                                        : 'requests.empty.text',
                                )}
                            />
                        ) : (
                            <ul className="grid gap-3">
                                {requests.data.map((request) => (
                                    <RequestCard
                                        key={request.id}
                                        request={request}
                                        onDecide={(approving) =>
                                            setDeciding({ request, approving })
                                        }
                                    />
                                ))}
                            </ul>
                        )}
                        <Pager page={requests} />
                    </>
                )}
            </ErpPage>
            {asking && (
                <AskDialog types={open} onClose={() => setAsking(false)} />
            )}
            {deciding && (
                <DecideDialog {...deciding} onClose={() => setDeciding(null)} />
            )}
        </>
    );
}

function RequestCard({
    request,
    onDecide,
}: {
    request: StaffRequest;
    onDecide: (approving: boolean) => void;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const waits = request.waits_for;

    return (
        <li className="grid gap-3 rounded-2xl border bg-card p-4">
            <div className="flex flex-wrap items-center gap-3">
                <PersonAvatar person={request.person} />
                <div className="me-auto min-w-0">
                    <p className="font-medium" dir="auto">
                        {request.name}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {request.person.name}
                        {' · '}
                        {date(request.created_at.slice(0, 10))}
                    </p>
                </div>
                <Pill tone={TONES[request.status]}>
                    {waits
                        ? waits.manager
                            ? t('requests.waitsManager')
                            : waits.name
                              ? t('requests.waitsFor', { name: waits.name })
                              : t('requests.waitsAdmin')
                        : t(`requests.statuses.${request.status}`)}
                </Pill>
            </div>
            {(request.answers.length > 0 || request.note) && (
                <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                    {request.answers.map((answer, i) => (
                        <div key={i}>
                            <dt className="text-muted-foreground" dir="auto">
                                {answer.label}
                            </dt>
                            <dd className="whitespace-pre-wrap" dir="auto">
                                {answer.answer}
                            </dd>
                        </div>
                    ))}
                    {request.note && (
                        <div className="sm:col-span-2">
                            <dt className="text-muted-foreground">
                                {t('requests.fields.note')}
                            </dt>
                            <dd className="whitespace-pre-wrap" dir="auto">
                                {request.note}
                            </dd>
                        </div>
                    )}
                </dl>
            )}
            {request.decisions.length > 0 && (
                <ul className="grid gap-1 text-sm">
                    {request.decisions.map((decision, i) => (
                        <li key={i} className="flex items-start gap-1.5">
                            {decision.approved ? (
                                <Check className="mt-0.5 size-4 text-emerald-600" />
                            ) : (
                                <X className="mt-0.5 size-4 text-destructive" />
                            )}
                            <span>
                                {t(
                                    decision.approved
                                        ? 'requests.approvedBy'
                                        : 'requests.rejectedBy',
                                    {
                                        name: decision.name,
                                        date: date(decision.at.slice(0, 10)),
                                    },
                                )}
                                {decision.note && (
                                    <span
                                        className="block text-muted-foreground"
                                        dir="auto"
                                    >
                                        {decision.note}
                                    </span>
                                )}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            {(request.can.decide || request.can.cancel) && (
                <div className="flex flex-wrap justify-end gap-2">
                    {request.can.cancel && (
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() =>
                                router.post(
                                    cancel.url({ staffRequest: request.id }),
                                    {},
                                    ACT,
                                )
                            }
                        >
                            {t('requests.cancel')}
                        </Button>
                    )}
                    {request.can.decide && (
                        <>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => onDecide(false)}
                            >
                                <X />
                                {t('requests.reject')}
                            </Button>
                            <Button size="sm" onClick={() => onDecide(true)}>
                                <Check />
                                {t('approvals.approve')}
                            </Button>
                        </>
                    )}
                </div>
            )}
        </li>
    );
}

/** What can be asked for, for whoever sets it up. */
function Kinds({
    types,
    people,
}: {
    types: RequestType[];
    people: { id: number; name: string }[];
}) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState<RequestType | 'new' | null>(null);

    return (
        <>
            {types.length === 0 && (
                <Empty
                    title={t('requests.empty.typesTitle')}
                    text={t('requests.empty.typesText')}
                />
            )}
            <div className="flex flex-wrap gap-2">
                <Button variant="outline" onClick={() => setEditing('new')}>
                    <Plus />
                    {t('requests.newType')}
                </Button>
                {types.length === 0 && (
                    <Button onClick={() => router.post(start.url(), {}, ACT)}>
                        {t('requests.start')}
                    </Button>
                )}
            </div>
            <ul className="grid gap-3 md:grid-cols-2">
                {types.map((type) => (
                    <li
                        key={type.id}
                        className="flex items-start gap-2 rounded-2xl border bg-card p-4"
                    >
                        <div className="me-auto min-w-0 space-y-1 text-sm">
                            <p className="flex flex-wrap items-center gap-2 text-base font-medium">
                                <span dir="auto">{type.name}</span>
                                {!type.open && (
                                    <Pill tone="neutral">
                                        {t('requests.closed')}
                                    </Pill>
                                )}
                            </p>
                            {type.description && (
                                <p className="text-muted-foreground" dir="auto">
                                    {type.description}
                                </p>
                            )}
                            <p className="text-muted-foreground">
                                {t(`requests.path.${type.approval}`, {
                                    name:
                                        type.approver?.name ??
                                        t('requests.anyManager'),
                                })}
                            </p>
                        </div>
                        <Button
                            size="icon"
                            variant="ghost"
                            aria-label={t('requests.editType')}
                            onClick={() => setEditing(type)}
                        >
                            <Pencil />
                        </Button>
                        <Button
                            size="icon"
                            variant="ghost"
                            className="text-destructive"
                            aria-label={t('requests.deleteType')}
                            onClick={() =>
                                confirmDelete(
                                    t('requests.confirmDelete', {
                                        name: type.name,
                                    }),
                                    destroyType.url({ requestType: type.id }),
                                )
                            }
                        >
                            <Trash2 />
                        </Button>
                    </li>
                ))}
            </ul>
            {editing && (
                <RequestTypeDialog
                    type={editing === 'new' ? null : editing}
                    people={people}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}
