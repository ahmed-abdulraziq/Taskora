import { Head, router, useForm } from '@inertiajs/react';
import { Paperclip, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Empty,
    ErpPage,
    Facts,
    Field,
    Money,
    Pager,
    Pill,
    useErpFormat,
} from '@/components/erp/bits';
import {
    confirmDelete,
    FormDialog,
    KEEP,
    ReasonDialog,
} from '@/components/erp/dialogs';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { isoDay } from '@/lib/erp';
import { cn } from '@/lib/utils';
import { index as erpHome } from '@/routes/erp';
import {
    approve,
    destroy,
    index as expensesIndex,
    receipt,
    reimburse,
    reject,
    reopen,
    store,
    update,
} from '@/routes/erp/expenses';
import type { ErpExpense, ErpProjectRef, Paginated } from '@/types';

const VIEWS = ['mine', 'review', 'all'] as const;

type View = 'mine' | 'review' | 'all';
type Project = ErpProjectRef & { client_id: number | null };
type Props = {
    expenses: Paginated<ErpExpense>;
    filters: { view: View; status: ErpExpense['status'] | null };
    reviews: boolean;
    waiting: number;
    currency: string;
    taxRegistered: boolean;
    projects: Project[];
};

const CATEGORIES = [
    'travel',
    'meals',
    'software',
    'equipment',
    'materials',
    'subcontractor',
    'office',
    'marketing',
    'fees',
    'other',
];
const STATUSES = ['submitted', 'approved', 'rejected', 'reimbursed'] as const;
const TONES = {
    submitted: 'warn',
    approved: 'good',
    rejected: 'bad',
    reimbursed: 'info',
} as const;

