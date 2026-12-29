import 'dart:math';

import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/types.dart';
import '../core/app.dart';
import '../core/cache.dart';
import '../core/format.dart';
import '../ui/dialogs.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';
import '../ui/ticking.dart';
import 'people.dart';

const timerTouches = ['timer', 'timesheet', 'time-entries'];

extension WatchTimer<T extends StatefulWidget> on Serving<T> {
  /// The timer kept on the server: the same one the web app shows (T-704).
  RunningTimer? watchTimer() =>
      dataOf(watch('timer', poll: Poll.always).data, RunningTimer.new);
}

/// The running timer, with a stop button.
class TimerCard extends StatefulWidget {
  const TimerCard(this.timer, {super.key});

  final RunningTimer timer;

  @override
  State<TimerCard> createState() => _TimerCardState();
}

class _TimerCardState extends State<TimerCard> with Serving {
  late Duration _offset;

  @override
  void initState() {
    super.initState();
    _sync();
  }

  @override
  void didUpdateWidget(TimerCard old) {
    super.didUpdateWidget(old);

    if (old.timer.serverTime != widget.timer.serverTime) {
      _sync();
    }
  }

  /// Seconds are counted by the server's clock: a phone's can be wrong.
  void _sync() => _offset = widget.timer.serverTime.difference(DateTime.now());

  @override
  Widget build(BuildContext context) {
    final colors = Palette.of(context);
    final task = widget.timer.task;

    return Panel(
      children: [
        Row(
          children: [
            Expanded(
              child: InkWell(
                onTap: () => context.push('/task/${task.ref}'),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Ticking(every: const Duration(seconds: 1), builder: _clock),
                    DotLabel(
                      color: task.project.color,
                      label: '${task.ref} · ${task.title}',
                      textColor: colors.muted,
                    ),
                  ],
                ),
              ),
            ),
            AppIconButton(
              icon: LucideIcons.square,
              label: context.t('time.stopTimer'),
              color: colors.danger,
              filled: true,
              onPressed: busy()
                  ? null
                  : () => act(
                      () => context.app.api.delete('timer'),
                      touches: timerTouches,
                    ),
            ),
          ],
        ),
      ],
    );
  }

  Widget _clock(BuildContext context, DateTime now) {
    final seconds = now
        .add(_offset)
        .difference(widget.timer.startedAt)
        .inSeconds;
    final clock = formatClock(max(0, seconds));

    return Text(
      clock,
      semanticsLabel: '${context.t('time.running')} $clock',
      style: Say.style(
        context,
        TextSize.title,
        weight: FontWeight.w700,
        color: Palette.of(context).primary,
      ).copyWith(fontFeatures: const [FontFeature.tabularFigures()]),
    );
  }
}

/// Starts the timer on a task, or stops it there.
class TimerButton extends StatefulWidget {
  const TimerButton({required this.taskId, super.key});

  final int taskId;

  @override
  State<TimerButton> createState() => _TimerButtonState();
}

class _TimerButtonState extends State<TimerButton> with Serving {
  @override
  Widget build(BuildContext context) {
    final colors = Palette.of(context);
    final api = context.app.api;
    final here = watchTimer()?.task.id == widget.taskId;

    return AppIconButton(
      icon: here ? LucideIcons.square : LucideIcons.play,
      label: context.t(here ? 'time.stopTimer' : 'time.startTimer'),
      color: here ? colors.danger : colors.primary,
      filled: true,
      onPressed: busy()
          ? null
          : () => act(
              () => here
                  ? api.delete('timer')
                  : api.post('timer', {'task_id': widget.taskId}),
              touches: timerTouches,
            ),
    );
  }
}

/// Time spent without the timer, added by hand.
class LogTimeForm extends StatefulWidget {
  const LogTimeForm({required this.task, super.key});

  final TaskRef task;

  @override
  State<LogTimeForm> createState() => _LogTimeFormState();
}

class _LogTimeFormState extends State<LogTimeForm> with Serving {
  final _duration = TextEditingController();
  final _note = TextEditingController();
  String? _day;

  @override
  void dispose() {
    _duration.dispose();
    _note.dispose();
    super.dispose();
  }

  Future<void> _save(String day, int minutes) async {
    final saved = await act(
      () => context.app.api.post('time-entries', {
        'task_id': widget.task.id,
        'spent_on': day,
        'minutes': minutes,
        'note': _note.text.trim() == '' ? null : _note.text.trim(),
      }),
      touches: timerTouches,
      quiet: true,
    );

    if (saved && mounted) {
      Navigator.pop(context);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final colors = Palette.of(context);
    final day = _day ?? todayIn(context.session.company?.timezone);

    return ListenableBuilder(
      listenable: _duration,
      builder: (context, _) {
        final minutes = parseDuration(_duration.text);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 14,
          children: [
            Say.small(
              '${widget.task.ref} · ${widget.task.title}',
              color: colors.muted,
            ),
            DateField(
              label: t('time.day'),
              value: day,
              error: problem('spent_on'),
              onChanged: (next) => setState(() => _day = next),
            ),
            Field(
              label: t('time.duration'),
              controller: _duration,
              placeholder: t('time.durationPlaceholder'),
              error: minutes == null
                  ? t('time.invalidDuration')
                  : problem('minutes'),
            ),
            Field(
              label: t('time.note'),
              controller: _note,
              error: problem('note'),
            ),
            if (trouble case final text?) Say.small(text, color: colors.danger),
            AppButton(
              label: t('time.add'),
              busy: busy(),
              enabled: (minutes ?? 0) > 0,
              onPressed: () => _save(day, minutes!),
            ),
          ],
        );
      },
    );
  }
}
