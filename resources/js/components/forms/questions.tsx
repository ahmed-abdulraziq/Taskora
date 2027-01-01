import { Plus, Trash2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Field } from '@/components/erp/bits';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import type { FormQuestion } from '@/types';

const TYPES: FormQuestion['type'][] = ['text', 'long', 'choice'];
const MAX_QUESTIONS = 15;

/** Choices are written one on each line. */
export type QuestionDraft = Omit<FormQuestion, 'id' | 'options'> & {
    options: string;
};

export const toDrafts = (questions: FormQuestion[]): QuestionDraft[] =>
    questions.map(({ id: _id, options, ...question }) => ({
        ...question,
        options: options.join('\n'),
    }));

export const fromDrafts = (questions: QuestionDraft[]) =>
    questions.map((question) => ({
        ...question,
        options: question.type === 'choice' ? question.options.split('\n') : [],
    }));

/** The questions of a public page, in the form that makes it. */
export function QuestionsEditor({
    questions,
    errors,
    onChange,
}: {
    questions: QuestionDraft[];
    errors: Partial<Record<string, string>>;
    onChange: (questions: QuestionDraft[]) => void;
}) {
    const { t } = useTranslation();
    const setQuestion = (index: number, next: Partial<QuestionDraft>) =>
        onChange(
            questions.map((q, i) => (i === index ? { ...q, ...next } : q)),
        );

    return (
        <fieldset className="grid gap-3">
            <legend className="mb-2 text-sm font-medium">
                {t('forms.fields.questions')}
            </legend>
            {questions.map((question, index) => (
                <div key={index} className="grid gap-3 rounded-xl border p-3">
                    <div className="flex items-start gap-2">
                        <div className="min-w-0 flex-1">
                            <Field
                                id={`rf-q${index}`}
                                label={t('forms.fields.question')}
                                error={errors[`questions.${index}.label`]}
                            >
                                <Input
                                    id={`rf-q${index}`}
                                    required
                                    maxLength={200}
                                    value={question.label}
                                    onChange={(e) =>
                                        setQuestion(index, {
                                            label: e.target.value,
                                        })
                                    }
                                />
                            </Field>
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="mt-5 text-destructive"
                            aria-label={t('forms.fields.removeQuestion')}
                            onClick={() =>
                                onChange(
                                    questions.filter((_, i) => i !== index),
                                )
                            }
                        >
                            <Trash2 />
                        </Button>
                    </div>
                    <div className="flex flex-wrap items-center gap-4">
                        <NativeSelect
                            className="w-auto"
                            aria-label={t('forms.fields.answerType')}
                            value={question.type}
                            onChange={(e) =>
                                setQuestion(index, {
                                    type: e.target
                                        .value as FormQuestion['type'],
                                })
                            }
                        >
                            {TYPES.map((type) => (
                                <option key={type} value={type}>
                                    {t(`forms.types.${type}`)}
                                </option>
                            ))}
                        </NativeSelect>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={question.required}
                                onCheckedChange={(v) =>
                                    setQuestion(index, {
                                        required: v === true,
                                    })
                                }
                            />
                            {t('forms.modes.required')}
                        </label>
                    </div>
                    {question.type === 'choice' && (
                        <Field
                            id={`rf-q${index}-options`}
                            label={t('forms.fields.options')}
                            error={errors[`questions.${index}.options`]}
                        >
                            <Textarea
                                id={`rf-q${index}-options`}
                                rows={3}
                                value={question.options}
                                onChange={(e) =>
                                    setQuestion(index, {
                                        options: e.target.value,
                                    })
                                }
                            />
                        </Field>
                    )}
                </div>
            ))}
            {questions.length < MAX_QUESTIONS && (
                <div>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            onChange([
                                ...questions,
                                {
                                    label: '',
                                    type: 'text',
                                    required: false,
                                    options: '',
                                },
                            ])
                        }
                    >
                        <Plus />
                        {t('forms.fields.addQuestion')}
                    </Button>
                </div>
            )}
        </fieldset>
    );
}

/** One question, for whoever answers on the public page. */
export function QuestionField({
    question,
    value,
    error,
    onChange,
}: {
    question: FormQuestion;
    value: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    const { t } = useTranslation();
    const id = `form-${question.id}`;
    const shared = { id, required: question.required, value };

    return (
        <Field
            id={id}
            label={
                question.required
                    ? question.label
                    : t('forms.public.optional', { label: question.label })
            }
            error={error}
        >
            {question.type === 'choice' ? (
                <NativeSelect
                    {...shared}
                    onChange={(e) => onChange(e.target.value)}
                >
                    <option value="">{t('forms.public.choose')}</option>
                    {question.options.map((option) => (
                        <option key={option} value={option}>
                            {option}
                        </option>
                    ))}
                </NativeSelect>
            ) : question.type === 'long' ? (
                <Textarea
                    {...shared}
                    rows={3}
                    maxLength={5000}
                    onChange={(e) => onChange(e.target.value)}
                />
            ) : (
                <Input
                    {...shared}
                    maxLength={300}
                    onChange={(e) => onChange(e.target.value)}
                />
            )}
        </Field>
    );
}
