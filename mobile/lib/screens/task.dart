import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/client.dart';
import '../api/types.dart';
import '../core/app.dart';
import '../core/cache.dart';
import '../core/format.dart';
import '../features/comments.dart';
import '../features/composer.dart';
import '../features/live.dart';
import '../features/people.dart';
import '../features/tasks.dart';
import '../features/timer.dart';
import '../ui/dialogs.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';

class TaskScreen extends StatefulWidget {
  const TaskScreen({required this.taskRef, super.key});

  final String taskRef;

  @override
  State<TaskScreen> createState() => _TaskScreenState();
}

class _TaskScreenState extends State<TaskScreen> with Serving {
  Future<bool> _update(Task task, Json changes) => act(
    () => context.app.api.patch('tasks/${task.id}', changes),
    touches: taskTouches,
  );

  Future<void> _pickStatus(Task task, Project project) async {
    final status = await pick(context, context.t('tasks.fields.status'), [
      for (final status in project.statuses)
        Option(status.id, status.name, lead: Dot(status.color)),
    ], chosen: task.statusId);

    if (status != null && mounted) {
      await act(
        () => context.app.api.post('tasks/${task.id}/move', {
          'status_id': status,
        }),
        touches: taskTouches,
      );
    }
  }

  Future<void> _pickPriority(Task task) async {
    final priority = await pick(
      context,
      context.t('tasks.fields.priority'),
      priorityOptions(context),
      chosen: task.priority,
    );

    if (priority != null && mounted) {
      await _update(task, {'priority': priority});
    }
  }

  Future<void> _pickPeople(Task task, Project project) async {
    final before = [for (final person in task.assignees) person.id];
    final after = await pickMany(
      context,
      context.t('tasks.fields.assignees'),
      peopleOptions(project.members),
      before,
    );

    if (mounted &&
        (after.length != before.length || !after.every(before.contains))) {
      await _update(task, {'assignee_ids': after});
    }
  }

  void _pickDue(Task task) => showPanel<void>(
    context,
    context.t('tasks.fields.dueOn'),
    (context) => DateField(
      label: context.t('tasks.fields.dueOn'),
      value: task.dueOn,
      onChanged: (day) {
        Navigator.pop(context);
        _update(task, {'due_on': day});
      },
      onCleared: () {
        Navigator.pop(context);
        _update(task, {'due_on': null});
      },
    ),
  );

  void _editText(Task task) =>
      showPanel<void>(context, task.ref, (context) => _TextForm(task: task));

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final query = watch('tasks/${widget.taskRef}', poll: Poll.live);
    final task = dataOf(query.data, Task.new);

    if (task == null) {
      return Scaffold(
        appBar: AppBar(title: Text(widget.taskRef)),
        body: PageBody(of: [query], children: () => const []),
      );
    }

    final can = Can((query.data! as Json)['can'] as Json);
    final talk = 'tasks/${task.id}/comments';
    final comments = watch(talk, poll: Poll.live);
    final project = dataOf(
      watch('projects/${task.project.key}').data,
      Project.new,
    );

    final subtasks = task.subtasksCount == 0
        ? const <Task>[]
        : listOf(
            watch('projects/${task.project.key}/tasks?parent_id=${task.id}')
                .data,
            Task.new,
          );

