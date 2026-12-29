import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import {
    AvatarStack,
    LabelChip,
    PersonAvatar,
} from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { Label, Person } from '@/types';

function sameIds(a: number[], b: number[]): boolean {
    return a.length === b.length && a.every((id) => b.includes(id));
}

/**
 * A multi-select in a dropdown. The choice is saved once, when the menu
 * closes, so ticking several people sends one request.
 */
export function MultiPicker<T extends { id: number }>({
    options,
    selected,
    onChange,
    disabled,
    title,
    empty,
    renderOption,
    renderValue,
}: {
    options: T[];
    selected: number[];
    onChange: (ids: number[]) => void;
    disabled?: boolean;
    title: string;
    empty: string;
    renderOption: (option: T) => ReactNode;
    renderValue: (chosen: T[]) => ReactNode;
}) {
    const [draft, setDraft] = useState<number[] | null>(null);
    const current = draft ?? selected;
    const chosen = options.filter((o) => current.includes(o.id));

    return (
        <DropdownMenu
            onOpenChange={(open) => {
                if (open) {
                    setDraft(selected);
                } else {
                    if (draft && !sameIds(draft, selected)) {
                        onChange(draft);
                    }

                    setDraft(null);
                }
            }}
        >
            <DropdownMenuTrigger asChild disabled={disabled}>
                <Button
                    variant="ghost"
                    size="sm"
                    className="h-auto min-h-8 justify-start px-2 py-1 font-normal"
                >
                    {chosen.length > 0 ? (
                        renderValue(chosen)
                    ) : (
                        <span className="flex items-center gap-1 text-muted-foreground">
                            <Plus className="size-3.5" />
                            {empty}
                        </span>
                    )}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="max-h-72 w-56">
                <DropdownMenuLabel>{title}</DropdownMenuLabel>
                {options.map((option) => (
                    <DropdownMenuCheckboxItem
                        key={option.id}
                        checked={current.includes(option.id)}
                        onSelect={(event) => event.preventDefault()}
                        onCheckedChange={(checked) =>
                            setDraft((ids) =>
                                checked
                                    ? [...(ids ?? selected), option.id]
                                    : (ids ?? selected).filter(
                                          (id) => id !== option.id,
                                      ),
                            )
                        }
                    >
                        {renderOption(option)}
                    </DropdownMenuCheckboxItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

export function PeoplePicker({
    people,
    selected,
    onChange,
    disabled,
}: {
    people: Person[];
    selected: number[];
    onChange: (ids: number[]) => void;
    disabled?: boolean;
}) {
    const { t } = useTranslation();

    return (
        <MultiPicker
            options={people}
            selected={selected}
            onChange={onChange}
            disabled={disabled}
            title={t('tasks.fields.assignees')}
            empty={t('tasks.assign')}
            renderOption={(person) => (
                <span className="flex items-center gap-2">
                    <PersonAvatar person={person} className="size-5" />
                    {person.name}
                </span>
            )}
            renderValue={(chosen) => (
                <span className="flex items-center gap-2">
                    <AvatarStack people={chosen} max={4} />
                    {chosen.length === 1 && (
                        <span className="text-sm">{chosen[0].name}</span>
                    )}
                </span>
            )}
        />
    );
}

export function LabelPicker({
    labels,
    selected,
    onChange,
    disabled,
}: {
    labels: Label[];
    selected: number[];
    onChange: (ids: number[]) => void;
    disabled?: boolean;
}) {
    const { t } = useTranslation();

    return (
        <MultiPicker
            options={labels}
            selected={selected}
            onChange={onChange}
            disabled={disabled}
            title={t('tasks.fields.labels')}
            empty={
                labels.length > 0 ? t('tasks.addLabel') : t('tasks.noLabels')
            }
            renderOption={(label) => <LabelChip label={label} />}
            renderValue={(chosen) => (
                <span className="flex flex-wrap gap-1">
                    {chosen.map((label) => (
                        <LabelChip key={label.id} label={label} />
                    ))}
                </span>
            )}
        />
    );
}