/** Everyone's own expenses, and the ones a manager decides on. */
export default function Expenses({
    expenses,
    filters,
    reviews,
    waiting,
    currency,
    taxRegistered,
    projects,
}: Props) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState<ErpExpense | 'new' | null>(null);
    const [rejecting, setRejecting] = useState<ErpExpense | null>(null);

    const go = (next: Partial<Props['filters']>) => {
        const query = Object.fromEntries(
            Object.entries({ ...filters, ...next }).filter(([, v]) => v),
        );
        router.get(expensesIndex.url(), query, {
            preserveScroll: true,
            preserveState: true,
        });
    };

    return (
        <>
            <Head title={t('nav.erpExpenses')} />
            <ErpPage
                title={t('nav.erpExpenses')}
                description={t('erp.expenses.description')}
                actions={
                    <Button onClick={() => setEditing('new')}>
                        <Plus />
                        {t('erp.expenses.add')}
                    </Button>
                }
            >
                <div className="flex flex-wrap items-center gap-2">
                    {reviews && (
                        <div className="flex gap-1 rounded-lg bg-muted p-1">
                            {VIEWS.map((view) => (
                                <button
                                    key={view}
                                    type="button"
                                    aria-pressed={filters.view === view}
                                    onClick={() => go({ view, status: null })}
                                    className={cn(
                                        'rounded-md px-3 py-1 text-sm font-medium',
                                        filters.view === view
                                            ? 'bg-background shadow-xs'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {t(`erp.expenses.views.${view}`)}
                                    {view === 'review' && waiting > 0 && (
                                        <span className="ms-1.5 rounded-full bg-primary px-1.5 text-xs text-primary-foreground">
                                            {waiting}
                                        </span>
                                    )}
                                </button>
                            ))}
                        </div>
                    )}
                    {filters.view !== 'review' && (
                        <NativeSelect
                            className="w-auto"
                            aria-label={t('erp.document.state')}
                            value={filters.status ?? ''}
                            onChange={(e) =>
                                go({
                                    status: (e.target.value || null) as
                                        | ErpExpense['status']
                                        | null,
                                })
                            }
                        >
                            <option value="">
                                {t('erp.document.allStates')}
                            </option>
                            {STATUSES.map((status) => (
                                <option key={status} value={status}>
                                    {t(`erp.expenses.states.${status}`)}
                                </option>
                            ))}
                        </NativeSelect>
                    )}
                </div>

                {expenses.data.length === 0 ? (
                    <Empty
                        title={t(
                            filters.view === 'review'
                                ? 'erp.expenses.nothingWaiting'
                                : 'erp.expenses.emptyTitle',
                        )}
                        text={
                            filters.view === 'review'
                                ? undefined
                                : t('erp.expenses.emptyText')
                        }
                    />
                ) : (
                    <ul className="divide-y rounded-2xl border bg-card">
                        {expenses.data.map((expense) => (
                            <ExpenseRow
                                key={expense.id}
                                expense={expense}
                                showPerson={filters.view !== 'mine'}
                                onEdit={() => setEditing(expense)}
                                onReject={() => setRejecting(expense)}
                            />
                        ))}
                    </ul>
                )}
                <Pager page={expenses} />
            </ErpPage>

            {editing && (
                <ExpenseDialog
                    expense={editing === 'new' ? null : editing}
                    currency={currency}
                    taxRegistered={taxRegistered}
                    projects={projects}
                    onClose={() => setEditing(null)}
                />
            )}
            <ReasonDialog
                url={rejecting ? reject.url({ expense: rejecting.id }) : ''}
                field="note"
                open={rejecting !== null}
                onClose={() => setRejecting(null)}
                title={t('erp.expenses.rejectTitle')}
                description={t('erp.expenses.rejectHelp')}
                label={t('erp.expenses.note')}
                submitLabel={t('erp.expenses.reject')}
            />
        </>
    );
}

function ExpenseRow({
    expense,
    showPerson,
    onEdit,
    onReject,
}: {
    expense: ErpExpense;
    showPerson: boolean;
    onEdit: () => void;
    onReject: () => void;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const params = { expense: expense.id };
    const category = t(`erp.expenses.categories.${expense.category}`);
    const act = (url: string) => router.post(url, {}, KEEP);

    return (
        <li className="flex flex-wrap items-start gap-x-4 gap-y-2 p-4">
            <div className="me-auto min-w-0 flex-1 basis-60 space-y-1">
                <p className="flex flex-wrap items-center gap-2">
                    <span className="font-medium" dir="auto">
                        {expense.description ?? expense.vendor ?? category}
                    </span>
                    <Pill tone={TONES[expense.status]}>
                        {t(`erp.expenses.states.${expense.status}`)}
                    </Pill>
                    {expense.billable && (
                        <Pill tone="neutral">
                            {t(
                                expense.billed
                                    ? 'erp.expenses.billed'
                                    : 'erp.expenses.billable',
                            )}
                        </Pill>
                    )}
                </p>
                <p className="text-sm text-muted-foreground">
                    <Facts
                        of={[
                            showPerson && expense.user?.name,
                            date(expense.spent_on),
                            category,
                            expense.vendor,
                            expense.project?.name,
                        ]}
                    />
                </p>
                {expense.review_note && (
                    <p className="text-sm" dir="auto">
                        {expense.reviewer
                            ? `${expense.reviewer.name}: ${expense.review_note}`
                            : expense.review_note}
                    </p>
                )}
                {expense.receipt && (
                    <a
                        href={receipt.url(params)}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex items-center gap-1 text-sm text-primary hover:underline"
                    >
                        <Paperclip className="size-3.5" />
                        {t('erp.expenses.receipt')}
                    </a>
                )}
            </div>
            <div className="text-end">
                <Money
                    amount={expense.amount}
                    currency={expense.currency}
                    className="font-semibold"
                />
                {Number(expense.tax_amount) > 0 && (
                    <p className="text-xs text-muted-foreground">
                        {t('erp.expenses.includesTax')}{' '}
                        <Money
                            amount={expense.tax_amount}
                            currency={expense.currency}
                        />
                    </p>
                )}
            </div>
            <div className="flex w-full flex-wrap gap-2 empty:hidden sm:w-auto">
                {expense.can.review && (
                    <>
                        <Button
                            size="sm"
                            onClick={() => act(approve.url(params))}
                        >
                            {t('erp.expenses.approve')}
                        </Button>
                        <Button size="sm" variant="outline" onClick={onReject}>
                            {t('erp.expenses.reject')}
                        </Button>
                    </>
                )}
                {expense.can.reimburse && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => act(reimburse.url(params))}
                    >
                        {t('erp.expenses.reimburse')}
                    </Button>
                )}
                {expense.can.reopen && (
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => act(reopen.url(params))}
                    >
                        {t('erp.expenses.reopen')}
                    </Button>
                )}
                {expense.can.edit && (
                    <>
                        <Button
                            variant="ghost"
                            size="icon"
                            className="size-8"
                            aria-label={t('erp.expenses.edit')}
                            onClick={onEdit}
                        >
                            <Pencil />
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon"
                            className="size-8 text-destructive"
                            aria-label={t('erp.expenses.delete')}
                            onClick={() =>
                                confirmDelete(
                                    t('erp.expenses.confirmDelete'),
                                    destroy.url(params),
                                )
                            }
                        >
                            <Trash2 />
                        </Button>
                    </>
                )}
            </div>
        </li>
    );
}