    return Scaffold(
      appBar: AppBar(title: Text(task.ref)),
      body: ProjectUpdates(
        projectId: task.projectId,
        child: PageBody(
          of: [query, comments],
          footer: can('comment')
              ? Composer(
                  placeholder: t('mobile.comment'),
                  people: project?.members ?? const [],
                  onSend: (draft) => sendComment(talk, draft),
                )
              : null,
          children: () => [
            _about(context, task, can),
            _facts(context, task, can('edit') ? project : null),
            ?_subtasks(context, task, can, subtasks),
            Comments(comments: listOf(comments.data, Comment.new), path: talk),
          ],
        ),
      ),
    );
  }

  Widget _about(BuildContext context, Task task, Can can) {
    final t = context.t;
    final colors = Palette.of(context);

    return Panel(
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 4,
          children: [
            DoneButton(task: task, enabled: can('edit')),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.only(top: 6),
                child: Say(
                  task.title,
                  size: TextSize.heading,
                  natural: true,
                  selectable: true,
                ),
              ),
            ),
            if (can('edit'))
              AppIconButton(
                icon: LucideIcons.pencil,
                label: t('collaboration.comments.edit'),
                color: colors.muted,
                onPressed: () => _editText(task),
              ),
          ],
        ),
        if (task.description case final text? when text != '')
          Say(text, color: colors.muted, natural: true, selectable: true),
        if (task.isBlocked || task.labels.isNotEmpty)
          Wrap(
            spacing: 6,
            runSpacing: 6,
            children: [
              if (task.isBlocked) Pill(color: 'red', label: t('tasks.blocked')),
              for (final label in task.labels)
                Pill(color: label.color, label: label.name),
            ],
          ),
        if (can('log_time'))
          Row(
            spacing: 8,
            children: [
              TimerButton(taskId: task.id),
              Expanded(
                child: Say.small(
                  task.estimateMinutes == null
                      ? t('time.timer')
                      : '${t('time.estimate')}: '
                            '${formatDuration(task.estimateMinutes! * 60)}',
                  color: colors.muted,
                ),
              ),
              AppButton.ghost(
                icon: LucideIcons.clock,
                label: t('time.addManual'),
                onPressed: () => showPanel<void>(
                  context,
                  t('time.addManual'),
                  (_) => LogTimeForm(task: task),
                ),
              ),
            ],
          ),
      ],
    );
  }

  /// [project] is there when the person may change them.
  Widget _facts(BuildContext context, Task task, Project? project) {
    final t = context.t;
    final colors = Palette.of(context);
    final people = task.assignees;
    final edits = project != null;

    return Rows([
      RowTile(
        title: t('tasks.fields.project'),
        chevron: true,
        end: DotLabel(color: task.project.color, label: task.project.name),
        onTap: () => context.push('/project/${task.project.key}'),
      ),
      RowTile(
        title: t('tasks.fields.status'),
        chevron: edits,
        end: Pill(color: task.status.color, label: task.status.name),
        onTap: edits ? () => _pickStatus(task, project) : null,
      ),
      RowTile(
        title: t('tasks.fields.assignees'),
        chevron: edits,
        end: Row(
          mainAxisSize: MainAxisSize.min,
          spacing: 4,
          children: [
            if (people.isEmpty)
              Say.small(t('common.none'), color: colors.muted),
            if (people.length == 1)
              Flexible(child: Say.small(people.first.name, lines: 1)),
            for (final person in people.take(4)) Avatar.of(person, size: 26),
          ],
        ),
        onTap: edits ? () => _pickPeople(task, project) : null,
      ),
      RowTile(
        title: t('tasks.fields.priority'),
        chevron: edits,
        end: Pill(
          color: priorityColors[task.priority]!,
          label: t('tasks.priorities.${task.priority}'),
        ),
        onTap: edits ? () => _pickPriority(task) : null,
      ),
      RowTile(
        title: t('tasks.fields.dueOn'),
        chevron: edits,
        end: Say.small(
          task.dueOn == null
              ? t('common.none')
              : context.format.day(task.dueOn!),
          color: task.isOverdue
              ? colors.danger
              : task.dueOn == null
              ? colors.muted
              : null,
        ),
        onTap: edits ? () => _pickDue(task) : null,
      ),
    ]);
  }

  Widget? _subtasks(
    BuildContext context,
    Task task,
    Can can,
    List<Task> subtasks,
  ) {
    final t = context.t;
    final adds = can('edit') && task.parentId == null;

    if (task.subtasksCount == 0 && !adds) {
      return null;
    }

    final progress = t('tasks.subtasksProgress', {
      'done': task.subtasksDoneCount,
      'total': task.subtasksCount,
    });

    return Section(
      title:
          t('tasks.subtasks') + (task.subtasksCount > 0 ? ' · $progress' : ''),
      action: adds
          ? AppIconButton(
              icon: LucideIcons.plus,
              label: t('tasks.addSubtask'),
              color: Palette.of(context).primary,
              onPressed: () => context.push(
                '/new-task?project=${task.project.key}&parent=${task.id}',
              ),
            )
          : null,
      children: [
        if (subtasks.isNotEmpty) TaskRows(subtasks, showProject: false),
      ],
    );
  }
}

class _TextForm extends StatefulWidget {
  const _TextForm({required this.task});

  final Task task;

  @override
  State<_TextForm> createState() => _TextFormState();
}

class _TextFormState extends State<_TextForm> with Serving {
  late final _title = TextEditingController(text: widget.task.title);
  late final _description = TextEditingController(
    text: widget.task.description,
  );

  @override
  void dispose() {
    _title.dispose();
    _description.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    final description = _description.text.trim();
    final saved = await act(
      () => context.app.api.patch('tasks/${widget.task.id}', {
        'title': _title.text.trim(),
        'description': description == '' ? null : description,
      }),
      touches: taskTouches,
      quiet: true,
    );

    if (saved && mounted) {
      Navigator.pop(context);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;

    return ListenableBuilder(
      listenable: _title,
      builder: (context, _) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 14,
        children: [
          Field(
            label: t('tasks.fields.title'),
            controller: _title,
            maxLength: 255,
            error: problem('title'),
          ),
          Field(
            label: t('tasks.fields.description'),
            controller: _description,
            placeholder: t('tasks.descriptionPlaceholder'),
            multiline: true,
            error: problem('description'),
          ),
          if (trouble case final text?)
            Say.small(text, color: Palette.of(context).danger),
          AppButton(
            label: t('common.save'),
            busy: busy(),
            enabled: _title.text.trim() != '',
            onPressed: _save,
          ),
        ],
      ),
    );
  }
}
