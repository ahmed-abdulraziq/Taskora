import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Field } from '@/components/erp/bits';
import { FormDialog, KEEP } from '@/components/erp/dialogs';
import { NativeSelect } from '@/components/native-select';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { due, give, store, takeBack, update } from '@/routes/assets';
import type { CompanyAsset } from '@/types';

/** Today where the person is, as 2027-01-31. */
const today = () => new Date().toLocaleDateString('en-CA');

export function AssetDialog({
    asset,
    categories,
    onClose,
}: {
    asset: CompanyAsset | null;
    categories: string[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({
        name: asset?.name ?? '',
        category: asset?.category ?? '',
        serial: asset?.serial ?? '',
        note: asset?.note ?? '',
    });
    const { data, setData, errors } = form;

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t(asset ? 'assets.edit' : 'assets.new')}
            processing={form.processing}
            onSubmit={() => {
                const done = { ...KEEP, onSuccess: onClose };

                if (asset) {
                    form.put(update.url({ companyAsset: asset.id }), done);
                } else {
                    form.post(store.url(), done);
                }
            }}
        >
            <Field
                id="as-name"
                label={t('assets.fields.name')}
                error={errors.name}
            >
                <Input
                    id="as-name"
                    required
                    maxLength={120}
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                />
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="as-category"
                    label={t('assets.fields.category')}
                    error={errors.category}
                >
                    <Input
                        id="as-category"
                        maxLength={60}
                        list="as-categories"
                        value={data.category}
                        onChange={(e) => setData('category', e.target.value)}
                    />
                    <datalist id="as-categories">
                        {categories.map((category) => (
                            <option key={category} value={category} />
                        ))}
                    </datalist>
                </Field>
                <Field
                    id="as-serial"
                    label={t('assets.fields.serial')}
                    error={errors.serial}
                >
                    <Input
                        id="as-serial"
                        maxLength={100}
                        value={data.serial}
                        onChange={(e) => setData('serial', e.target.value)}
                    />
                </Field>
            </div>
            <Field
                id="as-note"
                label={t('assets.fields.note')}
                error={errors.note}
            >
                <Textarea
                    id="as-note"
                    rows={3}
                    maxLength={1000}
                    value={data.note}
                    onChange={(e) => setData('note', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

export function GiveDialog({
    asset,
    people,
    onClose,
}: {
    asset: CompanyAsset;
    people: { id: number; name: string }[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({
        user_id: '',
        given_on: today(),
        due_on: '',
        note: '',
    });
    const { data, setData, errors } = form;

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('assets.giveTitle', { name: asset.name })}
            submitLabel={t('assets.give')}
            processing={form.processing}
            onSubmit={() =>
                form.post(give.url({ companyAsset: asset.id }), {
                    ...KEEP,
                    onSuccess: onClose,
                })
            }
        >
            <Field
                id="ag-person"
                label={t('assets.fields.person')}
                error={errors.user_id}
            >
                <NativeSelect
                    id="ag-person"
                    required
                    value={data.user_id}
                    onChange={(e) => setData('user_id', e.target.value)}
                >
                    <option value="">{t('forms.public.choose')}</option>
                    {people.map((person) => (
                        <option key={person.id} value={person.id}>
                            {person.name}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="ag-on"
                    label={t('assets.fields.givenOn')}
                    error={errors.given_on}
                >
                    <Input
                        id="ag-on"
                        type="date"
                        required
                        max={today()}
                        value={data.given_on}
                        onChange={(e) => setData('given_on', e.target.value)}
                    />
                </Field>
                <Field
                    id="ag-due"
                    label={t('assets.fields.dueOn')}
                    hint={t('assets.fields.dueHint')}
                    error={errors.due_on}
                >
                    <Input
                        id="ag-due"
                        type="date"
                        min={data.given_on}
                        value={data.due_on}
                        onChange={(e) => setData('due_on', e.target.value)}
                    />
                </Field>
            </div>
            <Field
                id="ag-note"
                label={t('assets.fields.givenNote')}
                error={errors.note}
            >
                <Textarea
                    id="ag-note"
                    rows={2}
                    maxLength={500}
                    value={data.note}
                    onChange={(e) => setData('note', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

export function TakeBackDialog({
    asset,
    onClose,
}: {
    asset: CompanyAsset;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({ returned_on: today(), note: '' });
    const { data, setData, errors } = form;

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('assets.takeBackTitle', {
                name: asset.name,
                person: asset.holder?.name,
            })}
            submitLabel={t('assets.takeBack')}
            processing={form.processing}
            onSubmit={() =>
                form.post(takeBack.url({ companyAsset: asset.id }), {
                    ...KEEP,
                    onSuccess: onClose,
                })
            }
        >
            <Field
                id="ab-on"
                label={t('assets.fields.returnedOn')}
                error={errors.returned_on}
            >
                <Input
                    id="ab-on"
                    type="date"
                    required
                    min={asset.holder?.given_on}
                    max={today()}
                    value={data.returned_on}
                    onChange={(e) => setData('returned_on', e.target.value)}
                />
            </Field>
            <Field
                id="ab-note"
                label={t('assets.fields.returnedNote')}
                error={errors.note}
            >
                <Textarea
                    id="ab-note"
                    rows={2}
                    maxLength={500}
                    value={data.note}
                    onChange={(e) => setData('note', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

export function DueDialog({
    asset,
    onClose,
}: {
    asset: CompanyAsset;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({ due_on: asset.holder?.due_on ?? '' });

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('assets.changeDue')}
            processing={form.processing}
            onSubmit={() =>
                form.put(due.url({ companyAsset: asset.id }), {
                    ...KEEP,
                    onSuccess: onClose,
                })
            }
        >
            <Field
                id="ad-due"
                label={t('assets.fields.dueOn')}
                hint={t('assets.fields.dueHint')}
                error={form.errors.due_on}
            >
                <Input
                    id="ad-due"
                    type="date"
                    min={asset.holder?.given_on}
                    value={form.data.due_on}
                    onChange={(e) => form.setData('due_on', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}
