import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../api/types.dart';
import '../core/app.dart';
import '../features/people.dart';
import '../features/tasks.dart';
import '../ui/dialogs.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';

/// Quick add: a title and a project are enough.
class NewTaskScreen extends StatefulWidget {
  const NewTaskScreen({this.projectKey, this.parentId, super.key});

  final String? projectKey;
  final String? parentId;

  @override
  State<NewTaskScreen> createState() => _NewTaskScreenState();
}

class _NewTaskScreenState extends State<NewTaskScreen> with Serving {
  final _title = TextEditingController();
  final _description = TextEditingController();
  late String? _key = widget.projectKey;
  String _priority = 'medium';
  String? _due;
  List<int>? _people;

  @override
  void dispose() {
    _title.dispose();
    _description.dispose();
    super.dispose();
  }

  Future<void> _create(String key, List<int> people) async {
    final description = _description.text.trim();
    String? ref;
    await act(
      () async {
        final answer = await context.app.api.post('projects/$key/tasks', {
          'title': _title.text.trim(),
          'description': description == '' ? null : description,
          'priority': _priority,
          'due_on': _due,
          'assignee_ids': people,
          'parent_id': ?int.tryParse(widget.parentId ?? ''),
        });
        ref = dataOf(answer, Task.new)!.ref;
      },
      touches: taskTouches,
      quiet: true,
    );

    if (ref != null && mounted) {
      context.pushReplacement('/task/$ref');
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final query = watch('projects');
    final projects = listOf(query.data, Project.new);
    final key = _key ?? projects.firstOrNull?.key;
    final members =
        (key == null ? null : dataOf(watch('projects/$key').data, Project.new))
            ?.members ??
        const [];
    final current = projects.where((p) => p.key == key).firstOrNull;
    // Someone adding a task on the phone usually means it for themselves.
    final people =
        _people ??
        [
          for (final person in members)
            if (person.id == context.session.user?.id) person.id,
        ];
    final names = [
      for (final person in members)
        if (people.contains(person.id)) person.name,
    ];

    return Scaffold(
      appBar: AppBar(title: Text(t('tasks.new'))),
      body: PageBody(
        of: [query],
        gap: 16,
        children: () => [
          if (projects.isEmpty)
            Say(t('nav.noProjects'), color: Palette.of(context).muted),
          Field(
            key: const Key('title'),
            label: t('tasks.fields.title'),
            controller: _title,
            maxLength: 255,
            autofocus: true,
            error: problem('title'),
          ),
          if (widget.parentId == null)
            Select(
              label: t('tasks.fields.project'),
              value: current?.name ?? t('common.none'),
              lead: current == null ? null : Dot(current.color),
              onTap: () => _pickProject(projects, key),
            ),
          Select(
            label: t('tasks.fields.assignees'),
            value: names.isEmpty ? t('common.none') : names.join('، '),
            error: problem('assignee_ids'),
            onTap: () async {
              final picked = await pickMany(
                context,
                t('tasks.fields.assignees'),
                peopleOptions(members),
                people,
              );

              if (mounted) {
                setState(() => _people = picked);
              }
            },
          ),
          Select(
            label: t('tasks.fields.priority'),
            value: t('tasks.priorities.$_priority'),
            lead: Dot(priorityColors[_priority]!),
            onTap: () async {
              final picked = await pick(
                context,
                t('tasks.fields.priority'),
                priorityOptions(context),
                chosen: _priority,
              );

              if (picked != null && mounted) {
                setState(() => _priority = picked);
              }
            },
          ),
          DateField(
            label: t('tasks.fields.dueOn'),
            value: _due,
            error: problem('due_on'),
            onChanged: (day) => setState(() => _due = day),
            onCleared: () => setState(() => _due = null),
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
          ListenableBuilder(
            listenable: _title,
            builder: (context, _) => AppButton(
              label: t('tasks.create'),
              busy: busy(),
              enabled: _title.text.trim() != '' && key != null,
              onPressed: () => _create(key!, people),
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _pickProject(List<Project> projects, String? key) async {
    final picked = await pick(context, context.t('tasks.fields.project'), [
      for (final project in projects)
        Option(project.key, project.name, lead: Dot(project.color)),
    ], chosen: key);

    if (picked != null && mounted) {
      setState(() {
        _key = picked;
        _people = null;
      });
    }
  }
}
