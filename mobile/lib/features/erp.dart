import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/client.dart';
import '../api/types.dart';
import '../core/app.dart';
import '../core/cache.dart';
import '../core/format.dart';
import '../core/whereabouts.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';

/// What clocking in or a leave changes.
const erpTouches = ['erp'];

extension WatchErp<T extends StatefulWidget> on Serving<T> {
  /// What the ERP has for this person: attendance, leave and pay. A company
  /// without the ERP answers 404, and guests 403: the app then hides it.
  Query watchErp() => watch('erp/me');
}

MyErp? erpOf(Query query) => dataOf(query.data, MyErp.new);

/// The states of a request for leave or for days from home.
const requestColors = {
  'submitted': 'amber',
  'approved': 'green',
  'rejected': 'red',
  'cancelled': 'gray',
};

/// Clocks in or out; the time is the server's, and so is the say on
/// whether the person is at the company.
class ClockCard extends StatefulWidget {
  const ClockCard(this.erp, {super.key});

  final MyErp erp;

  @override
  State<ClockCard> createState() => _ClockCardState();
}

class _ClockCardState extends State<ClockCard> with Serving {
  Future<void> _in({required bool fromHome}) => act(
    what: fromHome ? 'home' : 'in',
    () async => context.app.api.post('erp/attendance/in', {
      if (widget.erp.clock.asksLocation && !fromHome) 'location': await _here(),
    }),
    touches: erpTouches,
  );

  /// Leaving works without a location too.
  Future<void> _out() => act(what: 'out', () async {
    final api = context.app.api;
    Json? here;

    if (widget.erp.clock.asksLocation &&
        widget.erp.clockedIn?.from == 'office') {
      try {
        here = await locate();
      } on LocateProblem {
        // The day then shows that they left from elsewhere.
      }
    }

    await api.post('erp/attendance/out', {'location': ?here});
  }, touches: erpTouches);

  Future<Json> _here() async {
    final t = context.t;

    try {
      return await locate();
    } on LocateProblem catch (why) {
      throw ApiError(422, t('mobile.locate.${why.name}'));
    }
  }

  Future<void> _askDevice() => act(
    what: 'device',
    () => context.session.registerDevice(),
    touches: erpTouches,
  );

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final colors = Palette.of(context);
    final open = widget.erp.clockedIn;
    final today = widget.erp.today;
    final clock = widget.erp.clock;
    final note = switch (today) {
      _ when today?.status == 'leave' => t('erp.attendance.onLeaveToday'),
      _ when today?.status == 'off' => t('erp.attendance.offToday'),
      _ when (today?.seconds ?? 0) > 0 => t('erp.attendance.doneToday', {
        'time': formatDuration(today!.seconds),
      }),
      _ when open != null => null,
      _ when clock.home => t('erp.attendance.homeToday'),
      _ when clock.mode != 'none' => t('erp.attendance.needs.${clock.mode}'),
      _ => null,
    };

    return Panel(
      children: [
        Row(
          spacing: 12,
          children: [
            Expanded(
              child: InkWell(
                onTap: () => context.push('/attendance'),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Say(
                      open != null
                          ? t('erp.attendance.inSince', {
                              'time': context.format.time(
                                open.inAt,
                                context.session.company?.timezone,
                              ),
                            })
                          : (today?.entries.isNotEmpty ?? false)
                          ? t('erp.attendance.outNow')
                          : t('erp.attendance.notYet'),
                      weight: FontWeight.w600,
                    ),
                    if (note != null) Say.small(note, color: colors.muted),
                  ],
                ),
              ),
            ),
            if (open != null)
              AppButton.outline(
                icon: LucideIcons.logOut,
                label: t('erp.attendance.out'),
                busy: busy('out'),
                onPressed: _out,
              )
            else if (!clock.home)
              AppButton(
                icon: LucideIcons.logIn,
                label: t('erp.attendance.in'),
                busy: busy('in'),
                onPressed: () => _in(fromHome: false),
              ),
          ],
        ),
        if (open == null && clock.home) ...[
          AppButton(
            icon: LucideIcons.house,
            label: t('erp.attendance.inFromHome'),
            busy: busy('home'),
            enabled: !anyBusy,
            onPressed: () => _in(fromHome: true),
          ),
          if (clock.asksLocation)
            AppButton.ghost(
              label: t('erp.attendance.atCompany'),
              busy: busy('in'),
              enabled: !anyBusy,
              onPressed: () => _in(fromHome: false),
            ),
        ],
        if (open == null && !clock.home && clock.usesDevice)
          if (clock.device == 'waiting')
            Say.small(t('erp.attendance.deviceWaiting'), color: colors.muted)
          else if (clock.device == null) ...[
            Say.small(t('erp.attendance.deviceUnknown'), color: colors.muted),
            AppButton.ghost(
              label: t('erp.attendance.askDevice'),
              busy: busy('device'),
              onPressed: _askDevice,
            ),
          ],
      ],
    );
  }
}

/// Why not; the person asking sees it.
class RejectForm extends StatefulWidget {
  const RejectForm({super.key});

  @override
  State<RejectForm> createState() => _RejectFormState();
}

class _RejectFormState extends State<RejectForm> {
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
