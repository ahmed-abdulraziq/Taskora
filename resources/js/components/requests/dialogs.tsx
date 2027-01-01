import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Field } from '@/components/erp/bits';
import { ACT, FormDialog, KEEP } from '@/components/erp/dialogs';
import {
    fromDrafts,
    QuestionField,
    QuestionsEditor,
    toDrafts,
} from '@/components/forms/questions';
import { NativeSelect } from '@/components/native-select';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { approve, reject, store } from '@/routes/requests';
import {
    store as storeType,
    update as updateType,
} from '@/routes/requests/types';
import type { RequestApproval, RequestType, StaffRequest } from '@/types';

const APPROVALS: RequestApproval[] = ['manager', 'person', 'both'];

/** Choose what to ask for, then answer its questions. */
export function AskDialog({
    types,
    onClose,
}: {
    types: RequestType[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [id, setId] = useState(types[0].id);
    const type = types.find((one) => one.id === id) ?? types[0];
    const form = useForm<{ answers: Record<string, string>; note: string }>({
        answers: {},
        note: '',
    });
    const errors = form.errors as Partial<Record<string, string>>;

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('requests.new')}
            submitLabel={t('requests.send')}
            processing={form.processing}
            error={errors.request_type_id}
            onSubmit={() =>
                form.post(store.url({ requestType: type.id }), {
                    ...KEEP,
                    onSuccess: onClose,
                })
            }
        >
            <Field
                id="sr-type"
                label={t('requests.fields.type')}
                hint={type.description ?? undefined}
            >
                <NativeSelect
                    id="sr-type"
                    value={type.id}
                    onChange={(e) => {
                        setId(Number(e.target.value));
                        form.setData('answers', {});
                        form.clearErrors();
                    }}
                >
                    {types.map((one) => (
                        <option key={one.id} value={one.id}>
                            {one.name}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            {type.questions.map((question) => (
                <QuestionField
                    key={`${type.id}-${question.id}`}
                    question={question}
                    value={form.data.answers[question.id] ?? ''}
                    error={errors[`answers.${question.id}`]}
                    onChange={(value) =>
                        form.setData('answers', {
                            ...form.data.answers,
                            [question.id]: value,
                        })
                    }
                />
            ))}
            <Field
                id="sr-note"
                label={t('requests.fields.note')}
                error={errors.note}
            >
                <Textarea
                    id="sr-note"
                    rows={3}
                    maxLength={2000}
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

/** Yes, with a note if there's one, or no, with why. */
export function DecideDialog({
    request,
    approving,
    onClose,
}: {
    request: StaffRequest;
    approving: boolean;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({ note: '' });
    const errors = form.errors as Partial<Record<string, string>>;
    const route = approving ? approve : reject;

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t(
                approving ? 'requests.approveTitle' : 'requests.rejectTitle',
                { name: request.name },
            )}
            submitLabel={t(approving ? 'approvals.approve' : 'requests.reject')}
            destructive={!approving}
            processing={form.processing}
            error={errors.request}
            onSubmit={() =>
                form.post(route.url({ staffRequest: request.id }), {
                    ...ACT,
                    onSuccess: onClose,
                })
            }
        >
            <Field
                id="sr-decision"
                label={t(
                    approving
                        ? 'requests.fields.approveNote'
                        : 'requests.fields.rejectNote',
                )}
                error={errors.note}
            >
                <Textarea
                    id="sr-decision"
                    rows={3}
                    maxLength={500}
                    required={!approving}
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

export function RequestTypeDialog({
    type,
    people,
    onClose,
}: {
    type: RequestType | null;
    people: { id: number; name: string }[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({
        name: type?.name ?? '',
        description: type?.description ?? '',
        approval: type?.approval ?? ('manager' as RequestApproval),
        approver_id: type?.approver?.id ? String(type.approver.id) : '',
        open: type?.open ?? true,
        questions: toDrafts(type?.questions ?? []),
    });
    const { data, setData } = form;
    const errors = form.errors as Partial<Record<string, string>>;

    const submit = () => {
        form.transform((values) => ({
            ...values,
            questions: fromDrafts(values.questions),
        }));
        const done = { ...KEEP, onSuccess: onClose };

        if (type) {
            form.put(updateType.url({ requestType: type.id }), done);
        } else {
            form.post(storeType.url(), done);
        }
    };

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t(type ? 'requests.editType' : 'requests.newType')}
            processing={form.processing}
            onSubmit={submit}
            wide
        >
            <Field
                id="rt-name"
                label={t('requests.fields.typeName')}
                error={errors.name}
            >
                <Input
                    id="rt-name"
                    required
                    maxLength={80}
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                />
            </Field>
            <Field
                id="rt-description"
                label={t('requests.fields.description')}
                error={errors.description}
            >
                <Textarea
                    id="rt-description"
                    rows={2}
                    maxLength={500}
                    value={data.description}
                    onChange={(e) => setData('description', e.target.value)}
                />
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="rt-approval"
                    label={t('requests.fields.approval')}
                    error={errors.approval}
                >
                    <NativeSelect
                        id="rt-approval"
                        value={data.approval}
                        onChange={(e) =>
                            setData(
                                'approval',
                                e.target.value as RequestApproval,
                            )
                        }
                    >
                        {APPROVALS.map((approval) => (
                            <option key={approval} value={approval}>
                                {t(`requests.approvals.${approval}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                {data.approval !== 'manager' && (
                    <Field
                        id="rt-approver"
                        label={t('requests.fields.approver')}
                        error={errors.approver_id}
                    >
                        <NativeSelect
                            id="rt-approver"
                            value={data.approver_id}
                            onChange={(e) =>
                                setData('approver_id', e.target.value)
                            }
                        >
                            <option value="">{t('requests.anyManager')}</option>
                            {people.map((person) => (
                                <option key={person.id} value={person.id}>
                                    {person.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                )}
            </div>
            <QuestionsEditor
                questions={data.questions}
                errors={errors}
                onChange={(questions) => setData('questions', questions)}
            />
            <label className="flex items-center gap-2 text-sm">
                <Checkbox
                    checked={data.open}
                    onCheckedChange={(v) => setData('open', v === true)}
                />
                {t('requests.fields.open')}
            </label>
        </FormDialog>
    );
}
