import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/types.dart';
import '../core/app.dart';
import '../core/format.dart';
import '../features/erp.dart';
import '../ui/dialogs.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';

const _statusColors = {
  'submitted': 'amber',
  'approved': 'green',
  'rejected': 'red',
  'cancelled': 'gray',
};

/// My leave, and what waits for my answer.
class LeaveScreen extends StatefulWidget {
  const LeaveScreen({super.key});

  @override
  State<LeaveScreen> createState() => _LeaveScreenState();
}

class _LeaveScreenState extends State<LeaveScreen> with Serving {
  bool _reviewing = false;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final mine = watchErp();
    final query = watch('erp/leave?view=${_reviewing ? 'review' : 'mine'}');
    final erp = erpOf(mine);
    final waiting = erp?.leaveToReview ?? 0;
    final leaves = listOf(query.data, Leave.new);

    return Scaffold(
      appBar: AppBar(title: Text(t('nav.erpLeave'))),
      body: PageBody(
        of: [mine, query],
        children: () => [
          if (waiting > 0 || _reviewing)
            Segments(
              value: _reviewing,
              options: {
                false: t('erp.leave.views.mine'),
                true:
                    '${t('erp.leave.views.review')} '
                    '(${context.format.number(waiting)})',
              },
              onChanged: (next) => setState(() => _reviewing = next),
            ),
          if (!_reviewing) ...[
            _balance(context, erp!),
            AppButton(
              icon: LucideIcons.plus,
              label: t('erp.leave.ask'),
              onPressed: () => context.push('/leave/new'),
            ),
          ],
          if (leaves.isEmpty)
            Empty(
              icon: LucideIcons.calendarCheck,
              text: t(
                _reviewing
                    ? 'erp.leave.nothingWaiting'
                    : 'erp.leave.emptyTitle',
              ),
            ),
          for (final leave in leaves)
            _LeaveCard(
              key: ValueKey(leave.id),
              leave: leave,
              reviewing: _reviewing,
            ),
        ],
      ),
    );
  }

  Widget _balance(BuildContext context, MyErp erp) {
    final t = context.t;
    final format = context.format;

    return Section(
      title: t('erp.leave.myBalance'),
      children: [
        Panel(
          children: [
            for (final balance in erp.balances)
              Row(
                spacing: 12,
                children: [
                  Expanded(child: Say(balance.name, weight: FontWeight.w500)),
                  Say.small(switch ((balance.left, balance.total)) {
                    (final left?, final total?) => t('erp.leave.leftOf', {
                      'left': format.days(left),
                      'total': format.number(total),
                    }),
                    _ => t('erp.leave.noLimit'),
                  }, color: Palette.of(context).muted),
                ],
              ),
          ],
        ),
      ],
    );
  }
}

class _LeaveCard extends StatefulWidget {
  const _LeaveCard({required this.leave, required this.reviewing, super.key});

  final Leave leave;

  /// Someone else's, waiting for an answer.
  final bool reviewing;

  @override
  State<_LeaveCard> createState() => _LeaveCardState();
}

class _LeaveCardState extends State<_LeaveCard> with Serving {
  Future<void> _do(String what, [String? note]) => act(
    () => context.app.api.post('erp/leave/${widget.leave.id}/$what', {
      'note': ?note,
    }),
    what: what,
    touches: erpTouches,
  );

  Future<void> _cancel() async {
    final t = context.t;

    if (await confirm(
          context,
          t('erp.leave.confirmCancel'),
          t('erp.leave.cancel'),
        ) &&
        mounted) {
      await _do('cancel');
    }
  }

  Future<void> _reject() async {
    final note = await showPanel<String>(
      context,
      context.t('erp.leave.rejectTitle'),
      (_) => const _RejectForm(),
    );

    if (note != null && mounted) {
      await _do('reject', note);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final format = context.format;
    final colors = Palette.of(context);
    final leave = widget.leave;
    final days = leave.startsOn == leave.endsOn
        ? format.longDay(leave.startsOn)
        : t('erp.leave.range', {
            'from': format.day(leave.startsOn),
            'to': format.day(leave.endsOn),
          });
    final part = leave.part == 'full'
        ? ''
        : ' · ${t('erp.leave.parts.${leave.part}')}';

    return Panel(
      children: [
        Row(
          spacing: 10,
          children: [
            if (widget.reviewing) Avatar.of(leave.user),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (widget.reviewing)
                    Say(leave.user?.name ?? '', weight: FontWeight.w600),
                  Say(
                    '${leave.type} · ${format.days(leave.days)}',
                    weight: widget.reviewing ? null : FontWeight.w600,
                  ),
                  Say.small('$days$part', color: colors.muted),
                ],
              ),
            ),
            Pill(
              color: _statusColors[leave.status]!,
              label: t('erp.leave.states.${leave.status}'),
            ),
          ],
        ),
        if (leave.reason case final text? when text != '')
          Say.small(text, natural: true),
        if (leave.reviewNote case final text? when text != '')
          Say.small(text, color: colors.danger, natural: true),
        if (leave.can('review'))
          Row(
            spacing: 8,
            children: [
              Expanded(
                child: AppButton(
                  label: t('erp.people.approve'),
                  busy: busy('approve'),
                  enabled: !anyBusy,
                  onPressed: () => _do('approve'),
                ),
              ),
              Expanded(
                child: AppButton.outline(
                  label: t('erp.people.reject'),
                  busy: busy('reject'),
                  enabled: !anyBusy,
                  onPressed: _reject,
                ),
              ),
            ],
          ),
        if (leave.can('cancel') && !widget.reviewing)
          AppButton.ghost(
            label: t('erp.leave.cancel'),
            busy: busy('cancel'),
            onPressed: _cancel,
          ),
      ],
    );
  }
}

