import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Settings } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Cell,
    DataTable,
    Empty,
    ErpPage,
    Field,
    Money,
    Pager,
    useErpFormat,
} from '@/components/erp/bits';
import { FormDialog, KEEP } from '@/components/erp/dialogs';
import { PayrollPill, RatesNotice } from '@/components/erp/payroll';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { index as erpHome } from '@/routes/erp';
import { index as contractsIndex } from '@/routes/erp/contracts';
import {
    index as payrollIndex,
    settings as payrollSettings,
    show,
    store,
} from '@/routes/erp/payroll';
import type { Paginated, Payroll, PayrollSettings } from '@/types';

type Props = {
    payrolls: Paginated<Payroll>;
    /** The ones that can be started, latest first. */
    months: string[];
    settings: PayrollSettings;
};

/** Each month's salaries. */
export default function PayrollIndex({ payrolls, months, settings }: Props) {
    const { t } = useTranslation();
    const { month } = useErpFormat();
    const [starting, setStarting] = useState(false);

    return (
        <>
            <Head title={t('nav.erpPayroll')} />
            <ErpPage
                title={t('nav.erpPayroll')}
                description={t('erp.payroll.description')}
                actions={
                    <>
                        <Button variant="outline" asChild>
                            <Link href={payrollSettings()}>
                                <Settings />
                                {t('erp.payroll.settings')}
                            </Link>
                        </Button>
                        <Button
                            onClick={() => setStarting(true)}
                            disabled={months.length === 0}
                        >
                            <Plus />
                            {t('erp.payroll.start')}
                        </Button>
                    </>
                }
            >
                <RatesNotice settings={settings} />
                {payrolls.data.length === 0 ? (
                    <Empty
                        title={t('erp.payroll.emptyTitle')}
                        text={t('erp.payroll.emptyText')}
                        action={
                            <Button variant="outline" asChild>
                                <Link href={contractsIndex()}>
                                    {t('nav.erpContracts')}
                                </Link>
                            </Button>
                        }
                    />
                ) : (
                    <DataTable
                        head={[
                            { label: t('erp.payroll.month') },
                            { label: t('erp.document.state') },
                            { label: t('erp.payroll.people'), numeric: true },
                            { label: t('erp.payslips.gross'), numeric: true },
                            {
                                label: t('erp.payslips.deductionsTotal'),
                                numeric: true,
                            },
                            { label: t('erp.payslips.net'), numeric: true },
                        ]}
                    >
                        {payrolls.data.map((payroll) => (
                            <tr key={payroll.id} className="hover:bg-muted/40">
                                <Cell className="whitespace-nowrap">
                                    <Link
                                        href={show({ payroll: payroll.id })}
                                        className="font-medium text-primary hover:underline"
                                    >
                                        {month(payroll.month)}
                                    </Link>
                                </Cell>
                                <Cell>
                                    <PayrollPill status={payroll.status} />
                                </Cell>
                                <Cell numeric>{payroll.people}</Cell>
                                <Cell numeric>
                                    <Money
                                        amount={payroll.gross}
                                        currency={payroll.currency}
                                    />
                                </Cell>
                                <Cell numeric>
                                    <Money
                                        amount={payroll.deductions}
                                        currency={payroll.currency}
                                    />
                                </Cell>
                                <Cell numeric className="font-semibold">
                                    <Money
                                        amount={payroll.net}
                                        currency={payroll.currency}
                                    />
                                </Cell>
                            </tr>
                        ))}
                    </DataTable>
                )}
                <Pager page={payrolls} />
            </ErpPage>
            {starting && (
                <StartDialog
                    months={months}
                    onClose={() => setStarting(false)}
                />
            )}
        </>
    );
}

function StartDialog({
    months,
    onClose,
}: {
    months: string[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const { month } = useErpFormat();
    const form = useForm({ month: months[0] });

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('erp.payroll.start')}
            description={t('erp.payroll.startHelp')}
            submitLabel={t('erp.payroll.startNow')}
            processing={form.processing}
            onSubmit={() => form.post(store.url(), KEEP)}
        >
            <Field
                id="start-month"
                label={t('erp.payroll.month')}
                error={form.errors.month}
            >
                <NativeSelect
                    id="start-month"
                    value={form.data.month}
                    onChange={(e) => form.setData('month', e.target.value)}
                >
                    {months.map((one) => (
                        <option key={one} value={one}>
                            {month(one)}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
        </FormDialog>
    );
}

PayrollIndex.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpPayroll', href: payrollIndex() },
    ],
};
