import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/types.dart';
import '../core/app.dart';
import '../ui/dialogs.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';
import 'people.dart';

const priorityColors = {
  'low': 'gray',
  'medium': 'blue',
  'high': 'orange',
  'urgent': 'red',
};

/// What a change to a task can move on other screens.
const taskTouches = ['tasks', 'my-tasks', 'projects'];

List<Option<String>> priorityOptions(BuildContext context) => [
  for (final MapEntry(key: priority, value: color) in priorityColors.entries)
    Option(priority, context.t('tasks.priorities.$priority'), lead: Dot(color)),
];

/// The circle that finishes a task, or opens it again.
class DoneButton extends StatefulWidget {
  const DoneButton({required this.task, this.enabled = true, super.key});

  final Task task;
  final bool enabled;

  @override
  State<DoneButton> createState() => _DoneButtonState();
}

class _DoneButtonState extends State<DoneButton> with Serving {
  @override
  Widget build(BuildContext context) {
    final colors = Palette.of(context);
    // Shows the answer at once, and goes back if the server says no.
    final done = busy() ? !widget.task.isDone : widget.task.isDone;

    return Semantics(
      checked: done,
      child: IconButton(
        visualDensity: VisualDensity.compact,
        tooltip: context.t('tasks.markDone', {'ref': widget.task.ref}),
        icon: Icon(
          done ? LucideIcons.circleCheck : LucideIcons.circle,
          size: 22,
          color: done ? colors.success : colors.muted,
        ),
        onPressed: !widget.enabled || busy()
            ? null
            : () => act(
                () => context.app.api.post('tasks/${widget.task.id}/complete', {
                  'done': !widget.task.isDone,
                }),
                touches: taskTouches,
              ),
      ),
    );
  }
}

class TaskRows extends StatelessWidget {
  const TaskRows(
    this.tasks, {
    this.showProject = true,
    this.showStatus = true,
    super.key,
  });

  final List<Task> tasks;
  final bool showProject;
  final bool showStatus;

  @override
  Widget build(BuildContext context) =>
      Rows([for (final task in tasks) _row(context, task)]);

  Widget _row(BuildContext context, Task task) {
    final colors = Palette.of(context);

    return RowTile(
      key: ValueKey(task.id),
      lead: DoneButton(task: task),
      title: task.title,
      onTap: () => context.push('/task/${task.ref}'),
      below: Wrap(
        spacing: 8,
        runSpacing: 4,
        crossAxisAlignment: WrapCrossAlignment.center,
        children: [
          if (showProject)
            DotLabel(
              color: task.project.color,
              label: task.project.name,
              size: TextSize.tiny,
              textColor: colors.muted,
            ),
          if (showStatus)
            Pill(color: task.status.color, label: task.status.name),
          if (task.priority == 'high' || task.priority == 'urgent')
            Pill(
              color: priorityColors[task.priority]!,
              label: context.t('tasks.priorities.${task.priority}'),
            ),
          if (task.dueOn case final day?)
            Say(
              context.format.day(day),
              size: TextSize.tiny,
              color: task.isOverdue ? colors.danger : colors.muted,
            ),
        ],
      ),
      end: !showProject && task.assignees.isNotEmpty
          ? Avatar.of(task.assignees.first, size: 26)
          : null,
    );
  }
}
