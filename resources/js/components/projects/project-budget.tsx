import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useLocale } from '@/hooks/use-locale';
import { cn } from '@/lib/utils';
import { destroy, update } from '@/routes/projects/budget';
import type { ProjectBudget } from '@/types';

/** How much of the budget is spent: amber from 80%, red from all of it. */
export function BudgetBar({
    budget,
    className,
}: {
    budget: ProjectBudget;
    className?: string;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const number = (value: number) =>
        new Intl.NumberFormat(locale, {
            maximumFractionDigits: 1,
            numberingSystem: 'latn',
        }).format(value);

    return (
        <div className={cn('grid gap-1', className)}>
            <p className="text-xs text-muted-foreground">
                {t(`projects.budget.spent.${budget.kind}`, {
                    spent: number(budget.spent),
                    total: number(budget.total),
                    currency: budget.currency,
                })}
            </p>
            <div className="flex items-center gap-2">
                <div
                    role="progressbar"
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={Math.min(100, budget.percent)}
                    aria-valuetext={`${budget.percent}%`}
                    aria-label={t('projects.budget.title')}
                    className="h-1.5 min-w-16 flex-1 overflow-hidden rounded-full bg-muted"
                >
                    <div
                        className={cn(
                            'h-full rounded-full',
                            budget.percent >= 100
                                ? 'bg-red-500'
                                : budget.percent >= 80
                                  ? 'bg-amber-500'
                                  : 'bg-emerald-500',
                        )}
                        style={{ width: `${Math.min(100, budget.percent)}%` }}
                    />
                </div>
                <span
                    className={cn(
                        'text-end text-xs tabular-nums',
                        budget.percent >= 100
                            ? 'font-medium text-red-600 dark:text-red-400'
                            : 'text-muted-foreground',
                    )}
                >
                    {budget.percent}%
                </span>
            </div>
        </div>
    );
}

/** Setting the budget, in hours or, for whoever sees costs, in money. */
export function BudgetForm({
    projectKey,
    budget,
    kinds,
    currency,
}: {
    projectKey: string;
    budget: ProjectBudget | null;
    kinds: ProjectBudget['kind'][];
    currency: string | null;
}) {
    const { t } = useTranslation();
    const form = useForm({
        kind: budget?.kind ?? 'hours',
        total: budget ? String(budget.total) : '',
    });
    const url = { project: projectKey };
    const options = { preserveScroll: true };

    const save = (event: FormEvent) => {
        event.preventDefault();
        form.put(update.url(url), options);
    };

    return (
        <form onSubmit={save} className="grid gap-4">
            {budget && <BudgetBar budget={budget} className="sm:max-w-sm" />}
            <div className="flex flex-wrap items-start gap-3">
                {kinds.length > 1 && (
                    <div className="grid gap-2">
                        <Label htmlFor="budget-kind">
                            {t('projects.budget.kind')}
                        </Label>
                        <NativeSelect
                            id="budget-kind"
                            value={form.data.kind}
                            onChange={(e) =>
                                form.setData(
                                    'kind',
                                    e.target.value as ProjectBudget['kind'],
                                )
                            }
                        >
                            {kinds.map((kind) => (
                                <option key={kind} value={kind}>
                                    {t(`projects.budget.kinds.${kind}`, {
                                        currency,
                                    })}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                )}
                <div className="grid gap-2">
                    <Label htmlFor="budget-total">
                        {t(`projects.budget.kinds.${form.data.kind}`, {
                            currency,
                        })}
                    </Label>
                    <Input
                        id="budget-total"
                        type="number"
                        inputMode="decimal"
                        min="1"
                        step="0.01"
                        required
                        dir="ltr"
                        className="w-40"
                        value={form.data.total}
                        onChange={(e) => form.setData('total', e.target.value)}
                    />
                    <InputError
                        message={form.errors.total ?? form.errors.kind}
                    />
                </div>
            </div>
            {form.data.kind === 'amount' && (
                <p className="text-sm text-muted-foreground">
                    {t('projects.budget.amountHelp')}
                </p>
            )}
            <div className="flex gap-2">
                <Button type="submit" disabled={form.processing}>
                    {form.processing && <Spinner />}
                    {t('common.save')}
                </Button>
                {budget && (
                    <Button
                        type="button"
                        variant="ghost"
                        className="text-destructive"
                        onClick={() =>
                            router.delete(destroy.url(url), {
                                ...options,
                                onSuccess: () =>
                                    form.setData({ kind: 'hours', total: '' }),
                            })
                        }
                    >
                        {t('projects.budget.remove')}
                    </Button>
                )}
            </div>
        </form>
    );
}
