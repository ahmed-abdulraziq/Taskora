import DateTimePicker from '@react-native-community/datetimepicker';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Platform } from 'react-native';
import { dateToDay, dayToDate, todayIn, useFormat } from '@/lib/format';
import { useLocale } from '@/lib/locale';
import { Button, Field, Select, Sheet } from './kit';

/** A calendar day (Y-m-d), picked with the phone's own calendar. */
export function DateField({
    label,
    value,
    onChange,
    min,
    error,
    clearable,
}: {
    label: string;
    value: string | null;
    onChange: (day: string | null) => void;
    min?: string;
    error?: string;
    clearable?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const { t } = useTranslation();
    const { locale } = useLocale();
    const format = useFormat();
    const day = value ?? min ?? todayIn();

    if (Platform.OS === 'web') {
        return (
            <Field
                label={label}
                value={value ?? ''}
                placeholder="2026-12-31"
                onChangeText={(text) => onChange(text || null)}
                error={error}
                ltr
            />
        );
    }

    const picker = (
        <DateTimePicker
            mode="date"
            display={Platform.OS === 'ios' ? 'inline' : 'default'}
            locale={locale}
            value={dayToDate(day)}
            minimumDate={min ? dayToDate(min) : undefined}
            onValueChange={(_, date) => {
                if (Platform.OS === 'android') {
                    setOpen(false);
                }

                onChange(dateToDay(date));
            }}
            onDismiss={() => setOpen(false)}
        />
    );

    return (
        <>
            <Select
                label={label}
                value={value ? format.longDay(value) : t('mobile.noDate')}
                onPress={() => setOpen(true)}
                error={error}
            />
            {clearable && value && (
                <Button
                    kind="ghost"
                    label={t('mobile.clearDate')}
                    onPress={() => onChange(null)}
                />
            )}
            {Platform.OS === 'android' ? (
                open && picker
            ) : (
                <Sheet open={open} onClose={() => setOpen(false)} title={label}>
                    {picker}
                    <Button
                        label={t('common.close')}
                        onPress={() => setOpen(false)}
                    />
                </Sheet>
            )}
        </>
    );
}
