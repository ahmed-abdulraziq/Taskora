import { router, useForm } from '@inertiajs/react';
import { Check, Search, Shield, UserMinus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { PersonAvatar } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { matchPeople } from '@/lib/chat';
import { cn } from '@/lib/utils';
import { archive, settings, update } from '@/routes/chat';
import { store as directStore } from '@/routes/chat/direct';
import { store as groupStore } from '@/routes/chat/groups';
import {
    destroy as removeMember,
    role,
    store as addMembers,
} from '@/routes/chat/members';
import { task } from '@/routes/chat/messages';
import { store as roomStore } from '@/routes/chat/rooms';
import type {
    ActiveConversation,
    ChatMessage,
    ChatProjectOption,
    ChatSettings,
    Person,
    RoomCreators,
    RoomVisibility,
} from '@/types';

const MAX_GROUP_OTHERS = 7;
const VISIBILITIES: RoomVisibility[] = ['public', 'private'];
const CREATORS: RoomCreators[] = ['everyone', 'managers'];

/**
 * A searchable list of people with checkboxes (or one click when only
 * one may be picked).
 */
function PeopleList({
    people,
    selected,
    onToggle,
    max,
}: {
    people: Person[];
    selected: number[];
    onToggle: (id: number) => void;
    max?: number;
}) {
    const { t } = useTranslation();
    const [query, setQuery] = useState('');
    const shown = matchPeople(people, query, 200);

    return (
        <div className="grid gap-2">
            <div className="relative">
                <Search className="absolute start-2.5 top-2.5 size-4 text-muted-foreground" />
                <Input
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    placeholder={t('chat.findPeople')}
                    className="ps-8"
                    autoFocus
                />
            </div>
            <ul className="max-h-64 overflow-y-auto rounded-md border p-1">
                {shown.length === 0 && (
                    <li className="p-2 text-sm text-muted-foreground">
                        {t('chat.noPeople')}
                    </li>
                )}
                {shown.map((person) => {
                    const checked = selected.includes(person.id);
                    const full =
                        max !== undefined && !checked && selected.length >= max;

                    return (
                        <li key={person.id}>
                            <button
                                type="button"
                                disabled={full}
                                onClick={() => onToggle(person.id)}
                                className={cn(
                                    'flex w-full items-center gap-2 rounded-sm px-2 py-1.5 text-start text-sm hover:bg-accent disabled:opacity-50',
                                    checked && 'bg-accent',
                                )}
                            >
                                <PersonAvatar
                                    person={person}
                                    className="size-6"
                                />
                                <span className="me-auto truncate">
                                    {person.name}
                                </span>
                                {checked && <Check className="size-4" />}
                            </button>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}

/**
 * A new direct message or group chat (T-410). A group of one becomes a
 * direct message.
 */
export function NewChatDialog({
    mode,
    people,
    onClose,
}: {
    mode: 'direct' | 'group' | null;
    people: Person[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm<{ user_ids: number[]; name: string }>({
        user_ids: [],
        name: '',
    });

    const close = () => {
        form.reset();
        form.clearErrors();
        onClose();
    };

    const startDirect = (id: number) =>
        router.post(
            directStore.url(),
            { user_id: id },
            {
                onSuccess: close,
                onError: (errors) =>
                    form.setError('user_ids', Object.values(errors)[0] ?? ''),
            },
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(groupStore.url(), { onSuccess: close });
    };

    return (
        <Dialog open={mode !== null} onOpenChange={(open) => !open && close()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {mode === 'group'
                            ? t('chat.newGroup')
                            : t('chat.newDirect')}
                    </DialogTitle>
                    <DialogDescription>
                        {mode === 'group'
                            ? t('chat.newGroupHint', {
                                  max: MAX_GROUP_OTHERS + 1,
                              })
                            : t('chat.newDirectHint')}
                    </DialogDescription>
                </DialogHeader>
                {mode === 'direct' ? (
                    <>
                        <PeopleList
                            people={people}
                            selected={[]}
                            onToggle={startDirect}
                        />
                        <InputError message={form.errors.user_ids} />
                    </>
                ) : (
                    <form onSubmit={submit} className="grid gap-4">
                        <div className="grid gap-2">
                            <Label htmlFor="group-name">
                                {t('chat.groupName')}
                            </Label>
                            <Input
                                id="group-name"
                                value={form.data.name}
                                maxLength={80}
                                placeholder={t('chat.optional')}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                            />
                        </div>
                        <PeopleList
                            people={people}
                            selected={form.data.user_ids}
                            max={MAX_GROUP_OTHERS}
                            onToggle={(id) =>
                                form.setData(
                                    'user_ids',
                                    form.data.user_ids.includes(id)
                                        ? form.data.user_ids.filter(
                                              (x) => x !== id,
                                          )
                                        : [...form.data.user_ids, id],
                                )
                            }
                        />
                        <InputError message={form.errors.user_ids} />
                        <DialogFooter>
                            <Button
                                type="submit"
                                disabled={
                                    form.processing ||
                                    form.data.user_ids.length === 0
                                }
                            >
                                {form.processing && <Spinner />}
                                {t('chat.start')}
                            </Button>
                        </DialogFooter>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}

/** A new room (T-411): public rooms can be found and joined by anyone. */
export function NewRoomDialog({
    open,
    people,
    onClose,
}: {
    open: boolean;
    people: Person[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm<{
        name: string;
        description: string;
        visibility: RoomVisibility;
        member_ids: number[];
    }>({ name: '', description: '', visibility: 'public', member_ids: [] });

    const close = () => {
        form.reset();
        form.clearErrors();
        onClose();
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(roomStore.url(), { onSuccess: close });
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && close()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('chat.newRoom')}</DialogTitle>
                    <DialogDescription>
                        {t('chat.newRoomHint')}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="room-name">{t('common.name')}</Label>
                        <Input
                            id="room-name"
                            value={form.data.name}
                            maxLength={80}
                            required
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="room-description">
                            {t('chat.description')}
                        </Label>
                        <Textarea
                            id="room-description"
                            value={form.data.description}
                            maxLength={500}
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="room-visibility">
                            {t('chat.visibility')}
                        </Label>
                        <NativeSelect
                            id="room-visibility"
                            value={form.data.visibility}
                            onChange={(e) =>
                                form.setData(
                                    'visibility',
                                    e.target.value as RoomVisibility,
                                )
                            }
                        >
                            {VISIBILITIES.map((v) => (
                                <option key={v} value={v}>
                                    {t(`chat.visibilities.${v}`)}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-2">
                        <Label>{t('chat.addPeople')}</Label>
                        <PeopleList
                            people={people}
                            selected={form.data.member_ids}
                            onToggle={(id) =>
                                form.setData(
                                    'member_ids',
                                    form.data.member_ids.includes(id)
                                        ? form.data.member_ids.filter(
                                              (x) => x !== id,
                                          )
                                        : [...form.data.member_ids, id],
                                )
                            }
                        />
                        <InputError message={form.errors.member_ids} />
                    </div>
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {t('chat.createRoom')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * A chat's details (T-411): name and description, who is in it and who
 * moderates, adding people, archiving and leaving.
 */
export function ChatDetailsDialog({
    open,
    chat,
    people,
    viewerId,
    onClose,
}: {
    open: boolean;
    chat: ActiveConversation;
    people: Person[];
    viewerId: number;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [adding, setAdding] = useState<number[]>([]);
    const editable =
        chat.type === 'room' && chat.can.manage && chat.source === null;
    const form = useForm<{
        name: string;
        description: string;
        visibility: RoomVisibility;
    }>({
        name: chat.name,
        description: chat.description ?? '',
        visibility: chat.visibility ?? 'public',
    });
    const options = { preserveScroll: true, preserveState: true };
    const memberIds = chat.members.map((m) => m.id);
    const addable = people.filter((p) => !memberIds.includes(p.id));

    const save = (event: FormEvent) => {
        event.preventDefault();
        form.patch(update.url({ conversation: chat.id }), options);
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{chat.name}</DialogTitle>
                    <DialogDescription>
                        {t('chat.peopleCount', { count: chat.member_count })}
                    </DialogDescription>
                </DialogHeader>

                {editable && (
                    <form onSubmit={save} className="grid gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="edit-name">
                                {t('common.name')}
                            </Label>
                            <Input
                                id="edit-name"
                                value={form.data.name}
                                maxLength={80}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                            />
                            <InputError message={form.errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="edit-description">
                                {t('chat.description')}
                            </Label>
                            <Textarea
                                id="edit-description"
                                value={form.data.description}
                                maxLength={500}
                                onChange={(e) =>
                                    form.setData('description', e.target.value)
                                }
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="edit-visibility">
                                {t('chat.visibility')}
                            </Label>
                            <NativeSelect
                                id="edit-visibility"
                                value={form.data.visibility}
                                onChange={(e) =>
                                    form.setData(
                                        'visibility',
                                        e.target.value as RoomVisibility,
                                    )
                                }
                            >
                                {VISIBILITIES.map((v) => (
                                    <option key={v} value={v}>
                                        {t(`chat.visibilities.${v}`)}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div>
                            <Button
                                type="submit"
                                size="sm"
                                disabled={form.processing || !form.isDirty}
                            >
                                {t('common.save')}
                            </Button>
                        </div>
                    </form>
                )}

                {!editable && chat.description && (
                    <p className="text-sm whitespace-pre-wrap" dir="auto">
                        {chat.description}
                    </p>
                )}

                {chat.source && (
                    <p className="rounded-md bg-muted p-2 text-sm text-muted-foreground">
                        {t(`chat.sourceHint.${chat.source}`)}
                    </p>
                )}

                <section className="grid gap-2">
                    <h3 className="text-sm font-medium">{t('chat.members')}</h3>
                    <ul className="grid max-h-64 gap-1 overflow-y-auto">
                        {chat.members.map((member) => (
                            <li
                                key={member.id}
                                className="flex items-center gap-2 rounded-md px-1 py-1"
                            >
                                <PersonAvatar
                                    person={member}
                                    className="size-6"
                                />
                                <span className="me-auto truncate text-sm">
                                    {member.name}
                                </span>
                                {member.moderator && (
                                    <span className="flex items-center gap-1 text-xs text-muted-foreground">
                                        <Shield className="size-3" />
                                        {t('chat.moderator')}
                                    </span>
                                )}
                                {chat.type === 'room' &&
                                    chat.can.manage &&
                                    chat.source === null &&
                                    member.id !== viewerId && (
                                        <>
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                className="h-7 px-2 text-xs"
                                                onClick={() =>
                                                    router.put(
                                                        role.url({
                                                            conversation:
                                                                chat.id,
                                                            user: member.id,
                                                        }),
                                                        {
                                                            role: member.moderator
                                                                ? 'member'
                                                                : 'moderator',
                                                        },
                                                        options,
                                                    )
                                                }
                                            >
                                                {member.moderator
                                                    ? t('chat.removeModerator')
                                                    : t('chat.makeModerator')}
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                className="size-7"
                                                aria-label={t('common.remove')}
                                                onClick={() =>
                                                    router.delete(
                                                        removeMember.url({
                                                            conversation:
                                                                chat.id,
                                                            user: member.id,
                                                        }),
                                                        options,
                                                    )
                                                }
                                            >
                                                <UserMinus className="size-4" />
                                            </Button>
                                        </>
                                    )}
                            </li>
                        ))}
                    </ul>
                </section>

                {chat.can.add_people && addable.length > 0 && (
                    <section className="grid gap-2">
                        <h3 className="text-sm font-medium">
                            {t('chat.addPeople')}
                        </h3>
                        <PeopleList
                            people={addable}
                            selected={adding}
                            onToggle={(id) =>
                                setAdding((ids) =>
                                    ids.includes(id)
                                        ? ids.filter((x) => x !== id)
                                        : [...ids, id],
                                )
                            }
                        />
                        <div>
                            <Button
                                size="sm"
                                disabled={adding.length === 0}
                                onClick={() =>
                                    router.post(
                                        addMembers.url({
                                            conversation: chat.id,
                                        }),
                                        { user_ids: adding },
                                        {
                                            ...options,
                                            onSuccess: () => setAdding([]),
                                        },
                                    )
                                }
                            >
                                {t('chat.add')}
                            </Button>
                        </div>
                    </section>
                )}

                <DialogFooter className="gap-2 sm:justify-between">
                    {chat.type === 'room' &&
                    chat.can.manage &&
                    chat.source === null ? (
                        <Button
                            variant="outline"
                            onClick={() =>
                                router.post(
                                    archive.url({ conversation: chat.id }),
                                    { archived: !chat.archived },
                                    options,
                                )
                            }
                        >
                            {chat.archived
                                ? t('chat.restore')
                                : t('chat.archive')}
                        </Button>
                    ) : (
                        <span />
                    )}
                    {chat.can.leave && (
                        <Button
                            variant="destructive"
                            onClick={() => {
                                if (window.confirm(t('chat.confirmLeave'))) {
                                    router.delete(
                                        removeMember.url({
                                            conversation: chat.id,
                                            user: viewerId,
                                        }),
                                    );
                                }
                            }}
                        >
                            {t('chat.leave')}
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** The company's chat rules (T-414), for Owners and Admins. */
export function ChatSettingsDialog({
    open,
    current,
    retentionChoices,
    onClose,
}: {
    open: boolean;
    current: ChatSettings;
    retentionChoices: number[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm<{
        room_creators: RoomCreators;
        retention_days: string;
        guests: boolean;
    }>({
        room_creators: current.room_creators,
        retention_days:
            current.retention_days === null
                ? ''
                : String(current.retention_days),
        guests: current.guests,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            retention_days:
                data.retention_days === '' ? null : Number(data.retention_days),
        }));
        form.post(settings.url(), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('chat.settings')}</DialogTitle>
                    <DialogDescription>
                        {t('chat.settingsHint')}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="room-creators">
                            {t('chat.whoCreatesRooms')}
                        </Label>
                        <NativeSelect
                            id="room-creators"
                            value={form.data.room_creators}
                            onChange={(e) =>
                                form.setData(
                                    'room_creators',
                                    e.target.value as RoomCreators,
                                )
                            }
                        >
                            {CREATORS.map((c) => (
                                <option key={c} value={c}>
                                    {t(`chat.creators.${c}`)}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="retention">{t('chat.retention')}</Label>
                        <NativeSelect
                            id="retention"
                            value={form.data.retention_days}
                            onChange={(e) =>
                                form.setData('retention_days', e.target.value)
                            }
                        >
                            <option value="">{t('chat.keepForever')}</option>
                            {retentionChoices.map((days) => (
                                <option key={days} value={days}>
                                    {t('chat.retentionDays', { count: days })}
                                </option>
                            ))}
                        </NativeSelect>
                        <p className="text-xs text-muted-foreground">
                            {t('chat.retentionHint')}
                        </p>
                    </div>
                    <label className="flex items-start gap-2 text-sm">
                        <Checkbox
                            checked={form.data.guests}
                            onCheckedChange={(v) =>
                                form.setData('guests', v === true)
                            }
                        />
                        <span>
                            {t('chat.guestsAllowed')}
                            <span className="block text-xs text-muted-foreground">
                                {t('chat.guestsHint')}
                            </span>
                        </span>
                    </label>
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {t('common.save')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Turning a message into a task in one of the viewer's projects (T-412). */
export function MessageTaskDialog({
    message,
    projects,
    people,
    onClose,
}: {
    message: ChatMessage | null;
    projects: ChatProjectOption[];
    people: Person[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm<{
        project_id: string;
        title: string;
        assignee_id: string;
        due_on: string;
    }>({
        project_id: projects[0] ? String(projects[0].id) : '',
        title: '',
        assignee_id: '',
        due_on: '',
    });

    const close = () => {
        form.reset();
        form.clearErrors();
        onClose();
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (!message) {
            return;
        }

        form.transform((data) => ({
            project_id: Number(data.project_id),
            title: data.title || null,
            assignee_id: data.assignee_id ? Number(data.assignee_id) : null,
            due_on: data.due_on || null,
        }));
        form.post(task.url({ message: message.id }), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: close,
        });
    };

    const assignees = message?.user
        ? [message.user, ...people.filter((p) => p.id !== message.user?.id)]
        : people;

    return (
        <Dialog open={message !== null} onOpenChange={(o) => !o && close()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('chat.makeTask')}</DialogTitle>
                    <DialogDescription className="line-clamp-3" dir="auto">
                        {message?.body}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="task-project">
                            {t('chat.project')}
                        </Label>
                        <NativeSelect
                            id="task-project"
                            value={form.data.project_id}
                            onChange={(e) =>
                                form.setData('project_id', e.target.value)
                            }
                        >
                            {projects.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name}
                                </option>
                            ))}
                        </NativeSelect>
                        <InputError message={form.errors.project_id} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="task-title">
                            {t('chat.taskTitle')}
                        </Label>
                        <Input
                            id="task-title"
                            value={form.data.title}
                            maxLength={200}
                            placeholder={t('chat.taskTitleHint')}
                            onChange={(e) =>
                                form.setData('title', e.target.value)
                            }
                        />
                        <InputError message={form.errors.title} />
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="task-assignee">
                                {t('tasks.fields.assignees')}
                            </Label>
                            <NativeSelect
                                id="task-assignee"
                                value={form.data.assignee_id}
                                onChange={(e) =>
                                    form.setData('assignee_id', e.target.value)
                                }
                            >
                                <option value="">{t('common.none')}</option>
                                {assignees.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={form.errors.assignee_id} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="task-due">{t('chat.dueOn')}</Label>
                            <Input
                                id="task-due"
                                type="date"
                                value={form.data.due_on}
                                onChange={(e) =>
                                    form.setData('due_on', e.target.value)
                                }
                            />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button
                            type="submit"
                            disabled={form.processing || projects.length === 0}
                        >
                            {form.processing && <Spinner />}
                            {t('chat.createTask')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
