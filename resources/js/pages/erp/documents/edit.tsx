import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { ErpPage, Field, Money, Panel, Pill } from '@/components/erp/bits';
import { documentCrumbs } from '@/components/erp/crumbs';
import { Total } from '@/components/erp/paper';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useLocale } from '@/hooks/use-locale';
import { draftTotals, round2, trimNumber } from '@/lib/erp';
import { create, edit, show, store, update } from '@/routes/erp/documents';
import { index as quotes } from '@/routes/erp/quotes';
import { index as statements } from '@/routes/erp/statements';
import type {
    CatalogItem,
    ErpDocument,
    ErpDocumentLine,
    ErpDocumentType,
    ErpSettings,
} from '@/types';

const TEXTS = ['notes', 'terms'] as const;

type Props = {
    type: ErpDocumentType;
    document: ErpDocument | null;
    clientId: number | null;
    clients: { id: number; name: string; contact_email: string | null }[];
    projects: {
        id: number;
        key: string;
        name: string;
        client_id: number | null;
    }[];
    items: CatalogItem[];
    settings: ErpSettings;
};

type Line = {
    /** Keeps the row's place in the page; the server ignores it. */
    key: number;
    id: number | null;
    kind: ErpDocumentLine['kind'];
    item_id: number | null;
    project_id: number | null;
    description: string;
    unit: string;
    quantity: string;
    unit_price: string;
    tax_rate: string;
};

