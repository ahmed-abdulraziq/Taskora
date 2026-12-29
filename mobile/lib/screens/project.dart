import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/client.dart';
import '../api/types.dart';
import '../core/app.dart';
import '../core/cache.dart';
import '../features/comments.dart';
import '../features/composer.dart';
import '../features/live.dart';
import '../features/tasks.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';

/// The next page of a list the API cuts with a cursor.
String? nextCursor(Json page) =>
    switch ((page['meta'] as Json)['next_cursor']) {
      final String cursor => 'cursor=$cursor',
      _ => null,
    };

class ProjectScreen extends StatefulWidget {
  const ProjectScreen({required this.projectKey, super.key});

  final String projectKey;

  @override
  State<ProjectScreen> createState() => _ProjectScreenState();
}

class _ProjectScreenState extends State<ProjectScreen> with Serving {
  bool _talking = false;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final path = 'projects/${widget.projectKey}';
    final talk = '$path/comments';
    final query = watch(path);
    final tasks = watchPages('$path/tasks', nextCursor, poll: Poll.live);
    final comments = _talking ? watch(talk, poll: Poll.live) : null;
    final project = dataOf(query.data, Project.new);
    final me = project?.members
        .where((p) => p.id == context.session.user?.id)
        .firstOrNull;
    final open = project != null && !project.archived;

    return Scaffold(
      appBar: AppBar(
        title: Text(project?.name ?? widget.projectKey),
        actions: [
          if (open && me?.role != 'viewer')
            AppIconButton(
              icon: LucideIcons.plus,
              label: t('tasks.new'),
              color: Palette.of(context).primary,
              onPressed: () =>
                  context.push('/new-task?project=${widget.projectKey}'),
            ),
        ],
      ),
      body: ProjectUpdates(
        projectId: project?.id,
        child: PageBody(
          of: [query, tasks, ?comments],
          footer: _talking && open
              ? Composer(
                  placeholder: t('mobile.comment'),
                  people: project.members,
                  onSend: (draft) => sendComment(talk, draft),
                )
              : null,
          children: () => [
            _about(context, project!),
            Segments(
              value: _talking,
              options: {
                false: t('mobile.tabs.tasks'),
                true: t('collaboration.comments.discussion'),
              },
              onChanged: (talking) => setState(() => _talking = talking),
            ),
            if (comments != null)
              Comments(comments: listOf(comments.data, Comment.new), path: talk)
            else
              ..._tasks(context, project, tasks),
          ],
        ),
      ),
    );
  }

  Widget _about(BuildContext context, Project project) {
    final t = context.t;
    final format = context.format;
    final muted = Palette.of(context).muted;

    return Panel(
      children: [
        if (project.description case final text? when text != '')
          Say.small(text, color: muted, natural: true),
        Wrap(
          alignment: WrapAlignment.spaceBetween,
          spacing: 12,
          children: [
            Say.small(
              '${t('projects.progress')}: ${format.percent(project.progress)}',
              weight: FontWeight.w500,
            ),
            if (project.dueOn case final day?)
              Say.small(
                '${t('tasks.fields.dueOn')}: ${format.day(day)}',
                color: muted,
              ),
          ],
        ),
        ProgressLine(percent: project.progress, color: project.color),
      ],
    );
  }

  List<Widget> _tasks(BuildContext context, Project project, PagedQuery query) {
    final t = context.t;
    final all = [for (final page in query.pages) ...listOf(page, Task.new)];

    return [
      if (all.isEmpty)
        Empty(icon: LucideIcons.listTodo, text: t('projects.noTasks')),
      for (final status in project.statuses)
        if (all.where((task) => task.statusId == status.id).toList()
            case final here when here.isNotEmpty)
          Section(
            title: '${status.name} · ${context.format.number(here.length)}',
            children: [TaskRows(here, showProject: false, showStatus: false)],
          ),
      if (query.hasMore)
        AppButton.outline(
          label: t('mobile.more'),
          busy: query.fetchingMore,
          onPressed: query.more,
        ),
    ];
  }
}
