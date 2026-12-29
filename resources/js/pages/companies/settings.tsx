import { Form, Head, router } from '@inertiajs/react';
import { Download, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import CompanyController from '@/actions/App/Http/Controllers/Companies/CompanyController';
import HolidayController from '@/actions/App/Http/Controllers/Companies/HolidayController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useCompany } from '@/hooks/use-company';
import { useLocale } from '@/hooks/use-locale';
import { formatDay } from '@/lib/calendar';
import { dashboard } from '@/routes';
import { exportMethod } from '@/routes/company';
import type { Usage, WorkHours } from '@/types';

type Props = {
    company: {
        name: string;
        slug: string;
        logo_url: string | null;
        domain: string | null;
        industry: string | null;
        size: string | null;
        country: string | null;
        timezone: string;
        locale: string;
        work_week: number[] | null;
        week_starts_on: number;
        work_hours: WorkHours;
    };
    holidays: Holiday[];
    usage: Record<
        'members' | 'departments' | 'projects' | 'storage_mb',
        Usage
    > | null;
    timezones: string[];
    hasPassword: boolean;
};

type Holiday = {
    id: number;
    name: string;
    starts_on: string;
    ends_on: string;
};

// Saturday first: the usual week start in Egypt and the Gulf.
const DAYS = [6, 7, 1, 2, 3, 4, 5];
// Where timesheet weeks begin: [value saved (0 = Sunday), day label].
const WEEK_STARTS = [
    [6, 6],
    [0, 7],
    [1, 1],
] as const;
const SIZES = ['1-10', '11-50', '51-200', '201-500', '500+'];
// The working day's fields: [key saved, label].
const WORK_HOURS = [
    ['start', 'dayStart'],
    ['end', 'dayEnd'],
    ['break_start', 'breakStart'],
    ['break_end', 'breakEnd'],
] as const;

const USAGE_LABELS = {
    members: 'company.usageMembers',
    departments: 'company.usageDepartments',
    projects: 'company.usageProjects',
    storage_mb: 'company.usageStorage',
} as const;

export default function CompanySettings({
    company,
    holidays,
    usage,
    timezones,
    hasPassword,
}: Props) {
    const { t } = useTranslation();
    const { can } = useCompany();
    const canExport = can('company.export');
    const canDelete = can('company.delete');
    const [exporting, setExporting] = useState(false);

    return (
        <>
            <Head title={t('company.settingsTitle')} />

            <div className="flex max-w-2xl flex-col gap-10 p-4 md:p-6">
                <Heading
                    title={t('company.settingsTitle')}
                    description={t('company.settingsDescription')}
                />

                <Form
                    {...CompanyController.update.form()}
                    options={{ preserveScroll: true }}
                    className="grid gap-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <Heading
                                variant="small"
                                title={t('company.profile')}
                            />

                            <div className="flex items-center gap-4">
                                {company.logo_url && (
                                    <img
                                        src={company.logo_url}
                                        alt=""
                                        className="size-16 rounded-xl border object-contain"
                                    />
                                )}
                                <div className="grid flex-1 gap-2">
                                    <Label htmlFor="logo">
                                        {t('onboarding.logo')}
                                    </Label>
                                    <Input
                                        id="logo"
                                        name="logo"
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp"
                                    />
                                    <InputError message={errors.logo} />
                                    {company.logo_url && (
                                        <label className="flex items-center gap-2 text-sm">
                                            <Checkbox
                                                name="remove_logo"
                                                value="1"
                                            />
                                            {t('company.removeLogo')}
                                        </label>
                                    )}
                                </div>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="name">
                                    {t('onboarding.companyName')}
                                </Label>
                                <Input
                                    id="name"
                                    name="name"
                                    required
                                    defaultValue={company.name}
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="domain">
                                    {t('onboarding.domain')}
                                </Label>
                                <Input
                                    id="domain"
                                    name="domain"
                                    dir="ltr"
                                    defaultValue={company.domain ?? ''}
                                    placeholder={t('onboarding.domainHint')}
                                />
                                <InputError message={errors.domain} />
                            </div>

                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="timezone">
                                        {t('onboarding.timezone')}
                                    </Label>
                                    <NativeSelect
                                        id="timezone"
                                        name="timezone"
                                        dir="ltr"
                                        defaultValue={company.timezone}
                                    >
                                        {timezones.map((zone) => (
                                            <option key={zone} value={zone}>
                                                {zone}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    <InputError message={errors.timezone} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="locale">
                                        {t('company.language')}
                                    </Label>
                                    <NativeSelect
                                        id="locale"
                                        name="locale"
                                        defaultValue={company.locale}
                                    >
                                        <option value="ar">
                                            {t('company.langAr')}
                                        </option>
                                        <option value="en">
                                            {t('company.langEn')}
                                        </option>
                                    </NativeSelect>
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="size">
                                        {t('company.size')}
                                    </Label>
                                    <NativeSelect
                                        id="size"
                                        name="size"
                                        defaultValue={company.size ?? ''}
                                    >
                                        <option value="">
                                            {t('common.none')}
                                        </option>
                                        {SIZES.map((size) => (
                                            <option key={size} value={size}>
                                                {size}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="week_starts_on">
                                        {t('company.weekStartsOn')}
                                    </Label>
                                    <NativeSelect
                                        id="week_starts_on"
                                        name="week_starts_on"
                                        defaultValue={company.week_starts_on}
                                    >
                                        {WEEK_STARTS.map(([value, day]) => (
                                            <option key={value} value={value}>
                                                {t(`company.days.${day}`)}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    <InputError
                                        message={errors.week_starts_on}
                                    />
                                </div>
                            </div>

                            <fieldset className="grid gap-2">
                                <legend className="mb-2 text-sm font-medium">
                                    {t('company.workWeek')}
                                </legend>
                                <div className="flex flex-wrap gap-3">
                                    {DAYS.map((day) => (
                                        <label
                                            key={day}
                                            className="flex items-center gap-2 rounded-lg border px-3 py-2 text-sm"
                                        >
                                            <Checkbox
                                                name="work_week[]"
                                                value={String(day)}
                                                defaultChecked={company.work_week?.includes(
                                                    day,
                                                )}
                                            />
                                            {t(`company.days.${day}`)}
                                        </label>
                                    ))}
                                </div>
                                <InputError message={errors.work_week} />
                            </fieldset>

                            <fieldset className="grid gap-2">
                                <legend className="mb-1 text-sm font-medium">
                                    {t('company.workHours')}
                                </legend>
                                <p className="text-xs text-muted-foreground">
                                    {t('company.workHoursHint')}
                                </p>
                                <div className="grid gap-3 sm:grid-cols-4">
                                    {WORK_HOURS.map(([key, label]) => (
                                        <div key={key} className="grid gap-1">
                                            <Label
                                                htmlFor={`work-hours-${key}`}
                                            >
                                                {t(`company.${label}`)}
                                            </Label>
                                            <Input
                                                id={`work-hours-${key}`}
                                                type="time"
                                                step={900}
                                                name={`work_hours[${key}]`}
                                                required={
                                                    key === 'start' ||
                                                    key === 'end'
                                                }
                                                defaultValue={
                                                    company.work_hours[key] ??
                                                    ''
                                                }
                                            />
                                            <InputError
                                                message={
                                                    errors[`work_hours.${key}`]
                                                }
                                            />
                                        </div>
                                    ))}
                                </div>
                            </fieldset>

                            <Button
                                type="submit"
                                className="justify-self-start"
                                disabled={processing}
                            >
                                {processing && <Spinner />}
                                {t('common.save')}
                            </Button>
                        </>
                    )}
                </Form>

                <Holidays holidays={holidays} />

                {usage && (
                    <section className="grid gap-4">
                        <Heading
                            variant="small"
                            title={t('company.usage')}
                            description={t('company.usageDescription')}
                        />
                        {(
                            Object.keys(
                                USAGE_LABELS,
                            ) as (keyof typeof USAGE_LABELS)[]
                        ).map((key) => {
                            const { used, limit } = usage[key];
                            const percent =
                                limit > 0
                                    ? Math.min(
                                          100,
                                          Math.round((used / limit) * 100),
                                      )
                                    : 0;

                            return (
                                <div key={key} className="grid gap-1">
                                    <div className="flex justify-between text-sm">
                                        <span>{t(USAGE_LABELS[key])}</span>
                                        <span className="text-muted-foreground">
                                            {t('company.usageOf', {
                                                used,
                                                limit,
                                            })}
                                        </span>
                                    </div>
                                    <div
                                        className="h-2 overflow-hidden rounded-full bg-muted"
                                        role="progressbar"
                                        aria-valuenow={used}
                                        aria-valuemin={0}
                                        aria-valuemax={limit}
                                        aria-label={t(USAGE_LABELS[key])}
                                    >
                                        <div
                                            className={
                                                percent >= 90
                                                    ? 'h-full bg-destructive'
                                                    : 'h-full bg-primary'
                                            }
                                            style={{ width: `${percent}%` }}
                                        />
                                    </div>
                                </div>
                            );
                        })}
                    </section>
                )}

                {canExport && (
                    <section className="grid gap-4">
                        <Heading
                            variant="small"
                            title={t('company.export.title')}
                            description={t('company.export.description')}
                        />
                        <div>
                            <Button
                                variant="outline"
                                disabled={exporting}
                                onClick={() =>
                                    router.post(
                                        exportMethod.url(),
                                        {},
                                        {
                                            preserveScroll: true,
                                            onStart: () => setExporting(true),
                                            onFinish: () => setExporting(false),
                                        },
                                    )
                                }
                            >
                                <Download className="size-4" />
                                {t('company.export.button')}
                            </Button>
                        </div>
                    </section>
                )}

                {canDelete && (
                    <DeleteCompany
                        name={company.name}
                        hasPassword={hasPassword}
                    />
                )}
            </div>
        </>
    );
}

/**
 * Days off for the whole company (T-118): reminders skip them, capacity
 * leaves them out and the calendar shades them.
 */
function Holidays({ holidays }: { holidays: Holiday[] }) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const day = (value: string) =>
        formatDay(value, locale, {
            weekday: 'short',
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        });

    return (
        <section className="grid gap-4">
            <Heading
                variant="small"
                title={t('company.holidays.title')}
                description={t('company.holidays.description')}
            />

            {holidays.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('company.holidays.empty')}
                </p>
            ) : (
                <ul className="divide-y rounded-xl border">
                    {holidays.map((holiday) => (
                        <li
                            key={holiday.id}
                            className="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2"
                        >
                            <span className="font-medium">{holiday.name}</span>
                            <span className="me-auto text-sm text-muted-foreground">
                                {holiday.starts_on === holiday.ends_on
                                    ? day(holiday.starts_on)
                                    : t('company.holidays.range', {
                                          from: day(holiday.starts_on),
                                          to: day(holiday.ends_on),
                                      })}
                            </span>
                            <Button
                                size="sm"
                                variant="ghost"
                                aria-label={t('company.holidays.remove', {
                                    name: holiday.name,
                                })}
                                onClick={() => {
                                    if (
                                        window.confirm(
                                            t(
                                                'company.holidays.confirmRemove',
                                                {
                                                    name: holiday.name,
                                                },
                                            ),
                                        )
                                    ) {
                                        router.delete(
                                            HolidayController.destroy.url({
                                                holiday: holiday.id,
                                            }),
                                            { preserveScroll: true },
                                        );
                                    }
                                }}
                            >
                                <Trash2 />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}

            <Form
                {...HolidayController.store.form()}
                options={{ preserveScroll: true }}
                resetOnSuccess
                className="grid gap-3 rounded-xl border p-3 sm:grid-cols-[1fr_auto_auto_auto] sm:items-end"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="holiday-name">
                                {t('company.holidays.name')}
                            </Label>
                            <Input
                                id="holiday-name"
                                name="name"
                                required
                                maxLength={100}
                                placeholder={t(
                                    'company.holidays.namePlaceholder',
                                )}
                            />
                            <InputError message={errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="holiday-from">
                                {t('company.holidays.from')}
                            </Label>
                            <Input
                                id="holiday-from"
                                name="starts_on"
                                type="date"
                                required
                            />
                            <InputError message={errors.starts_on} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="holiday-to">
                                {t('company.holidays.to')}
                            </Label>
                            <Input
                                id="holiday-to"
                                name="ends_on"
                                type="date"
                                required
                            />
                            <InputError message={errors.ends_on} />
                        </div>
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            {t('company.holidays.add')}
                        </Button>
                    </>
                )}
            </Form>
        </section>
    );
}

/**
 * Deleting the company for good (H16): the Owner types its name, and
 * their password when they have one.
 */
function DeleteCompany({
    name,
    hasPassword,
}: {
    name: string;
    hasPassword: boolean;
}) {
    const { t } = useTranslation();
    const [typed, setTyped] = useState('');

    return (
        <section className="grid gap-4">
            <Heading
                variant="small"
                title={t('company.delete.title')}
                description={t('company.delete.description')}
            />
            <div className="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10">
                <div className="space-y-0.5 text-red-600 dark:text-red-100">
                    <p className="font-medium">{t('common.warning')}</p>
                    <p className="text-sm">{t('company.delete.caution')}</p>
                </div>

                <Dialog>
                    <DialogTrigger asChild>
                        <Button variant="destructive">
                            {t('company.delete.title')}
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogTitle>
                            {t('company.delete.confirmTitle', { name })}
                        </DialogTitle>
                        <DialogDescription>
                            {t('company.delete.confirmBody')}
                        </DialogDescription>

                        <Form
                            {...CompanyController.destroy.form()}
                            resetOnError={['password']}
                            className="space-y-6"
                        >
                            {({ processing, errors, resetAndClearErrors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="delete-company-name">
                                            {t('company.delete.typeName', {
                                                name,
                                            })}
                                        </Label>
                                        <Input
                                            id="delete-company-name"
                                            name="name"
                                            value={typed}
                                            onChange={(e) =>
                                                setTyped(e.target.value)
                                            }
                                            autoComplete="off"
                                            dir="auto"
                                        />
                                        <InputError message={errors.name} />
                                    </div>

                                    {hasPassword && (
                                        <div className="grid gap-2">
                                            <Label htmlFor="delete-company-password">
                                                {t('common.password')}
                                            </Label>
                                            <PasswordInput
                                                id="delete-company-password"
                                                name="password"
                                                autoComplete="current-password"
                                            />
                                            <InputError
                                                message={errors.password}
                                            />
                                        </div>
                                    )}

                                    <DialogFooter className="gap-2">
                                        <DialogClose asChild>
                                            <Button
                                                variant="secondary"
                                                onClick={() => {
                                                    resetAndClearErrors();
                                                    setTyped('');
                                                }}
                                            >
                                                {t('common.cancel')}
                                            </Button>
                                        </DialogClose>
                                        <Button
                                            variant="destructive"
                                            type="submit"
                                            disabled={
                                                processing || typed !== name
                                            }
                                        >
                                            {t('company.delete.confirm')}
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            </div>
        </section>
    );
}

CompanySettings.layout = {
    breadcrumbs: [{ title: 'nav.companySettings', href: dashboard() }],
};
