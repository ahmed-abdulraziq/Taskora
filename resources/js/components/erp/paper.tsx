import { useTranslation } from 'react-i18next';
import { Money, useErpFormat } from '@/components/erp/bits';
import { trimNumber } from '@/lib/erp';
import { cn } from '@/lib/utils';
import type { ErpPaper, ErpParty, LegalDetails } from '@/types';

const TEXTS = ['notes', 'terms'] as const;
const NUMBERS = ['tax_number', 'registration_number'] as const;

const SEPARATOR = ' · ';

function address(legal: LegalDetails | null): string {
    const join = (...parts: (string | undefined)[]) =>
        parts.filter(Boolean).join(' ');

    return legal
        ? [
              join(legal.building, legal.street),
              join(legal.district),
              join(legal.city, legal.postal_code),
          ]
              .filter(Boolean)
              .join(SEPARATOR)
        : '';
}

function Party({ label, party }: { label: string; party: ErpParty | null }) {
    const { t } = useTranslation();
    const legal = party?.legal ?? null;
    const place = address(legal);

    return (
        <div className="space-y-0.5 rounded-xl border p-3 text-sm">
            <p className="text-xs text-muted-foreground">{label}</p>
            {party ? (
                <>
                    <p className="font-semibold" dir="auto">
                        {legal?.legal_name ?? party.name}
                    </p>
                    {place && <p>{place}</p>}
                    {NUMBERS.map(
                        (field) =>
                            legal?.[field] && (
                                <p
                                    key={field}
                                    className="text-muted-foreground"
                                >
                                    {t(`erp.legal.${field}`)}{' '}
                                    <bdi>{legal[field]}</bdi>
                                </p>
                            ),
                    )}
                    {party.contact_name && (
                        <p className="text-muted-foreground" dir="auto">
                            {party.contact_name}
                        </p>
                    )}
                </>
            ) : (
                <p className="text-muted-foreground">
                    {t('erp.document.noClient')}
                </p>
            )}
        </div>
    );
}

/**
 * A quote or a statement the way it reads on paper: for the company on
 * the document's page, and for the client behind their link.
 */
export function Paper({ document }: { document: ErpPaper }) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const statement = document.type === 'statement';
    const taxed = Number(document.tax_total) > 0;
    const currency = document.currency;
    const dates = [
        [t('erp.document.issuedOn'), date(document.issued_on)],
        [
            statement ? t('erp.document.dueOn') : t('erp.document.validUntil'),
            date(document.due_on),
        ],
        ...(document.period_to
            ? [
                  [
                      t('erp.document.period'),
                      document.period_from
                          ? `${date(document.period_from)} - ${date(document.period_to)}`
                          : t('erp.document.upTo', {
                                date: date(document.period_to),
                            }),
                  ],
              ]
            : []),
        ...(document.project
            ? [[t('erp.document.project'), document.project.name]]
            : []),
    ];

    return (
        <div className="space-y-5">
            <div className="grid gap-3 sm:grid-cols-2">
                <Party label={t('erp.document.from')} party={document.seller} />
                <Party label={t('erp.document.to')} party={document.buyer} />
            </div>

            <dl className="flex flex-wrap gap-x-8 gap-y-3 text-sm">
                {dates.map(([label, value]) => (
                    <div key={label}>
                        <dt className="text-xs text-muted-foreground">
                            {label}
                        </dt>
                        <dd>{value || '—'}</dd>
                    </div>
                ))}
            </dl>

            <div className="overflow-x-auto">
                <table className="w-full min-w-120 text-sm">
                    <thead className="border-b text-xs text-muted-foreground">
                        <tr>
                            <th className="py-2 pe-3 text-start font-medium">
                                {t('erp.document.description')}
                            </th>
                            <th className="px-3 py-2 text-end font-medium">
                                {t('erp.document.quantity')}
                            </th>
                            <th className="px-3 py-2 text-end font-medium">
                                {t('erp.document.unitPrice')}
                            </th>
                            {taxed && (
                                <th className="px-3 py-2 text-end font-medium">
                                    {t('erp.document.tax')}
                                </th>
                            )}
                            <th className="py-2 ps-3 text-end font-medium">
                                {t('erp.document.amount')}
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {document.lines.map((line) => (
                            <tr key={line.id}>
                                <td
                                    className="py-2.5 pe-3 whitespace-pre-line"
                                    dir="auto"
                                >
                                    {line.description}
                                </td>
                                <td className="px-3 py-2.5 text-end whitespace-nowrap tabular-nums">
                                    {line.quantity} {line.unit}
                                </td>
                                <td className="px-3 py-2.5 text-end">
                                    <Money
                                        amount={line.unit_price}
                                        currency={currency}
                                    />
                                </td>
                                {taxed && (
                                    <td className="px-3 py-2.5 text-end tabular-nums">
                                        <bdi>{`${trimNumber(line.tax_rate)}%`}</bdi>
                                    </td>
                                )}
                                <td className="py-2.5 ps-3 text-end">
                                    <Money
                                        amount={line.net}
                                        currency={currency}
                                    />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <dl className="ms-auto w-full max-w-sm space-y-1.5 text-sm">
                {Number(document.discount_total) > 0 && (
                    <>
                        <Total
                            label={t('erp.document.subtotal')}
                            amount={document.subtotal}
                            currency={currency}
                        />
                        <Total
                            label={t('erp.document.discountOf', {
                                percent: trimNumber(document.discount_percent),
                            })}
                            amount={-Number(document.discount_total)}
                            currency={currency}
                        />
                    </>
                )}
                {taxed && (
                    <>
                        <Total
                            label={t('erp.document.net')}
                            amount={document.net_total}
                            currency={currency}
                        />
                        {document.tax_breakdown.map((tax) => (
                            <Total
                                key={tax.rate}
                                label={t(
                                    statement
                                        ? 'erp.document.estimatedTax'
                                        : 'erp.document.taxOf',
                                    { rate: trimNumber(tax.rate) },
                                )}
                                amount={tax.tax}
                                currency={currency}
                            />
                        ))}
                    </>
                )}
                <Total
                    label={t('erp.document.total')}
                    amount={document.total}
                    currency={currency}
                    strong
                />
                {statement && Number(document.paid_total) > 0 && (
                    <>
                        <Total
                            label={t('erp.document.paid')}
                            amount={document.paid_total}
                            currency={currency}
                        />
                        <Total
                            label={t('erp.document.balance')}
                            amount={document.balance}
                            currency={currency}
                            strong
                        />
                    </>
                )}
            </dl>

            {TEXTS.map(
                (field) =>
                    document[field] && (
                        <div key={field} className="text-sm">
                            <p className="text-xs text-muted-foreground">
                                {t(`erp.document.${field}`)}
                            </p>
                            <p className="whitespace-pre-line" dir="auto">
                                {document[field]}
                            </p>
                        </div>
                    ),
            )}

            {statement && (
                <p className="rounded-xl bg-muted/60 px-3 py-2 text-sm text-muted-foreground">
                    {t('erp.document.notTaxInvoice')}
                </p>
            )}
        </div>
    );
}

export function Total({
    label,
    amount,
    currency,
    strong = false,
}: {
    label: string;
    amount: string | number;
    currency: string;
    strong?: boolean;
}) {
    return (
        <div
            className={cn(
                'flex justify-between gap-4',
                strong
                    ? 'border-t pt-2 text-base font-semibold'
                    : 'text-muted-foreground',
            )}
        >
            <dt>{label}</dt>
            <dd>
                <Money amount={amount} currency={currency} />
            </dd>
        </div>
    );
}
