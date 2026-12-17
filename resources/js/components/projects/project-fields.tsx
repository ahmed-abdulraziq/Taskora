import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { PROJECT_ICONS, ProjectIcon } from '@/components/projects/bits';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { COLOR_NAMES, colorOf } from '@/lib/colors';
import { cn } from '@/lib/utils';
import type { ColorName } from '@/types';
import { PROJECT_STATUSES } from '@/lib/task-options';

export type ProjectFormData = {
    name: string;
    key: string;
    description: string;
    icon: string;
    color: ColorName;
    status: string;
    starts_on: string;
    due_on: string;
    team_ids: number[];
};

/**
 * A key from the name: the first letters of its words, or its first three
 * letters ("Vortex App" → "VA", "Vortex" → "VOR"). Arabic names give no
 * Latin letters, so the person types the key.
 */
export function suggestKey(name: string): string {
    const words = name
        .normalize('NFKD')
        .replace(/[^A-Za-z0-9\s]/g, '')
        .trim()
        .split(/\s+/)
        .filter(Boolean);

    if (words.length === 0) {
        return '';
    }

    const key =
        words.length > 1
            ? words.map((w) => w[0]).join('')
            : words[0].slice(0, 3);

    return key
        .toUpperCase()
        .replace(/^[0-9]+/, '')
        .slice(0, 10);
}

export function ColorPicker({
    value,
    onChange,
    name = 'color',
}: {
    value: ColorName;
    onChange: (color: ColorName) => void;
    name?: string;
}) {
    const { t } = useTranslation();

    return (
        <div
            role="radiogroup"
            aria-label={t('projects.fields.color')}
            className="flex flex-wrap gap-2"
        >
            {COLOR_NAMES.map((color) => (
                <label key={color} className="cursor-pointer">
                    <input
                        type="radio"
                        name={name}
                        value={color}
                        checked={value === color}
                        onChange={() => onChange(color)}
                        className="peer sr-only"
                    />
                    <span
                        className={cn(
                            'block size-6 rounded-full ring-offset-2 ring-offset-background peer-checked:ring-2 peer-checked:ring-foreground peer-focus-visible:ring-2 peer-focus-visible:ring-ring',
                            colorOf(color).dot,
                        )}
                    />
                    <span className="sr-only">{t(`colors.${color}`)}</span>
                </label>
            ))}
        </div>
    );
}