/** Writes a draft quote or statement: who it's for, its lines, its terms. */
export default function EditDocument({
    type,
    document,
    clientId,
    clients,
    projects,
    items,
    settings,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const nextKey = useRef(1);
    const { currency, tax_registered: taxed } = settings;

    const blank = (): Line => ({
        key: nextKey.current++,
        id: null,
        kind: 'item',
        item_id: null,
        project_id: null,
        description: '',
        unit: '',
        quantity: '1',
        unit_price: '',
        tax_rate: trimNumber(settings.tax_rate),
    });

    const form = useForm(() => ({
        type,
        client_id: String(clientId ?? ''),
        project_id: String(document?.project?.id ?? ''),
        title: document?.title ?? '',
        language: document?.language ?? (locale === 'en' ? 'en' : 'ar'),
        issued_on: document?.issued_on ?? '',
        due_on: document?.due_on ?? '',
        discount_percent: document
            ? trimNumber(document.discount_percent)
            : '0',
        notes: document?.notes ?? '',
        terms: document ? (document.terms ?? '') : (settings.terms ?? ''),
        lines: (document?.lines ?? []).map((line): Line => ({
            key: nextKey.current++,
            id: line.id,
            kind: line.kind,
            item_id: line.item_id,
            project_id: line.project_id,
            description: line.description,
            unit: line.unit ?? '',
            quantity: line.quantity,
            unit_price: line.unit_price,
            tax_rate: trimNumber(line.tax_rate),
        })),
    }));
    const { data, setData } = form;
    const errors = form.errors as Partial<Record<string, string>>;
    const totals = draftTotals(data.lines, data.discount_percent, taxed);
    // Billed hours and expenses belong to their client.
    const clientFixed = data.lines.some((line) => line.kind !== 'item');
    const heading = t(
        `erp.document.${document ? 'editTitle' : 'newTitle'}.${type}`,
    );
    const back = document
        ? show({ document: document.id })
        : type === 'quote'
          ? quotes()
          : statements();

    setLayoutProps({
        breadcrumbs: documentCrumbs(type, {
            title: heading,
            href: document
                ? edit({ document: document.id })
                : create(undefined, { query: { type } }),
        }),
    });

    const setLine = (key: number, change: Partial<Line>) =>
        setData(
            'lines',
            data.lines.map((line) =>
                line.key === key ? { ...line, ...change } : line,
            ),
        );

    const addItem = (id: string) => {
        const item = items.find((i) => i.id === Number(id));

        if (item) {
            setData('lines', [
                ...data.lines,
                {
                    ...blank(),
                    item_id: item.id,
                    description: item.description
                        ? `${item.name}\n${item.description}`
                        : item.name,
                    unit: item.unit ?? '',
                    unit_price: item.price,
                    tax_rate: trimNumber(item.tax_rate ?? settings.tax_rate),
                },
            ]);
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((values) => ({
            ...values,
            lines: values.lines.map(({ key: _key, kind: _kind, ...line }) => ({
                ...line,
            })),
        }));

        if (document) {
            form.put(update.url({ document: document.id }));
        } else {
            form.post(store.url());
        }
    };

    return (
        <>
            <Head title={heading} />
            <ErpPage
                title={heading}
                description={
                    type === 'statement'
                        ? t('erp.document.notTaxInvoice')
                        : undefined
                }
            >
                <form onSubmit={submit} className="grid gap-4">
                    <Panel>
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            <Field
                                id="client"
                                label={t('erp.document.client')}
                                error={errors.client_id}
                                hint={
                                    clientFixed
                                        ? t('erp.document.clientFixed')
                                        : undefined
                                }
                            >
                                <NativeSelect
                                    id="client"
                                    value={data.client_id}
                                    disabled={clientFixed}
                                    onChange={(e) =>
                                        setData({
                                            ...data,
                                            client_id: e.target.value,
                                            project_id: '',
                                        })
                                    }
                                >
                                    <option value="">{t('erp.pick')}</option>
                                    {clients.map((client) => (
                                        <option
                                            key={client.id}
                                            value={client.id}
                                        >
                                            {client.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <Field
                                id="project"
                                label={t('erp.document.projectOptional')}
                                error={errors.project_id}
                            >
                                <NativeSelect
                                    id="project"
                                    value={data.project_id}
                                    onChange={(e) =>
                                        setData('project_id', e.target.value)
                                    }
                                >
                                    <option value="">
                                        {t('erp.document.noProject')}
                                    </option>
                                    {projects
                                        .filter(
                                            (project) =>
                                                !data.client_id ||
                                                project.client_id ===
                                                    Number(data.client_id),
                                        )
                                        .map((project) => (
                                            <option
                                                key={project.id}
                                                value={project.id}
                                            >
                                                {project.name}
                                            </option>
                                        ))}
                                </NativeSelect>
                            </Field>
                            <Field
                                id="title"
                                label={t('erp.document.titleOptional')}
                                error={errors.title}
                            >
                                <Input
                                    id="title"
                                    dir="auto"
                                    maxLength={200}
                                    value={data.title}
                                    onChange={(e) =>
                                        setData('title', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                id="language"
                                label={t('erp.document.language')}
                                error={errors.language}
                            >
                                <NativeSelect
                                    id="language"
                                    value={data.language}
                                    onChange={(e) =>
                                        setData(
                                            'language',
                                            e.target.value === 'en'
                                                ? 'en'
                                                : 'ar',
                                        )
                                    }
                                >
                                    <option value="ar">
                                        {t('erp.document.languages.ar')}
                                    </option>
                                    <option value="en">
                                        {t('erp.document.languages.en')}
                                    </option>
                                </NativeSelect>
                            </Field>
                            <Field
                                id="issued-on"
                                label={t('erp.document.issuedOn')}
                                error={errors.issued_on}
                                hint={t('erp.document.issuedOnHint')}
                            >
                                <Input
                                    id="issued-on"
                                    type="date"
                                    value={data.issued_on}
                                    onChange={(e) =>
                                        setData('issued_on', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                id="due-on"
                                label={t(
                                    type === 'quote'
                                        ? 'erp.document.validUntil'
                                        : 'erp.document.dueOn',
                                )}
                                error={errors.due_on}
                                hint={t('erp.document.dueOnHint')}
                            >
                                <Input
                                    id="due-on"
                                    type="date"
                                    value={data.due_on}
                                    onChange={(e) =>
                                        setData('due_on', e.target.value)
                                    }
                                />
                            </Field>
                        </div>
                    </Panel>

                    <Panel title={t('erp.document.lines')}>
                        <div className="divide-y">
                            {data.lines.map((line, i) => (
                                <LineRow
                                    key={line.key}
                                    line={line}
                                    index={i}
                                    currency={currency}
                                    taxed={taxed}
                                    errors={errors}
                                    onChange={(change) =>
                                        setLine(line.key, change)
                                    }
                                    onRemove={() =>
                                        setData(
                                            'lines',
                                            data.lines.filter(
                                                (l) => l.key !== line.key,
                                            ),
                                        )
                                    }
                                />
                            ))}
                        </div>
                        {data.lines.length === 0 && (
                            <p className="py-4 text-sm text-muted-foreground">
                                {t('erp.document.noLines')}
                            </p>
                        )}
                        <div className="mt-3 flex flex-wrap gap-2">
                            {items.length > 0 && (
                                <NativeSelect
                                    className="w-auto max-w-full"
                                    aria-label={t('erp.document.fromCatalogue')}
                                    value=""
                                    onChange={(e) => addItem(e.target.value)}
                                >
                                    <option value="">
                                        {t('erp.document.fromCatalogue')}
                                    </option>
                                    {items.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {settings.uses_stock &&
                                            item.tracks_stock
                                                ? t('erp.stock.nameWithLeft', {
                                                      name: item.name,
                                                      n: trimNumber(
                                                          item.on_hand,
                                                      ),
                                                  })
                                                : item.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            )}
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    setData('lines', [...data.lines, blank()])
                                }
                            >
                                <Plus />
                                {t('erp.document.addLine')}
                            </Button>
                        </div>
                        <InputError message={errors.lines} />

                        <dl className="ms-auto mt-6 w-full max-w-sm space-y-2 text-sm">
                            <Total
                                label={t('erp.document.subtotal')}
                                amount={totals.subtotal}
                                currency={currency}
                            />
                            <div className="flex items-center justify-between gap-4 text-muted-foreground">
                                <dt className="flex items-center gap-2">
                                    <Label htmlFor="discount">
                                        {t('erp.document.discountPercent')}
                                    </Label>
                                    <Input
                                        id="discount"
                                        className="h-8 w-16"
                                        inputMode="decimal"
                                        dir="ltr"
                                        value={data.discount_percent}
                                        onChange={(e) =>
                                            setData(
                                                'discount_percent',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </dt>
                                <dd>
                                    <Money
                                        amount={0 - totals.discount}
                                        currency={currency}
                                    />
                                </dd>
                            </div>
                            <InputError message={errors.discount_percent} />
                            {taxed && (
                                <>
                                    <Total
                                        label={t('erp.document.net')}
                                        amount={totals.net}
                                        currency={currency}
                                    />
                                    <Total
                                        label={t('erp.document.tax')}
                                        amount={totals.tax}
                                        currency={currency}
                                    />
                                </>
                            )}
                            <Total
                                label={t('erp.document.total')}
                                amount={totals.total}
                                currency={currency}
                                strong
                            />
                        </dl>
                    </Panel>

                    <Panel>
                        <div className="grid gap-4 sm:grid-cols-2">
                            {TEXTS.map((field) => (
                                <Field
                                    key={field}
                                    id={field}
                                    label={t(`erp.document.${field}`)}
                                    error={errors[field]}
                                >
                                    <Textarea
                                        id={field}
                                        rows={4}
                                        dir="auto"
                                        value={data[field]}
                                        onChange={(e) =>
                                            setData(field, e.target.value)
                                        }
                                    />
                                </Field>
                            ))}
                        </div>
                    </Panel>

                    <InputError message={errors.document} />
                    <div className="flex gap-2">
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {t('erp.document.saveDraft')}
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={back}>{t('common.cancel')}</Link>
                        </Button>
                    </div>
                </form>
            </ErpPage>
        </>
    );
}

function LineRow({
    line,
    index,
    currency,
    taxed,
    errors,
    onChange,
    onRemove,
}: {
    line: Line;
    index: number;
    currency: string;
    taxed: boolean;
    errors: Partial<Record<string, string>>;
    onChange: (change: Partial<Line>) => void;
    onRemove: () => void;
}) {
    const { t } = useTranslation();
    const id = `line-${line.key}`;
    const problem = (field: string) => errors[`lines.${index}.${field}`];
    // Hours and expenses keep the quantity they came with.
    const linked = line.kind !== 'item';

    return (
        <div className="grid grid-cols-12 gap-x-3 gap-y-2 py-3 first:pt-0">
            <Field
                id={`${id}-description`}
                label={t('erp.document.description')}
                error={problem('description')}
                className="col-span-12 lg:col-span-5"
            >
                <Textarea
                    id={`${id}-description`}
                    rows={1}
                    className="min-h-9"
                    dir="auto"
                    required
                    value={line.description}
                    onChange={(e) => onChange({ description: e.target.value })}
                />
                {linked && (
                    <Pill tone="info">
                        {t(`erp.document.kinds.${line.kind}`)}
                    </Pill>
                )}
            </Field>
            <Field
                id={`${id}-quantity`}
                label={t('erp.document.quantity')}
                error={problem('quantity')}
                className="col-span-4 lg:col-span-1"
            >
                <Input
                    id={`${id}-quantity`}
                    inputMode="decimal"
                    dir="ltr"
                    required
                    disabled={linked}
                    value={line.quantity}
                    onChange={(e) => onChange({ quantity: e.target.value })}
                />
            </Field>
            <Field
                id={`${id}-unit`}
                label={t('erp.items.unit')}
                error={problem('unit')}
                className="col-span-4 lg:col-span-1"
            >
                <Input
                    id={`${id}-unit`}
                    dir="auto"
                    value={line.unit}
                    onChange={(e) => onChange({ unit: e.target.value })}
                />
            </Field>
            <Field
                id={`${id}-price`}
                label={t('erp.document.unitPrice')}
                error={problem('unit_price')}
                className="col-span-4 lg:col-span-2"
            >
                <Input
                    id={`${id}-price`}
                    inputMode="decimal"
                    dir="ltr"
                    required
                    value={line.unit_price}
                    onChange={(e) => onChange({ unit_price: e.target.value })}
                />
            </Field>
            {taxed && (
                <Field
                    id={`${id}-tax`}
                    label={t('erp.document.taxPercent')}
                    error={problem('tax_rate')}
                    className="col-span-4 lg:col-span-1"
                >
                    <Input
                        id={`${id}-tax`}
                        inputMode="decimal"
                        dir="ltr"
                        value={line.tax_rate}
                        onChange={(e) => onChange({ tax_rate: e.target.value })}
                    />
                </Field>
            )}
            <div className="col-span-8 flex items-end justify-end gap-1 pb-1 lg:col-span-2">
                <Money
                    amount={round2(
                        (Number(line.quantity) || 0) *
                            (Number(line.unit_price) || 0),
                    )}
                    currency={currency}
                    className="self-center pt-5 text-sm font-medium"
                />
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-8 text-destructive"
                    aria-label={t('erp.document.removeLine')}
                    onClick={onRemove}
                >
                    <Trash2 />
                </Button>
            </div>
        </div>
    );
}
