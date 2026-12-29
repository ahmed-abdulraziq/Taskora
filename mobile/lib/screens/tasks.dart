import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/client.dart';
import '../api/types.dart';
import '../core/app.dart';
import '../core/cache.dart';
import '../features/tasks.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';
import 'tabs.dart';

/// My tasks, and the projects they come from.
class TasksScreen extends StatefulWidget {
  const TasksScreen({super.key});

  @override
  State<TasksScreen> createState() => _TasksScreenState();
}

class _TasksScreenState extends State<TasksScreen> with Serving {
  bool _mine = true;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final query = _mine
        ? watch('my-tasks', poll: Poll.live)
        : watch('projects');

    return Scaffold(
      appBar: TabBarTop(t('mobile.tabs.tasks')),
      floatingActionButton: FloatingActionButton.extended(
        icon: const Icon(LucideIcons.plus),
        label: Text(t('tasks.new')),
        backgroundColor: Palette.of(context).primary,
        foregroundColor: Palette.of(context).onPrimary,
        onPressed: () => context.push('/new-task'),
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
            child: Segments(
              value: _mine,
              options: {true: t('nav.myTasks'), false: t('nav.projects')},
              onChanged: (mine) => setState(() => _mine = mine),
            ),
          ),
          Expanded(
            child: PageBody(
              key: ValueKey(_mine),
              of: [query],
              bottom: 96,
              children: () => _mine ? _tasks(context, query) : _projects(query),
            ),
          ),
        ],
      ),
    );
  }

  List<Widget> _tasks(BuildContext context, Query query) {
    final t = context.t;
    final groups = (query.data! as Json)['data'] as Json;

    return [
      for (final group in const ['overdue', 'today', 'upcoming', 'done'])
        if (listOf({'data': groups[group]}, Task.new) case final tasks
            // An empty group is only worth a line for what is ahead.
            when tasks.isNotEmpty || group == 'upcoming')
          Section(
            title:
                '${t('myTasks.groups.$group')} · '
                '${context.format.number(tasks.length)}',
            children: [
              if (tasks.isEmpty)
                Say.small(
                  t('myTasks.empty.$group'),
                  color: Palette.of(context).muted,
                )
              else
                TaskRows(tasks),
            ],
          ),
    ];
  }

  List<Widget> _projects(Query query) {
    final t = context.t;
    final projects = listOf(query.data, Project.new);

    return [
      if (projects.isEmpty)
        Empty(icon: LucideIcons.folderKanban, text: t('nav.noProjects'))
      else
        Rows([
          for (final project in projects)
            RowTile(
              lead: Dot(project.color, size: 12),
              title: project.name,
              chevron: true,
              onTap: () => context.push('/project/${project.key}'),
              detail: [
                t('projects.statuses.${project.status}'),
                t('mobile.openTasks', {'count': project.openTasksCount}),
                context.format.percent(project.progress),
              ].join(' · '),
              below: Padding(
                padding: const EdgeInsets.only(top: 4),
                child: ProgressLine(
                  percent: project.progress,
                  color: project.color,
                ),
              ),
            ),
        ]),
    ];
  }
}