export function ProjectFields({
    data,
    setData,
    errors,
    teams,
    idPrefix,
    keyTouched,
    onKeyTouched,
}: {
    data: ProjectFormData;
    setData: <K extends keyof ProjectFormData>(
        key: K,
        value: ProjectFormData[K],
    ) => void;
    errors: Partial<Record<keyof ProjectFormData, string>>;
    teams: { id: number; name: string }[];
    idPrefix: string;
    keyTouched?: boolean;
    onKeyTouched?: () => void;
}) {
    const { t } = useTranslation();

    return (
        <div className="grid gap-4">
            <div className="grid gap-4 sm:grid-cols-[1fr_8rem]">
                <div className="grid gap-1">
                    <Label htmlFor={`${idPrefix}-name`}>
                        {t('projects.fields.name')}
                    </Label>
                    <Input
                        id={`${idPrefix}-name`}
                        required
                        maxLength={100}
                        dir="auto"
                        value={data.name}
                        onChange={(e) => {
                            setData('name', e.target.value);

                            if (!keyTouched) {
                                setData('key', suggestKey(e.target.value));
                            }
                        }}
                    />
                    <InputError message={errors.name} />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor={`${idPrefix}-key`}>
                        {t('projects.fields.key')}
                    </Label>
                    <Input
                        id={`${idPrefix}-key`}
                        required
                        minLength={2}
                        maxLength={10}
                        dir="ltr"
                        className="uppercase"
                        value={data.key}
                        onChange={(e) => {
                            onKeyTouched?.();
                            setData(
                                'key',
                                e.target.value
                                    .toUpperCase()
                                    .replace(/[^A-Z0-9]/g, ''),
                            );
                        }}
                    />
                    <InputError message={errors.key} />
                </div>
            </div>
            <p className="-mt-2 text-xs text-muted-foreground">
                {t('projects.keyHelp', { example: `${data.key || 'VTX'}-12` })}
            </p>

            <div className="grid gap-1">
                <Label htmlFor={`${idPrefix}-description`}>
                    {t('projects.fields.description')}
                </Label>
                <Input
                    id={`${idPrefix}-description`}
                    dir="auto"
                    value={data.description}
                    onChange={(e) => setData('description', e.target.value)}
                />
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
                <div className="grid gap-1">
                    <span className="text-sm font-medium">
                        {t('projects.fields.color')}
                    </span>
                    <ColorPicker
                        value={data.color}
                        name={`${idPrefix}-color`}
                        onChange={(color) => setData('color', color)}
                    />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor={`${idPrefix}-icon`}>
                        {t('projects.fields.icon')}
                    </Label>
                    <div className="flex items-center gap-2">
                        <ProjectIcon icon={data.icon} color={data.color} />
                        <NativeSelect
                            id={`${idPrefix}-icon`}
                            value={data.icon}
                            onChange={(e) => setData('icon', e.target.value)}
                        >
                            {Object.keys(PROJECT_ICONS).map((icon) => (
                                <option key={icon} value={icon}>
                                    {t(`projects.icons.${icon}`)}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                </div>
            </div>

            <div className="grid gap-4 sm:grid-cols-3">
                <div className="grid gap-1">
                    <Label htmlFor={`${idPrefix}-status`}>
                        {t('projects.fields.status')}
                    </Label>
                    <NativeSelect
                        id={`${idPrefix}-status`}
                        value={data.status}
                        onChange={(e) => setData('status', e.target.value)}
                    >
                        {PROJECT_STATUSES.map((s) => (
                            <option key={s} value={s}>
                                {t(`projects.statuses.${s}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </div>
                <div className="grid gap-1">
                    <Label htmlFor={`${idPrefix}-starts`}>
                        {t('projects.fields.startsOn')}
                    </Label>
                    <Input
                        id={`${idPrefix}-starts`}
                        type="date"
                        value={data.starts_on}
                        onChange={(e) => setData('starts_on', e.target.value)}
                    />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor={`${idPrefix}-due`}>
                        {t('projects.fields.dueOn')}
                    </Label>
                    <Input
                        id={`${idPrefix}-due`}
                        type="date"
                        value={data.due_on}
                        onChange={(e) => setData('due_on', e.target.value)}
                    />
                    <InputError message={errors.due_on} />
                </div>
            </div>

            {teams.length > 0 && (
                <fieldset className="grid gap-2">
                    <legend className="mb-1 text-sm font-medium">
                        {t('projects.fields.teams')}
                    </legend>
                    <div className="flex flex-wrap gap-3">
                        {teams.map((team) => (
                            <label
                                key={team.id}
                                className="flex items-center gap-2 text-sm"
                            >
                                <input
                                    type="checkbox"
                                    className="size-4 accent-primary"
                                    checked={data.team_ids.includes(team.id)}
                                    onChange={(e) =>
                                        setData(
                                            'team_ids',
                                            e.target.checked
                                                ? [...data.team_ids, team.id]
                                                : data.team_ids.filter(
                                                      (id) => id !== team.id,
                                                  ),
                                        )
                                    }
                                />
                                {team.name}
                            </label>
                        ))}
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {t('projects.teamsHelp')}
                    </p>
                </fieldset>
            )}
        </div>
    );
}

export function emptyProject(): ProjectFormData {
    return {
        name: '',
        key: '',
        description: '',
        icon: 'folder',
        color: 'blue',
        status: 'active',
        starts_on: '',
        due_on: '',
        team_ids: [],
    };
}

/** Empty strings become null, so optional dates and text are cleared. */
export function toPayload(data: ProjectFormData): Record<string, unknown> {
    return {
        ...data,
        description: data.description || null,
        starts_on: data.starts_on || null,
        due_on: data.due_on || null,
    };
}
