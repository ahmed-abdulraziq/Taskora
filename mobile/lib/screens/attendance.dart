import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/types.dart';
import '../core/app.dart';
import '../core/format.dart';
import '../features/erp.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';

const _statusColors = {
  'present': 'green',
  'late': 'amber',
  'absent': 'red',
  'leave': 'blue',
  'holiday': 'purple',
  'off': 'gray',
};

class AttendanceScreen extends StatefulWidget {
  const AttendanceScreen({super.key});

  @override
  State<AttendanceScreen> createState() => _AttendanceScreenState();
}

class _AttendanceScreenState extends State<AttendanceScreen> with Serving {
  String? _month;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final today = todayIn(context.session.company?.timezone);
    final thisMonth = today.substring(0, 7);
    final month = _month ?? thisMonth;
    final mine = watchErp();
    final query = watch('erp/attendance?month=$month');
    final erp = erpOf(mine);
    final off = erp != null && !erp.tracksAttendance;

    return Scaffold(
      appBar: AppBar(title: Text(t('erp.attendance.views.mine'))),
      body: PageBody(
        of: [mine, if (!off) query],
        children: () => off
            ? [
                Empty(
                  icon: LucideIcons.calendarX,
                  text: t('erp.attendance.offTextMember'),
                ),
              ]
            : [
                ClockCard(erp!),
                PeriodStepper(
                  label: context.format.month(month),
                  back: t('mobile.previousMonth'),
                  next: t('mobile.nextMonth'),
                  onBack: () => setState(() => _month = shiftMonth(month, -1)),
                  onNext: month.compareTo(thisMonth) < 0
                      ? () => setState(() => _month = shiftMonth(month, 1))
                      : null,
                ),
                ..._details(
                  context,
                  dataOf(query.data, AttendanceMonth.new)!,
                  today,
                ),
              ],
      ),
    );
  }

  List<Widget> _details(
    BuildContext context,
    AttendanceMonth month,
    String today,
  ) {
    final t = context.t;
    final format = context.format;
    // The latest day first; days still to come say nothing yet.
    final days = [
      for (final day in month.days.reversed)
        if (day.day.compareTo(today) <= 0 &&
            _statusColors.containsKey(day.status))
          day,
    ];

    return [
      Panel(
        children: [
          Row(
            children: [
              for (final what in const ['present', 'late', 'absent'])
                _total(
                  context,
                  t('erp.attendance.$what'),
                  format.number(month.total(what)),
                ),
              _total(
                context,
                t('erp.attendance.hours'),
                formatDuration(month.total('seconds')),
              ),
            ],
          ),
        ],
      ),
      if (days.isEmpty)
        Empty(icon: LucideIcons.calendarX, text: t('erp.attendance.empty'))
      else
        Rows([for (final day in days) _day(context, day)]),
    ];
  }

  Widget _total(BuildContext context, String label, String value) => Expanded(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Say(value, weight: FontWeight.w600),
        Say(label, size: TextSize.tiny, color: Palette.of(context).muted),
      ],
    ),
  );

  Widget _day(BuildContext context, AttendanceDay day) {
    final t = context.t;

    return RowTile(
      title: context.format.longDay(day.day),
      detail: [
        if (day.home) t('erp.attendance.fromHome'),
        for (final entry in day.entries) ...[
          t('erp.attendance.times', {
            'in': entry.clockedIn,
            'out':
                entry.clockedOut ??
                t(
                  entry.forgotten
                      ? 'erp.attendance.noOut'
                      : 'erp.attendance.now',
                ),
          }),
          if (entry.leftElsewhere) t('erp.attendance.leftElsewhere'),
        ],
      ].join('، '),
      end: Column(
        crossAxisAlignment: CrossAxisAlignment.end,
        spacing: 4,
        children: [
          Pill(
            color: _statusColors[day.status]!,
            label: t('erp.attendance.states.${day.status}'),
          ),
          if (day.seconds > 0)
            Say(
              formatDuration(day.seconds),
              size: TextSize.tiny,
              color: Palette.of(context).muted,
            ),
        ],
      ),
    );
  }
}
