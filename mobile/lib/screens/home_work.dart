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

/// The days I asked to work from home, and what waits for my answer.
class HomeWorkScreen extends StatefulWidget {
  const HomeWorkScreen({super.key});

  @override
  State<HomeWorkScreen> createState() => _HomeWorkScreenState();
}

class _HomeWorkScreenState extends State<HomeWorkScreen> with Serving {
  bool _reviewing = false;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final mine = watchErp();
    final query = watch('erp/home?view=${_reviewing ? 'review' : 'mine'}');
    final waiting = erpOf(mine)?.homeToReview ?? 0;
    final requests = listOf(query.data, HomeRequest.new);

    return Scaffold(
      appBar: AppBar(title: Text(t('erp.home.title'))),
      body: PageBody(
        of: [mine, query],
        children: () => [
          if (waiting > 0 || _reviewing)
            Segments(
              value: _reviewing,
              options: {
                false: t('erp.home.views.mine'),
                true:
                    '${t('erp.home.views.review')} '
                    '(${context.format.number(waiting)})',
              },
              onChanged: (next) => setState(() => _reviewing = next),
            ),
          if (!_reviewing) ...[
            Say.small(
              t('erp.home.description'),
              color: Palette.of(context).muted,
            ),
            AppButton(
              icon: LucideIcons.plus,
              label: t('erp.home.ask'),
              onPressed: () => context.push('/home-work/new'),
            ),
          ],
          if (requests.isEmpty)
            Empty(
              icon: LucideIcons.house,
              text: t(
                _reviewing ? 'erp.leave.nothingWaiting' : 'erp.home.empty',
              ),
            ),
          for (final request in requests)
            _RequestCard(
              key: ValueKey(request.id),
              request: request,
              reviewing: _reviewing,
            ),
        ],
      ),
    );
  }
}

class _RequestCard extends StatefulWidget {
  const _RequestCard({
    required this.request,
    required this.reviewing,
    super.key,
  });

  final HomeRequest request;

  /// Someone else's, waiting for an answer.
  final bool reviewing;

  @override
  State<_RequestCard> createState() => _RequestCardState();
}

class _RequestCardState extends State<_RequestCard> with Serving {
  Future<void> _do(String what, [String? note]) => act(
    () => context.app.api.post('erp/home/${widget.request.id}/$what', {
      'note': ?note,
    }),
    what: what,
    touches: erpTouches,
  );

  Future<void> _cancel() async {
    final t = context.t;

    if (await confirm(
          context,
          t('erp.home.confirmCancel'),
          t('erp.home.cancel'),
        ) &&
        mounted) {
      await _do('cancel');
    }
  }

  Future<void> _reject() async {
    final note = await showPanel<String>(
      context,
      context.t('erp.home.reject'),
      (_) => const RejectForm(),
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
    final request = widget.request;
    final when = switch (request.endsOn) {
      null => t('erp.home.since', {'from': format.day(request.startsOn)}),
      final end when end == request.startsOn => format.longDay(end),
      final end => t('erp.leave.range', {
        'from': format.day(request.startsOn),
        'to': format.day(end),
      }),
    };

    return Panel(
      children: [
        Row(
          spacing: 10,
          children: [
            if (widget.reviewing) Avatar.of(request.user),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (widget.reviewing)
                    Say(request.user?.name ?? '', weight: FontWeight.w600),
                  Say(when, weight: widget.reviewing ? null : FontWeight.w600),
                  if (request.weekdays case final days?)
                    Say.small(
                      days.map(format.dayName).join(t('erp.home.and')),
                      color: colors.muted,
                    ),
                ],
              ),
            ),
            Pill(
              color: requestColors[request.status]!,
              label: t('erp.leave.states.${request.status}'),
            ),
          ],
        ),
        if (request.reason case final text? when text != '')
          Say.small(text, natural: true),
        if (request.reviewNote case final text? when text != '')
          Say.small(text, color: colors.danger, natural: true),
        if (request.can('review'))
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
        if (request.can('cancel') && !widget.reviewing)
          AppButton.ghost(
            label: t('erp.home.cancel'),
            busy: busy('cancel'),
            onPressed: _cancel,
          ),
      ],
    );
  }
}

/// A day or a period. The same days every week are asked for on the web.
class NewHomeWorkScreen extends StatefulWidget {
  const NewHomeWorkScreen({super.key});

  @override
  State<NewHomeWorkScreen> createState() => _NewHomeWorkScreenState();
}

class _NewHomeWorkScreenState extends State<NewHomeWorkScreen> with Serving {
  final _reason = TextEditingController();
  String _length = 'day';
  String? _from;
  String? _to;

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  Future<void> _ask(String from, String? to) async {
    final reason = _reason.text.trim();
    final sent = await act(
      () => context.app.api.post('erp/home', {
        'starts_on': from,
        'ends_on': to,
        'reason': reason == '' ? null : reason,
      }),
      touches: erpTouches,
      quiet: true,
    );

    if (sent && mounted) {
      toast(context, context.t('mobile.homeSent'));
      context.pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final colors = Palette.of(context);
    final today = todayIn(context.session.company?.timezone);
    final from = _from ?? today;
    final to = _to ?? from;

    return Scaffold(
      appBar: AppBar(title: Text(t('erp.home.ask'))),
      body: PageBody(
        gap: 16,
        children: () => [
          Say.small(t('erp.home.askHelp'), color: colors.muted),
          Segments(
            value: _length,
            options: {
              for (final length in const ['day', 'range'])
                length: t('erp.home.lengths.$length'),
            },
            onChanged: (length) => setState(() => _length = length),
          ),
          DateField(
            label: t(_length == 'day' ? 'erp.leave.day' : 'erp.leave.from'),
            value: from,
            min: today,
            error:
                problem('starts_on') ??
                problem('ends_on') ??
                problem('weekdays'),
            onChanged: (day) => setState(() {
              _from = day;
              _to = to.compareTo(day) < 0 ? day : to;
            }),
          ),
          if (_length == 'range')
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
            onPressed: () => _ask(from, _length == 'day' ? from : to),
          ),
        ],
      ),
    );
  }
}
