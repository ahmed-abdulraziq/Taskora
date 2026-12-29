import 'dart:math';

import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/types.dart';
import '../core/app.dart';
import '../core/format.dart';
import '../features/timer.dart';
import '../ui/dialogs.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';

const _statusColors = {
  'draft': 'gray',
  'submitted': 'amber',
  'approved': 'green',
  'rejected': 'red',
};

/// My week, as the server's timesheet has it.
class TimeScreen extends StatefulWidget {
  const TimeScreen({super.key});

  @override
  State<TimeScreen> createState() => _TimeScreenState();
}

class _TimeScreenState extends State<TimeScreen> with Serving {
  String? _week;

  Future<void> _submit(Timesheet sheet) async {
    final t = context.t;

    if (await confirm(context, t('time.confirmSubmit'), t('time.submit')) &&
        mounted) {
      await act(
        () =>
            context.app.api.post('timesheet/submit', {'week': sheet.weekStart}),
        touches: const ['timesheet'],
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final timer = watchTimer();
    final query = watch(_week == null ? 'timesheet' : 'timesheet?week=$_week');
    final sheet = dataOf(query.data, Timesheet.new);

    return Scaffold(
      appBar: AppBar(title: Text(t('time.title'))),
      body: PageBody(
        of: [query],
        children: () => [
          if (timer != null) TimerCard(timer),
          ..._sheet(context, sheet!),
        ],
      ),
    );
  }

  List<Widget> _sheet(BuildContext context, Timesheet sheet) {
    final t = context.t;
    final format = context.format;
    final last = sheet.days.last;
    final locked = const ['submitted', 'approved'].contains(sheet.status);

    return [
      PeriodStepper(
        label: '${format.day(sheet.weekStart)} – ${format.day(last)}',
        back: t('time.previousWeek'),
        next: t('time.nextWeek'),
        onBack: () => setState(() => _week = sheet.previousWeek),
        onNext: sheet.today.compareTo(last) > 0
            ? () => setState(() => _week = sheet.nextWeek)
            : null,
      ),
      _days(context, sheet),
      if (sheet.rows.isEmpty)
        Empty(icon: LucideIcons.clock, text: t('mobile.emptyWeek'))
      else
        Section(
          title: t('time.entries'),
          children: [
            Rows([
              for (final row in sheet.rows)
                RowTile(
                  lead: Dot(row.task.project.color),
                  title: row.task.title,
                  detail: '${row.task.ref} · ${row.task.project.name}',
                  end: Say.small(
                    formatDuration(row.total * 60),
                    weight: FontWeight.w500,
                  ),
                  onTap: () => context.push('/task/${row.task.ref}'),
                ),
            ]),
          ],
        ),
      if (locked)
        Say.small(
          t('time.lockedNote.${sheet.status}'),
          center: true,
          color: Palette.of(context).muted,
        )
      else if (sheet.total > 0)
        AppButton(
          icon: LucideIcons.sendDir,
          label: t('time.submit'),
          busy: busy(),
          onPressed: () => _submit(sheet),
        ),
    ];
  }

  Widget _days(BuildContext context, Timesheet sheet) {
    final t = context.t;
    final colors = Palette.of(context);
    final most = sheet.dayTotals.fold(1, max);

    return Panel(
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Say(formatDuration(sheet.total * 60), size: TextSize.title),
            Pill(
              color: _statusColors[sheet.status]!,
              label: t('time.status.${sheet.status}'),
            ),
          ],
        ),
        if (sheet.status == 'rejected' && sheet.reviewNote != null)
          Say.small(
            '${t('time.sentBack', {'name': sheet.reviewer})} '
            '${sheet.reviewNote}',
            color: colors.danger,
          ),
        for (final (i, day) in sheet.days.indexed)
          Row(
            spacing: 10,
            children: [
              SizedBox(
                width: 64,
                child: Say.small(
                  context.format.weekday(day),
                  lines: 1,
                  color: day == sheet.today ? colors.primary : colors.muted,
                ),
              ),
              Expanded(
                child: FractionallySizedBox(
                  alignment: AlignmentDirectional.centerStart,
                  widthFactor: sheet.dayTotals[i] / most,
                  child: const ProgressLine(percent: 100, color: 'indigo'),
                ),
              ),
              SizedBox(
                width: 60,
                child: Say.small(
                  sheet.dayTotals[i] > 0
                      ? formatDuration(sheet.dayTotals[i] * 60)
                      : t('common.none'),
                ),
              ),
            ],
          ),
      ],
    );
  }
}
