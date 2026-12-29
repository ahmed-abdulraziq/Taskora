import { Head, router, useForm } from '@inertiajs/react';
import { LocateFixed, MapPin, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import {
    ErpPage,
    Facts,
    Field,
    Panel,
    Pill,
    useErpFormat,
} from '@/components/erp/bits';
import { ACT, confirmDelete, FormDialog, KEEP } from '@/components/erp/dialogs';
import { DeviceDialog } from '@/components/erp/people';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { locate, mapUrl, parsePoint } from '@/lib/place';
import type { LocateProblem } from '@/lib/place';
import { index as erpHome } from '@/routes/erp';
import {
    index as attendanceIndex,
    settings as saveSettings,
    setup,
} from '@/routes/erp/attendance';
import {
    approve as approveDevice,
    destroy as destroyDevice,
} from '@/routes/erp/attendance/devices';
import {
    destroy as destroyPlace,
    store as storePlace,
    update as updatePlace,
} from '@/routes/erp/attendance/places';
import type { AttendanceCheck, AttendanceDevice, WorkPlace } from '@/types';

const CHECKS = ['none', 'location', 'device', 'either', 'both'] as const;

const EXAMPLE_POINT = '30.044420, 31.235712';

type Props = {
    settings: {
        enabled: boolean;
        late_grace_minutes: number;
        check: AttendanceCheck;
        networks: string[];
    };
    /** This person's internet address, as the server sees it. */
    your_address: string | null;
    places: WorkPlace[];
    devices: AttendanceDevice[];
    workHours: { start: string; end: string };
};

/** How attendance counts, and how the company knows people are there. */
export default function AttendanceSetup(props: Props) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('erp.attendance.settings')} />
            <ErpPage title={t('erp.attendance.settings')}>
                <div className="grid max-w-3xl gap-5">
                    <Rules {...props} />
                    <Places places={props.places} />
                    <Devices devices={props.devices} />
                </div>
            </ErpPage>
        </>
    );
}

function Rules({ settings, workHours, your_address }: Props) {
    const { t } = useTranslation();
    const { time: clock } = useErpFormat();
    const form = useForm({
        enabled: settings.enabled,
        late_grace_minutes: String(settings.late_grace_minutes),
        check: settings.check,
        networks: (settings.networks ?? []).join('\n'),
    });
    const listed = splitAddresses(form.data.networks);
    const networkError = Object.entries(form.errors).find(([key]) =>
        key.startsWith('networks'),
    )?.[1];

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.transform((data) => ({
                    ...data,
                    networks: splitAddresses(data.networks),
                }));
                form.put(saveSettings.url(), KEEP);
            }}
        >
            <Panel>
                <div className="grid gap-5">
                    <div className="flex items-center gap-2.5">
                        <Checkbox
                            id="as-on"
                            checked={form.data.enabled}
                            onCheckedChange={(on) =>
                                form.setData('enabled', on === true)
                            }
                        />
                        <Label htmlFor="as-on">
                            {t('erp.attendance.enabled')}
                        </Label>
                    </div>
                    <Field
                        id="as-grace"
                        label={t('erp.attendance.grace')}
                        error={form.errors.late_grace_minutes}
                        hint={t('erp.attendance.settingsHelp', {
                            from: clock(workHours.start),
                            to: clock(workHours.end),
                        })}
                    >
                        <Input
                            id="as-grace"
                            type="number"
                            min={0}
                            max={240}
                            required
                            className="max-w-32"
                            value={form.data.late_grace_minutes}
                            onChange={(e) =>
                                form.setData(
                                    'late_grace_minutes',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                    <fieldset className="grid gap-2">
                        <legend className="mb-2 text-sm font-medium">
                            {t('erp.attendance.checkTitle')}
                        </legend>
                        {CHECKS.map((check) => (
                            <label
                                key={check}
                                className="flex cursor-pointer items-start gap-3 rounded-xl border p-3 has-checked:border-primary has-checked:bg-primary/5"
                            >
                                <input
                                    type="radio"
                                    name="check"
                                    className="mt-1 accent-primary"
                                    checked={form.data.check === check}
                                    onChange={() =>
                                        form.setData('check', check)
                                    }
                                />
                                <span className="grid gap-0.5">
                                    <span className="text-sm font-medium">
                                        {t(`erp.attendance.checks.${check}`)}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {t(
                                            `erp.attendance.checksHelp.${check}`,
                                        )}
                                    </span>
                                </span>
                            </label>
                        ))}
                        <p className="text-xs text-muted-foreground">
                            {t('erp.attendance.checkHomeNote')}
                        </p>
                        <InputError message={form.errors.check} />
                    </fieldset>
                    <Field
                        id="as-networks"
                        label={t('erp.attendance.networks')}
                        error={networkError}
                        hint={t('erp.attendance.networksHelp')}
                    >
                        <textarea
                            id="as-networks"
                            dir="ltr"
                            rows={3}
                            className="min-h-20 w-full max-w-sm rounded-md border bg-transparent px-3 py-2 font-mono text-sm shadow-xs"
                            placeholder="41.33.10.25"
                            value={form.data.networks}
                            onChange={(e) =>
                                form.setData('networks', e.target.value)
                            }
                        />
                    </Field>
                    {your_address && !listed.includes(your_address) && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="justify-self-start"
                            onClick={() =>
                                form.setData(
                                    'networks',
                                    [...listed, your_address].join('\n'),
                                )
                            }
                        >
                            <Plus />
                            {t('erp.attendance.addMyNetwork', {
                                address: your_address,
                            })}
                        </Button>
                    )}
                    <Button
                        type="submit"
                        className="justify-self-start"
                        disabled={form.processing || !form.isDirty}
                    >
                        {form.processing && <Spinner />}
                        {t('common.save')}
                    </Button>
                </div>
            </Panel>
        </form>
    );
}

