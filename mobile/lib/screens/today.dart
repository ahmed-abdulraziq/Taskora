import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/client.dart';
import '../api/types.dart';
import '../core/app.dart';
import '../core/cache.dart';
import '../core/format.dart';
import '../features/erp.dart';
import '../features/meetings.dart';
import '../features/tasks.dart';
import '../features/timer.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';
import 'tabs.dart';

/// The day at a glance: the timer, clocking in, what is due, and meetings.
class TodayScreen extends StatefulWidget {
  const TodayScreen({super.key});

  @override
  State<TodayScreen> createState() => _TodayScreenState();
}

class _TodayScreenState extends State<TodayScreen> with Serving {
  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final session = context.session;
    final zone = session.company?.timezone;
    final today = todayIn(zone);
    final tasks = watch('my-tasks', poll: Poll.live);
    final meetings = watch('meetings');
    final timer = watchTimer();
    final erp = erpOf(watchErp());

    return Scaffold(
      appBar: TabBarTop(session.company?.name ?? ''),
      body: PageBody(
        of: [tasks, meetings],
        children: () {
          final groups = (tasks.data! as Json)['data'] as Json;
          final due = [
            ...listOf({'data': groups['overdue']}, Task.new),
            ...listOf({'data': groups['today']}, Task.new),
          ];
          final todays = [
            for (final meeting in listOf(meetings.data, Meeting.new))
              if (meeting.status == 'scheduled' &&
                  todayIn(zone, meeting.startsAt) == today)
                meeting,
          ];

          return [
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Say(
                  t('mobile.hello', {
                    'name': session.user?.name.split(' ').first,
                  }),
                  size: TextSize.title,
                ),
                Say(
                  context.format.longDay(today),
                  color: Palette.of(context).muted,
                ),
              ],
            ),
            if (timer != null) TimerCard(timer),
            if (erp != null && erp.tracksAttendance) ClockCard(erp),
            Section(
              title: t('mobile.dueTasks'),
              action: AppButton.ghost(
                icon: LucideIcons.plus,
                label: t('tasks.new'),
                onPressed: () => context.push('/new-task'),
              ),
              children: [
                if (due.isEmpty)
                  Empty(
                    icon: LucideIcons.listTodo,
                    text: t('myTasks.empty.today'),
                  )
                else
                  TaskRows(due),
              ],
            ),
            Section(
              title: t('mobile.todaysMeetings'),
              children: [
                if (todays.isEmpty)
                  Empty(
                    icon: LucideIcons.calendarDays,
                    text: t('mobile.noMeetingsToday'),
                  )
                else
                  MeetingRows(todays),
              ],
            ),
          ];
        },
      ),
    );
  }
}