/// Why not; the person asking sees it.
class _RejectForm extends StatefulWidget {
  const _RejectForm();

  @override
  State<_RejectForm> createState() => _RejectFormState();
}

class _RejectFormState extends State<_RejectForm> {
  final _note = TextEditingController();

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: _note,
    builder: (context, _) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        Field(
          label: context.t('erp.people.note'),
          hint: context.t('erp.people.noteHelp'),
          controller: _note,
          multiline: true,
        ),
        AppButton.danger(
          label: context.t('erp.people.reject'),
          enabled: _note.text.trim() != '',
          onPressed: () => Navigator.pop(context, _note.text.trim()),
        ),
      ],
    ),
  );
}

class NewLeaveScreen extends StatefulWidget {
  const NewLeaveScreen({super.key});

  @override
  State<NewLeaveScreen> createState() => _NewLeaveScreenState();
}

class _NewLeaveScreenState extends State<NewLeaveScreen> with Serving {
  final _reason = TextEditingController();
  int? _type;
  String _part = 'full';
  String? _from;
  String? _to;

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  Future<void> _ask(LeaveType type, String from, String to) async {
    final reason = _reason.text.trim();
    num days = 0;
    final sent = await act(
      () async {
        final answer = await context.app.api.post('erp/leave', {
          'leave_type_id': type.id,
          'starts_on': from,
          // Half a day is one day's.
          'ends_on': _part == 'full' ? to : from,
          'part': _part,
          'reason': reason == '' ? null : reason,
        });
        days = dataOf(answer, Leave.new)!.days;
      },
      touches: erpTouches,
      quiet: true,
    );

    if (sent && mounted) {
      toast(
        context,
        context.t('mobile.leaveSent', {'days': context.format.days(days)}),
      );
      context.pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final colors = Palette.of(context);
    final query = watch('erp/leave/types');
    final types = [
      for (final type in listOf(query.data, LeaveType.new))
        if (!type.archived) type,
    ];
    final type =
        types.where((type) => type.id == _type).firstOrNull ??
        types.firstOrNull;
    final from = _from ?? todayIn(context.session.company?.timezone);
    final to = _to ?? from;

    return Scaffold(
      appBar: AppBar(title: Text(t('erp.leave.ask'))),
      body: PageBody(
        of: [query],
        gap: 16,
        children: () => [
          Say.small(t('erp.leave.askHelp'), color: colors.muted),
          Select(
            label: t('erp.leave.type'),
            value: type?.name ?? t('common.none'),
            error: problem('leave_type_id'),
            onTap: () async {
              final picked = await pick(context, t('erp.leave.type'), [
                for (final type in types) Option(type.id, type.name),
              ], chosen: type?.id);

              if (picked != null && mounted) {
                setState(() => _type = picked);
              }
            },
          ),
          Segments(
            value: _part,
            options: {
              for (final part in const ['full', 'morning', 'afternoon'])
                part: t('erp.leave.parts.$part'),
            },
            onChanged: (part) => setState(() => _part = part),
          ),
          DateField(
            label: t(_part == 'full' ? 'erp.leave.from' : 'erp.leave.day'),
            value: from,
            error:
                problem('starts_on') ?? problem('ends_on') ?? problem('part'),
            onChanged: (day) => setState(() {
              _from = day;
              _to = to.compareTo(day) < 0 ? day : to;
            }),
          ),
          if (_part == 'full')
            DateField(
              label: t('erp.leave.to'),
              value: to,
              min: from,
              onChanged: (day) => setState(() => _to = day),
            ),
          Field(
            label: t('erp.leave.reason'),
            hint: t('erp.leave.reasonHint'),
            controller: _reason,
            multiline: true,
            error: problem('reason'),
          ),
          if (trouble case final text?) Say.small(text, color: colors.danger),
          AppButton(
            label: t('erp.people.send'),
            busy: busy(),
            enabled: type != null,
            onPressed: () => _ask(type!, from, to),
          ),
        ],
      ),
    );
  }
}