/** One address or range per line (or separated by commas). */
function splitAddresses(text: string): string[] {
    return text
        .split(/[\s,]+/)
        .map((one) => one.trim())
        .filter((one) => one !== '');
}

function Places({ places }: { places: WorkPlace[] }) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState<WorkPlace | 'new' | null>(null);

    return (
        <Panel
            title={t('erp.attendance.places')}
            action={
                <Button
                    size="sm"
                    variant="outline"
                    onClick={() => setEditing('new')}
                >
                    <Plus />
                    {t('erp.attendance.addPlace')}
                </Button>
            }
        >
            {places.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('erp.attendance.noPlaces')}
                </p>
            ) : (
                <ul className="divide-y">
                    {places.map((place) => (
                        <li
                            key={place.id}
                            className="flex items-center gap-3 py-2.5 first:pt-0 last:pb-0"
                        >
                            <MapPin className="size-4 shrink-0 text-muted-foreground" />
                            <div className="me-auto min-w-0">
                                <p
                                    className="truncate text-sm font-medium"
                                    dir="auto"
                                >
                                    {place.name}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {t('erp.attendance.within', {
                                        n: place.radius,
                                    })}
                                    {' · '}
                                    <a
                                        href={mapUrl(
                                            place.latitude,
                                            place.longitude,
                                        )}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="text-primary hover:underline"
                                    >
                                        {t('erp.attendance.seeOnMap')}
                                    </a>
                                </p>
                            </div>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="size-8"
                                aria-label={t('erp.attendance.editPlace')}
                                onClick={() => setEditing(place)}
                            >
                                <Pencil className="size-4" />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="size-8 text-destructive"
                                aria-label={t('erp.attendance.deletePlace')}
                                onClick={() =>
                                    confirmDelete(
                                        t('erp.attendance.confirmPlace', {
                                            name: place.name,
                                        }),
                                        destroyPlace.url({
                                            workPlace: place.id,
                                        }),
                                    )
                                }
                            >
                                <Trash2 className="size-4" />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
            {editing && (
                <PlaceDialog
                    place={editing === 'new' ? null : editing}
                    onClose={() => setEditing(null)}
                />
            )}
        </Panel>
    );
}

function PlaceDialog({
    place,
    onClose,
}: {
    place: WorkPlace | null;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [locating, setLocating] = useState(false);
    const [text, setText] = useState(
        place ? `${place.latitude}, ${place.longitude}` : '',
    );
    const form = useForm({
        name: place?.name ?? '',
        radius: String(place?.radius ?? 150),
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const point = parsePoint(text);

    const here = async () => {
        setLocating(true);

        try {
            const { latitude, longitude, accuracy } = await locate();
            setText(`${latitude.toFixed(6)}, ${longitude.toFixed(6)}`);

            // A computer's guess can be streets away.
            if (accuracy > 100) {
                toast.warning(
                    t('erp.attendance.roughPlace', { n: Math.round(accuracy) }),
                );
            }
        } catch (why) {
            toast.error(t(`erp.attendance.locate.${why as LocateProblem}`));
        }

        setLocating(false);
    };

    const save = () => {
        const options = { ...KEEP, onSuccess: onClose };
        form.transform((data) => ({ ...data, ...point }));

        if (place) {
            form.put(updatePlace.url({ workPlace: place.id }), options);
        } else {
            form.post(storePlace.url(), options);
        }
    };

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t(
                place ? 'erp.attendance.editPlace' : 'erp.attendance.addPlace',
            )}
            description={t('erp.attendance.placeHelp')}
            processing={form.processing}
            onSubmit={save}
        >
            <Field
                id="wp-name"
                label={t('erp.attendance.placeName')}
                error={errors.name}
            >
                <Input
                    id="wp-name"
                    dir="auto"
                    required
                    maxLength={100}
                    placeholder={t('erp.attendance.placeNameExample')}
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
            </Field>
            <Field
                id="wp-point"
                label={t('erp.attendance.point')}
                error={
                    text.trim() !== '' && !point
                        ? t('erp.attendance.pointUnknown')
                        : (errors.latitude ?? errors.longitude)
                }
                hint={t('erp.attendance.pointHint')}
            >
                <Input
                    id="wp-point"
                    dir="ltr"
                    required
                    placeholder={EXAMPLE_POINT}
                    value={text}
                    onChange={(e) => setText(e.target.value)}
                />
            </Field>
            <div className="flex flex-wrap items-center gap-3">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={locating}
                    onClick={here}
                >
                    {locating ? <Spinner /> : <LocateFixed />}
                    {t('erp.attendance.useMyLocation')}
                </Button>
                {point && (
                    <a
                        href={mapUrl(point.latitude, point.longitude)}
                        target="_blank"
                        rel="noreferrer"
                        className="text-sm text-primary hover:underline"
                    >
                        {t('erp.attendance.seeOnMap')}
                    </a>
                )}
            </div>
            <Field
                id="wp-radius"
                label={t('erp.attendance.radius')}
                error={errors.radius}
                hint={t('erp.attendance.radiusHint')}
            >
                <Input
                    id="wp-radius"
                    type="number"
                    min={30}
                    max={5000}
                    required
                    className="max-w-32"
                    value={form.data.radius}
                    onChange={(e) => form.setData('radius', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

function Devices({ devices }: { devices: AttendanceDevice[] }) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [adding, setAdding] = useState(false);

    return (
        <Panel
            title={t('erp.attendance.devices')}
            action={
                <Button
                    size="sm"
                    variant="outline"
                    onClick={() => setAdding(true)}
                >
                    <Plus />
                    {t('erp.attendance.addDevice')}
                </Button>
            }
        >
            <p className="mb-3 text-sm text-muted-foreground">
                {t('erp.attendance.devicesHelp')}
            </p>
            <ul className="divide-y">
                {devices.map((device) => (
                    <li
                        key={device.id}
                        className="flex flex-wrap items-center gap-x-3 gap-y-2 py-2.5 last:pb-0"
                    >
                        <div className="me-auto min-w-0 space-y-0.5">
                            <p className="flex flex-wrap items-center gap-2 text-sm font-medium">
                                <span dir="auto">{device.name}</span>
                                {!device.approved && (
                                    <Pill tone="warn">
                                        {t('erp.leave.states.submitted')}
                                    </Pill>
                                )}
                                {device.this_one && (
                                    <Pill tone="info">
                                        {t('erp.attendance.thisDevice')}
                                    </Pill>
                                )}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                <Facts
                                    of={[
                                        device.user?.name ??
                                            t('erp.attendance.everyone'),
                                        device.last_used_at &&
                                            t('erp.attendance.lastUsed', {
                                                date: date(
                                                    device.last_used_at.slice(
                                                        0,
                                                        10,
                                                    ),
                                                ),
                                            }),
                                    ]}
                                />
                            </p>
                        </div>
                        {!device.approved && (
                            <Button
                                size="sm"
                                onClick={() =>
                                    router.post(
                                        approveDevice.url({
                                            attendanceDevice: device.id,
                                        }),
                                        {},
                                        ACT,
                                    )
                                }
                            >
                                {t('erp.people.approve')}
                            </Button>
                        )}
                        <Button
                            size="sm"
                            variant="ghost"
                            className="text-destructive"
                            onClick={() =>
                                confirmDelete(
                                    t('erp.attendance.confirmDevice', {
                                        name: device.name,
                                    }),
                                    destroyDevice.url({
                                        attendanceDevice: device.id,
                                    }),
                                )
                            }
                        >
                            {t(
                                device.approved
                                    ? 'erp.attendance.removeDevice'
                                    : 'erp.people.reject',
                            )}
                        </Button>
                    </li>
                ))}
            </ul>
            {adding && (
                <DeviceDialog forEveryone onClose={() => setAdding(false)} />
            )}
        </Panel>
    );
}

AttendanceSetup.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpAttendance', href: attendanceIndex() },
        { title: 'erp.attendance.settings', href: setup() },
    ],
};