function ExpenseDialog({
    expense,
    currency,
    taxRegistered,
    projects,
    onClose,
}: {
    expense: ErpExpense | null;
    currency: string;
    taxRegistered: boolean;
    projects: Project[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm<{
        amount: string;
        tax_amount: string;
        spent_on: string;
        category: string;
        vendor: string;
        description: string;
        project_id: string;
        billable: boolean;
        reimbursable: boolean;
        receipt: File | null;
    }>({
        amount: expense?.amount ?? '',
        tax_amount:
            expense && Number(expense.tax_amount) > 0 ? expense.tax_amount : '',
        spent_on: expense?.spent_on ?? isoDay(),
        category: expense?.category ?? 'other',
        vendor: expense?.vendor ?? '',
        description: expense?.description ?? '',
        project_id: String(expense?.project?.id ?? ''),
        billable: expense?.billable ?? false,
        reimbursable: expense?.reimbursable ?? true,
        receipt: null,
    });
    const errors = form.errors as Partial<Record<string, string>>;
    // An archived project of an old expense stays pickable.
    const choices: ErpProjectRef[] =
        expense?.project && !projects.some((p) => p.id === expense.project?.id)
            ? [...projects, expense.project]
            : projects;

    const submit = () => {
        // Browsers send files with POST only, so a change says it's a PUT.
        form.transform((data) =>
            expense ? { ...data, _method: 'put' } : data,
        );
        form.post(expense ? update.url({ expense: expense.id }) : store.url(), {
            ...KEEP,
            forceFormData: true,
            onSuccess: onClose,
        });
    };

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t(expense ? 'erp.expenses.edit' : 'erp.expenses.add')}
            description={t('erp.expenses.formHelp')}
            submitLabel={t('erp.expenses.submit')}
            processing={form.processing}
            onSubmit={submit}
            error={errors.expense}
        >
            <div className="grid grid-cols-2 gap-4">
                <Field
                    id="ex-amount"
                    label={t('erp.expenses.amountIn', { currency })}
                    error={errors.amount}
                >
                    <Input
                        id="ex-amount"
                        inputMode="decimal"
                        dir="ltr"
                        required
                        autoFocus
                        value={form.data.amount}
                        onChange={(e) => form.setData('amount', e.target.value)}
                    />
                </Field>
                {taxRegistered && (
                    <Field
                        id="ex-tax"
                        label={t('erp.expenses.taxInside')}
                        error={errors.tax_amount}
                    >
                        <Input
                            id="ex-tax"
                            inputMode="decimal"
                            dir="ltr"
                            value={form.data.tax_amount}
                            onChange={(e) =>
                                form.setData('tax_amount', e.target.value)
                            }
                        />
                    </Field>
                )}
                <Field
                    id="ex-day"
                    label={t('erp.expenses.spentOn')}
                    error={errors.spent_on}
                >
                    <Input
                        id="ex-day"
                        type="date"
                        required
                        value={form.data.spent_on}
                        onChange={(e) =>
                            form.setData('spent_on', e.target.value)
                        }
                    />
                </Field>
                <Field
                    id="ex-category"
                    label={t('erp.expenses.category')}
                    error={errors.category}
                >
                    <NativeSelect
                        id="ex-category"
                        value={form.data.category}
                        onChange={(e) =>
                            form.setData('category', e.target.value)
                        }
                    >
                        {CATEGORIES.map((category) => (
                            <option key={category} value={category}>
                                {t(`erp.expenses.categories.${category}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="ex-vendor"
                    label={t('erp.expenses.vendor')}
                    error={errors.vendor}
                >
                    <Input
                        id="ex-vendor"
                        dir="auto"
                        value={form.data.vendor}
                        onChange={(e) => form.setData('vendor', e.target.value)}
                    />
                </Field>
                <Field
                    id="ex-project"
                    label={t('erp.document.projectOptional')}
                    error={errors.project_id}
                >
                    <NativeSelect
                        id="ex-project"
                        value={form.data.project_id}
                        onChange={(e) =>
                            form.setData({
                                ...form.data,
                                project_id: e.target.value,
                                billable:
                                    e.target.value !== '' && form.data.billable,
                            })
                        }
                    >
                        <option value="">{t('erp.document.noProject')}</option>
                        {choices.map((project) => (
                            <option key={project.id} value={project.id}>
                                {project.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>
            <Field
                id="ex-description"
                label={t('erp.expenses.what')}
                error={errors.description}
            >
                <Textarea
                    id="ex-description"
                    rows={2}
                    dir="auto"
                    value={form.data.description}
                    onChange={(e) =>
                        form.setData('description', e.target.value)
                    }
                />
            </Field>
            <Field
                id="ex-receipt"
                label={t('erp.expenses.receipt')}
                error={errors.receipt}
                hint={
                    expense?.receipt
                        ? t('erp.expenses.receiptKept', {
                              name: expense.receipt.name,
                          })
                        : t('erp.expenses.receiptHint')
                }
            >
                <Input
                    id="ex-receipt"
                    type="file"
                    accept="image/*,application/pdf"
                    onChange={(e) =>
                        form.setData('receipt', e.target.files?.[0] ?? null)
                    }
                />
            </Field>
            <div className="grid gap-3">
                <div className="flex items-center gap-2.5">
                    <Checkbox
                        id="ex-reimbursable"
                        checked={form.data.reimbursable}
                        onCheckedChange={(on) =>
                            form.setData('reimbursable', on === true)
                        }
                    />
                    <Label htmlFor="ex-reimbursable">
                        {t('erp.expenses.reimbursable')}
                    </Label>
                </div>
                <div className="flex items-center gap-2.5">
                    <Checkbox
                        id="ex-billable"
                        checked={form.data.billable}
                        disabled={!form.data.project_id}
                        onCheckedChange={(on) =>
                            form.setData('billable', on === true)
                        }
                    />
                    <Label htmlFor="ex-billable">
                        {t('erp.expenses.chargeClient')}
                    </Label>
                </div>
            </div>
        </FormDialog>
    );
}

Expenses.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpExpenses', href: expensesIndex() },
    ],
};
