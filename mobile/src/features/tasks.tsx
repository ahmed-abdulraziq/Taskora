import { useRouter } from 'expo-router';
import { Circle, CircleCheck } from 'lucide-react-native';
import { useTranslation } from 'react-i18next';
import { Pressable, View } from 'react-native';
import { api } from '@/api/client';
import type { Priority, Task } from '@/api/types';
import { useFormat } from '@/lib/format';
import { useAction } from '@/lib/query';
import { useTheme } from '@/lib/theme';
import { Avatar, Badge, Dot, Row, Rows, Text } from '@/ui/kit';

export const PRIORITY_COLORS: Record<Priority, string> = {
    low: 'gray',
    medium: 'blue',
    high: 'orange',
    urgent: 'red',
};

/** What a change to a task can move on other screens. */
export const TASK_TOUCHES = ['tasks', 'my-tasks', 'projects', 'dashboard'];

export function useComplete() {
    return useAction(
        ({ task, done }: { task: Task; done: boolean }) =>
            api(`tasks/${task.id}/complete`, {
                method: 'POST',
                body: { done },
            }),
        { touches: TASK_TOUCHES },
    );
}

/** The circle that finishes a task, or opens it again. */
export function DoneButton({
    task,
    disabled,
}: {
    task: Task;
    disabled?: boolean;
}) {
    const { t } = useTranslation();
    const { colors } = useTheme();
    const complete = useComplete();
    // Shows the answer at once, and goes back if the server says no.
    const done = complete.isPending ? complete.variables.done : task.is_done;
    const Icon = done ? CircleCheck : Circle;

    return (
        <Pressable
            hitSlop={12}
            disabled={disabled || complete.isPending}
            accessibilityRole="checkbox"
            accessibilityState={{ checked: done }}
            accessibilityLabel={t('tasks.markDone', { ref: task.ref })}
            onPress={() => complete.mutate({ task, done: !done })}
        >
            <Icon size={22} color={done ? colors.success : colors.muted} />
        </Pressable>
    );
}

export function TaskRow({
    task,
    first,
    showProject = true,
    showStatus = true,
}: {
    task: Task;
    first?: boolean;
    showProject?: boolean;
    showStatus?: boolean;
}) {
    const { t } = useTranslation();
    const router = useRouter();
    const format = useFormat();
    const [person] = task.assignees;

    return (
        <Row
            first={first}
            lead={<DoneButton task={task} />}
            title={task.title}
            onPress={() => router.push(`/task/${task.ref}`)}
            detail={
                <View
                    style={{
                        flexDirection: 'row',
                        alignItems: 'center',
                        flexWrap: 'wrap',
                        gap: 8,
                    }}
                >
                    {showProject && (
                        <View
                            style={{
                                flexDirection: 'row',
                                alignItems: 'center',
                                gap: 5,
                            }}
                        >
                            <Dot color={task.project.color} size={8} />
                            <Text size="tiny" color="muted">
                                {task.project.name}
                            </Text>
                        </View>
                    )}
                    {showStatus && (
                        <Badge
                            color={task.status.color}
                            label={task.status.name}
                        />
                    )}
                    {(task.priority === 'high' ||
                        task.priority === 'urgent') && (
                        <Badge
                            color={PRIORITY_COLORS[task.priority]}
                            label={t(`tasks.priorities.${task.priority}`)}
                        />
                    )}
                    {task.due_on && (
                        <Text
                            size="tiny"
                            color={task.is_overdue ? 'danger' : 'muted'}
                        >
                            {format.day(task.due_on)}
                        </Text>
                    )}
                </View>
            }
            end={
                !showProject && person ? (
                    <Avatar person={person} size={26} />
                ) : undefined
            }
        />
    );
}

export function TaskRows({
    tasks,
    ...show
}: {
    tasks: Task[];
    showProject?: boolean;
    showStatus?: boolean;
}) {
    return (
        <Rows>
            {tasks.map((task, i) => (
                <TaskRow key={task.id} task={task} first={i === 0} {...show} />
            ))}
        </Rows>
    );
}
