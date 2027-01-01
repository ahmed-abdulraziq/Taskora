import { Link, router, useForm } from '@inertiajs/react';
import { Repeat } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Field, Money, Panel, useErpFormat } from '@/components/erp/bits';
import { ACT, FormDialog, KEEP } from '@/components/erp/dialogs';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { show } from '@/routes/erp/documents';
import {
    destroy as stopRepeating,
    update as repeat,
} from '@/routes/erp/documents/repeat';
import type { ErpDocument, StatementRepeat, StatementRepeatRow } from '@/types';

const FREQUENCIES = ['monthly', 'quarterly', 'yearly'] as const;
const COVERS = ['current', 'previous'] as const;

/** The same day next month, or its last day when it's shorter. */
function nextMonth(from: string | null): string {
    const day = from ? new Date(`${from}T00:00:00Z`) : new Date();
    const next = new Date(
        Date.UTC(day.getUTCFullYear(), day.getUTCMonth() + 1, 1),
    );
    const last = new Date(
        Date.UTC(next.getUTCFullYear(), next.getUTCMonth() + 1, 0),
    ).getUTCDate();
    next.setUTCDate(Math.min(day.getUTCDate(), last));

    return next > new Date()
        ? next.toISOString().slice(0, 10)
        : nextMonth(null);
}

/** Whether a statement comes back on its own, and when it's next. */
export function StatementRepeatPanel({ document }: { document: ErpDocument }) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [open, setOpen] = useState(false);
    const current = document.repeat;

    return (
        <Panel title={t('erp.repeat.title')}>
            {current ? (
                <p className="text-sm">
                    {t(`tasks.repeat.frequencies.${current.frequency}`)}
                    <span className="block text-xs text-muted-foreground">
                        {t('erp.repeat.next', { date: date(current.next_on) })}
                    </span>
                    {current.ends_on && (
                        <span className="block text-xs text-muted-foreground">
                            {t('erp.repeat.until', {
                                date: date(current.ends_on),
                            })}
                        </span>
                    )}
                </p>
            ) : (
                <p className="text-sm text-muted-foreground">
                    {t('erp.repeat.none')}
                </p>
            )}
            <div className="mt-3 flex flex-wrap gap-2">
                <Button
                    size="sm"
                    variant="outline"
                    onClick={() => setOpen(true)}
                >
                    <Repeat />
                    {t(current ? 'erp.repeat.change' : 'erp.repeat.set')}
                </Button>
                {current && (
                    <Button
                        size="sm"
                        variant="ghost"
                        className="text-destructive"
                        onClick={() =>
                            router.delete(
                                stopRepeating.url({ document: document.id }),
                                ACT,
                            )
                        }
                    >
                        {t('erp.repeat.stop')}
                    </Button>
                )}
            </div>
            {open && (
                <RepeatDialog
                    document={document}
                    current={current}
                    onClose={() => setOpen(false)}
                />
            )}
        </Panel>
    );
}

function RepeatDialog({
    document,
    current,
    onClose,
}: {
    document: ErpDocument;
    current: StatementRepeat | null;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({
        frequency: current?.frequency ?? 'monthly',
        starts_on: current?.next_on ?? nextMonth(document.issued_on),
        ends_on: current?.ends_on ?? '',
        covers: current ? (current.covers ?? '') : 'current',
    });
    const { data, setData } = form;
    const errors = form.errors as Partial<Record<string, string>>;

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('erp.repeat.set')}
            description={t('erp.repeat.help')}
            processing={form.processing}
            error={errors.document}
            onSubmit={() =>
                form.put(repeat.url({ document: document.id }), {
                    ...KEEP,
                    onSuccess: onClose,
                })
            }
        >
            <Field
                id="repeat-frequency"
                label={t('erp.repeat.frequency')}
                error={errors.frequency}
            >
                <NativeSelect
                    id="repeat-frequency"
                    value={data.frequency}
                    onChange={(e) =>
                        setData(
                            'frequency',
                            e.target.value as StatementRepeat['frequency'],
                        )
                    }
                >
                    {FREQUENCIES.map((frequency) => (
                        <option key={frequency} value={frequency}>
                            {t(`tasks.repeat.frequencies.${frequency}`)}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="repeat-starts"
                    label={t('erp.repeat.startsOn')}
                    error={errors.starts_on}
                >
                    <Input
                        id="repeat-starts"
                        type="date"
                        required
                        value={data.starts_on}
                        onChange={(e) => setData('starts_on', e.target.value)}
                    />
                </Field>
                <Field
                    id="repeat-ends"
                    label={t('erp.repeat.endsOn')}
                    error={errors.ends_on}
                >
                    <Input
                        id="repeat-ends"
                        type="date"
                        min={data.starts_on}
                        value={data.ends_on}
                        onChange={(e) => setData('ends_on', e.target.value)}
                    />
                </Field>
            </div>
            <Field
                id="repeat-covers"
                label={t('erp.repeat.covers')}
                error={errors.covers}
            >
                <NativeSelect
                    id="repeat-covers"
                    value={data.covers}
                    onChange={(e) =>
                        setData('covers', e.target.value as typeof data.covers)
                    }
                >
                    {COVERS.map((covers) => (
                        <option key={covers} value={covers}>
                            {t(`erp.repeat.coversKinds.${covers}`)}
                        </option>
                    ))}
                    <option value="">{t('erp.repeat.coversKinds.none')}</option>
                </NativeSelect>
            </Field>
        </FormDialog>
    );
}

/** Every statement that comes back, the next one first. */
export function StatementRepeats({ rows }: { rows: StatementRepeatRow[] }) {
    const { t } = useTranslation();
    const { date } = useErpFormat();

    return (
        <Panel title={t('erp.repeat.listTitle')}>
            <ul className="divide-y text-sm">
                {rows.map((row) => (
                    <li
                        key={row.id}
                        className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2 first:pt-0 last:pb-0"
                    >
                        <div className="me-auto min-w-0">
                            <Link
                                href={show({ document: row.document_id })}
                                className="font-medium hover:underline"
                                dir="auto"
                            >
                                {row.client ?? t('erp.document.noClient')}
                            </Link>
                            <p className="text-xs text-muted-foreground">
                                {t(`tasks.repeat.frequencies.${row.frequency}`)}
                                {' · '}
                                {t('erp.repeat.next', {
                                    date: date(row.next_on),
                                })}
                            </p>
                        </div>
                        <Money amount={row.total} currency={row.currency} />
                    </li>
                ))}
            </ul>
        </Panel>
    );
}
