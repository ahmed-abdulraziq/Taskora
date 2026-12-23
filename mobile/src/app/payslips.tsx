import { FileDown, Wallet } from 'lucide-react-native';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { View } from 'react-native';
import type { Payslip } from '@/api/types';
import { openPdf } from '@/features/files';
import { useFormat } from '@/lib/format';
import { useAction, useApiPages } from '@/lib/query';
import {
    Badge,
    Button,
    Card,
    Empty,
    Page,
    Row,
    Rows,
    Sheet,
    Text,
} from '@/ui/kit';

const COLORS: Record<Payslip['status'], string> = {
    draft: 'gray',
    approved: 'amber',
    paid: 'green',
};

type PayslipPage = {
    data: Payslip[];
    current_page: number;
    next_page_url: string | null;
};

export default function Payslips() {
    const { t } = useTranslation();
    const format = useFormat();
    const [open, setOpen] = useState<Payslip | null>(null);
    const query = useApiPages<PayslipPage>('erp/payslips', (page) =>
        page.next_page_url ? `page=${page.current_page + 1}` : null,
    );
    const slips = query.data?.pages.flatMap((page) => page.data) ?? [];

    return (
        <Page of={query}>
            {slips.length === 0 ? (
                <Empty icon={Wallet} text={t('erp.payslips.emptyText')} />
            ) : (
                <Rows>
                    {slips.map((slip, i) => (
                        <Row
                            key={slip.id}
                            first={i === 0}
                            title={format.month(slip.month)}
                            detail={format.money(slip.net, slip.currency)}
                            chevron
                            end={
                                <Badge
                                    color={COLORS[slip.status]}
                                    label={t(
                                        `erp.payslips.states.${slip.status}`,
                                    )}
                                />
                            }
                            onPress={() => setOpen(slip)}
                        />
                    ))}
                </Rows>
            )}
            {query.hasNextPage && (
                <Button
                    kind="outline"
                    label={t('mobile.more')}
                    busy={query.isFetchingNextPage}
                    onPress={() => void query.fetchNextPage()}
                />
            )}
            <Sheet
                open={open !== null}
                onClose={() => setOpen(null)}
                title={open ? format.month(open.month) : ''}
            >
                {open && <Slip slip={open} />}
            </Sheet>
        </Page>
    );
}

function Slip({ slip }: { slip: Payslip }) {
    const { t } = useTranslation();
    const format = useFormat();
    const money = (amount: string) => format.money(amount, slip.currency);
    const pdf = useAction(() =>
        openPdf(`erp/payslips/${slip.id}/pdf`, `payslip-${slip.month}.pdf`),
    );
    const side = (which: 'earning' | 'deduction') =>
        slip.lines.filter((line) => line.side === which);

    return (
        <>
            <Card>
                <Text size="small" color="muted">
                    {t('erp.payslips.net')}
                </Text>
                <Text size="title">{money(slip.net)}</Text>
            </Card>
            {(['earning', 'deduction'] as const).map((which) => (
                <Card key={which}>
                    <Text weight="semibold">
                        {t(
                            which === 'earning'
                                ? 'erp.payslips.earnings'
                                : 'erp.payslips.deductions',
                        )}
                    </Text>
                    {side(which).map((line) => (
                        <Line
                            key={line.id}
                            label={
                                line.label ??
                                t(`erp.payroll.lines.${line.kind}`)
                            }
                            amount={money(line.amount)}
                        />
                    ))}
                    {side(which).length === 0 && (
                        <Text size="small" color="muted">
                            {t('erp.payslips.noDeductions')}
                        </Text>
                    )}
                    <Line
                        strong
                        label={t(
                            which === 'earning'
                                ? 'erp.payslips.gross'
                                : 'erp.payslips.deductionsTotal',
                        )}
                        amount={money(
                            which === 'earning' ? slip.gross : slip.deductions,
                        )}
                    />
                </Card>
            ))}
            <Button
                kind="outline"
                icon={FileDown}
                label={t('erp.document.pdf')}
                busy={pdf.isPending}
                onPress={() => pdf.mutate()}
            />
        </>
    );
}

function Line(props: { label: string; amount: string; strong?: boolean }) {
    const weight = props.strong ? 'semibold' : 'regular';

    return (
        <View
            style={{
                flexDirection: 'row',
                justifyContent: 'space-between',
                gap: 12,
            }}
        >
            <Text size="small" weight={weight} style={{ flexShrink: 1 }}>
                {props.label}
            </Text>
            <Text size="small" weight={weight}>
                {props.amount}
            </Text>
        </View>
    );
}
